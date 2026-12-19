<?php

namespace App\Http\Controllers;

use App\Actions\Scans\ConsumeScan;
use App\Actions\Scans\ScanToReportFile;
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
use App\Models\Service;
use App\Services\ApiResponse;
use App\Services\RecordPage;
use App\Services\RepositoryQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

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
                ->paginate(20)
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

    public function store(SaveServiceRequest $request, CreateService $create, PublishService $publish, ScanToReportFile $scanToReport, ConsumeScan $consume): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Service::class);

        $fields = $request->fields();
        $scan = $request->scanSession();
        $temporary = $scan ? $scanToReport->handle($scan, (string) $fields['title']) : null;

        try {
            $service = $create->handle(
                $request->user(),
                $fields,
                $request->reportFile() ?? $temporary,
                $request->reportCopy(),
                $request->attachments(),
            );

            if ($scan) {
                $consume->handle($scan); // the pages are in the saved report now
            }
        } finally {
            $this->discard($temporary);
        }

        if ($request->intent() === 'publish') {
            Gate::authorize('publish', $service);
            $publish->handle($request->user(), $service);
        }

        return $this->saved($request, $service, $request->intent() === 'publish' ? 'Record published.' : 'Draft saved.');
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

    public function update(SaveServiceRequest $request, Service $service, UpdateService $update, PublishService $publish, ScanToReportFile $scanToReport, ConsumeScan $consume): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $service);

        $fields = $request->fields();
        $scan = $request->scanSession();
        $temporary = $scan ? $scanToReport->handle($scan, (string) ($fields['title'] ?? $service->title)) : null;

        $attachments = $request->attachments();
        if ($report = $request->reportFile() ?? $temporary) {
            $attachments[] = ['file' => $report, 'kind' => DocumentKind::AccomplishmentReport, 'copy_type' => $request->reportCopy()];
        }

        $wasDraft = $service->state === ServiceState::Draft;

        try {
            $update->handle($request->user(), $service, $fields, $attachments, $request->removeDocumentIds());

            if ($scan) {
                $consume->handle($scan);
            }
        } finally {
            $this->discard($temporary);
        }

        if ($wasDraft && $request->intent() === 'publish') {
            Gate::authorize('publish', $service);
            $publish->handle($request->user(), $service);

            return $this->saved($request, $service, 'Record published.');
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
     * Filters that have no control on the page and only arrive with a link, such as a category from the dashboard.
     * The page names them, so the list never looks filtered without saying why.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{key: string, value: int, label: string}>
     */
    private function linkFilters(array $filters): array
    {
        $models = [
            'category_id' => ['Category', Category::class],
            'municipality_id' => ['Municipality', Municipality::class],
            'sector_id' => ['Sector', BeneficiarySector::class],
        ];
        $shown = [];

        foreach ($models as $key => [$label, $model]) {
            if (filled($filters[$key] ?? null)) {
                $value = (int) $filters[$key];
                $shown[] = ['key' => $key, 'value' => $value, 'label' => "{$label}: ".($model::find($value)?->name ?? 'unknown')];
            }
        }

        return $shown;
    }

    /** Deletes the temporary PDF made from a phone scan. */
    private function discard(?UploadedFile $temporary): void
    {
        if ($temporary !== null) {
            @unlink($temporary->getPathname());
        }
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
