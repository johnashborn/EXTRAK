<?php

namespace App\Http\Controllers;

use App\Actions\Scans\SaveWithScans;
use App\Actions\Services\CreateService;
use App\Actions\Services\DeleteService;
use App\Actions\Services\DiscardDraft;
use App\Actions\Services\PublishService;
use App\Actions\Services\UpdateService;
use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Http\Requests\DeleteServiceRequest;
use App\Http\Requests\RepositoryFiltersRequest;
use App\Http\Requests\SaveServiceRequest;
use App\Models\Barangay;
use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use App\Models\Municipality;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Services\ApiResponse;
use App\Services\RecordPage;
use App\Services\RepositoryQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adding, editing, publishing and discarding records. Every rule is checked here on the server;
 * the upload script only adds a progress bar, and a plain form post works the same way.
 */
class ServiceController extends Controller
{
    public function index(RepositoryFiltersRequest $request, RepositoryQuery $repository): View
    {
        Gate::authorize('viewAny', Service::class);

        $filters = $request->filters();
        $published = Service::query()->where('state', ServiceState::Published->value);

        return view('services.index', [
            'services' => $repository->apply(Service::query(), $filters)
                ->with(['campus', 'department', 'category', 'municipality'])
                ->paginate(config('extrack.per_page'))
                ->withQueryString(),
            'filters' => $filters,
            'linkFilters' => $this->linkFilters($filters),
            'campuses' => Campus::orderBy('name')->get(),
            'departments' => Department::forFilter(filled($filters['department_id'] ?? null) ? (int) $filters['department_id'] : null),
            'years' => $published->whereNotNull('end_date')->orderByDesc('end_date')
                ->pluck('end_date')->map(fn ($date) => $date->year)->unique()->values(),
            'filtered' => collect($filters)->except('sort')->filter(fn ($v) => filled($v))->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Service::class);

        $service = Service::newDraftFor($request->user());

        return view('services.form', $this->formData($service));
    }

    public function store(SaveServiceRequest $request, CreateService $create, PublishService $publish, SaveWithScans $withScans): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Service::class);

        $service = $withScans->handle($request->scans(), fn (array $scanned) => $create->handle(
            $request->user(),
            $request->fields(),
            $request->reportFile($scanned),
            $request->reportCopy(),
            $request->attachments($scanned),
        ));

        return $request->intent() === 'publish'
            ? $this->publishSaved($request, $service, $publish)
            : $this->saved($request, $service, 'Draft saved.');
    }

    public function show(Service $service, RecordPage $page): View
    {
        Gate::authorize('view', $service);

        return view('services.show', $page->data($service));
    }

    public function edit(Service $service): View
    {
        Gate::authorize('update', $service);

        return view('services.form', $this->formData($service->load(['documents', 'barangays', 'sectors'])));
    }

    public function update(SaveServiceRequest $request, Service $service, UpdateService $update, PublishService $publish, SaveWithScans $withScans): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $service);

        $wasDraft = $service->state === ServiceState::Draft;

        $withScans->handle($request->scans(), function (array $scanned) use ($request, $service, $update) {
            $attachments = $request->attachments($scanned);
            if ($report = $request->reportFile($scanned)) {
                $attachments[] = ['file' => $report, 'kind' => DocumentKind::AccomplishmentReport, 'copy_type' => $request->reportCopy()];
            }

            return $update->handle(
                $request->user(), $service, $request->fields(), $attachments, $request->removeDocumentIds(), $request->openedVersion(),
            );
        });

        if ($wasDraft && $request->intent() === 'publish') {
            return $this->publishSaved($request, $service, $publish);
        }

        return $this->saved($request, $service, $wasDraft ? 'Draft saved.' : 'Changes saved.');
    }

    public function publish(Request $request, Service $service, PublishService $publish): JsonResponse|RedirectResponse
    {
        Gate::authorize('publish', $service);

        $publish->handle($request->user(), $service);

        return $this->saved($request, $service, 'Record published.');
    }

    public function destroy(Request $request, Service $service, DiscardDraft $discard): JsonResponse|RedirectResponse
    {
        Gate::authorize('discard', $service);

        $discard->handle($request->user(), $service);

        if ($request->expectsJson()) {
            return ApiResponse::ok(['redirect' => route('dashboard')]);
        }

        return redirect()->route('dashboard')->with('status', 'Draft discarded.');
    }

    public function delete(DeleteServiceRequest $request, Service $service, DeleteService $delete): RedirectResponse
    {
        Gate::authorize('delete', $service);

        $delete->handle($request->user(), $service, $request->reason());

        return redirect()->route('services.index')->with('status', 'Record deleted.');
    }

    /**
     * Publishes the record the form has just saved. If that fails, the saved draft is still there, so the person goes to
     * it with an explanation; an error on the form would make them save the same record twice.
     */
    private function publishSaved(Request $request, Service $service, PublishService $publish): JsonResponse|RedirectResponse
    {
        Gate::authorize('publish', $service);

        try {
            $publish->handle($request->user(), $service);
        } catch (Throwable $e) {
            report($e);
            $reason = $e instanceof ValidationException ? ' '.$e->getMessage() : ' Try "Publish record" again in a moment.';
            $request->session()->flash('publish_failed', 'The record was saved as a draft, but it could not be published.'.$reason);

            return $this->saved($request, $service, 'Draft saved.');
        }

        return $this->saved($request, $service, 'Record published.');
    }

    /**
     * Filters that have no control on the page and only arrive with a link, such as a category from the dashboard.
     * The page names them, so the list never looks filtered without saying why.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, value: int|string, label: string}>
     */
    private function linkFilters(array $filters): array
    {
        $models = [
            'category_id' => ['Category', Category::class],
            'municipality_id' => ['Municipality', Municipality::class],
            'sector_id' => ['Sector', BeneficiarySector::class],
        ];
        $shown = [];

        if (filled($filters['school_year'] ?? null)) {
            $year = SchoolYear::findOrFail((int) $filters['school_year']);
            $shown[] = ['key' => 'school_year', 'value' => $year->id, 'label' => $year->name()];
        }

        if (filled($filters['month'] ?? null)) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month']);
            $shown[] = ['key' => 'month', 'value' => $filters['month'], 'label' => 'Month: '.$month->format('M Y')];
        }

        if (filled($filters['barangay_id'] ?? null)) {
            $value = (int) $filters['barangay_id'];
            $shown[] = ['key' => 'barangay_id', 'value' => $value, 'label' => 'Barangay: '.(Barangay::with('municipality')->find($value)?->label() ?? 'unknown')];
        }

        foreach ($models as $key => [$label, $model]) {
            if (filled($filters[$key] ?? null)) {
                $value = (int) $filters[$key];
                $shown[] = ['key' => $key, 'value' => $value, 'label' => "{$label}: ".($model::find($value)?->name ?? 'unknown')];
            }
        }

        return $shown;
    }

    private function saved(Request $request, Service $service, string $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return ApiResponse::ok(['redirect' => route('services.show', $service)]);
        }

        return redirect()->route('services.show', $service)->with('status', $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Service $service): array
    {
        $current = fn (string $relation) => $service->exists ? $service->{$relation}->pluck('id')->all() : [];

        return [
            'service' => $service,
            'categories' => Category::offered([$service->category_id])->orderBy('name')->get(),
            'departments' => Department::offeredTo((int) $service->campus_id, $service->department_id),
            'municipalities' => Municipality::orderBy('name')->get(),
            'barangays' => Barangay::offered($current('barangays'))->orderBy('name')->get()->groupBy('municipality_id'),
            'sectors' => BeneficiarySector::offered($current('sectors'))->orderBy('position')->orderBy('name')->get(),
            'kinds' => array_filter(DocumentKind::cases(), fn ($kind) => ! in_array($kind, [DocumentKind::AccomplishmentReport, DocumentKind::Photo], true)),
        ];
    }
}
