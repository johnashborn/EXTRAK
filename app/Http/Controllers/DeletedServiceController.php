<?php

namespace App\Http\Controllers;

use App\Enums\ServiceState;
use App\Models\Service;
use App\Services\RecordPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Records taken out of the repository: who deleted each one, when and why. Read-only.
 */
class DeletedServiceController extends Controller
{
    public const PER_PAGE = 20;

    public function index(): View
    {
        Gate::authorize('viewDeleted', Service::class);

        return view('services.deleted', [
            'services' => Service::onlyTrashed()
                ->where('state', ServiceState::Published->value)
                ->with(['campus', 'department', 'deleter'])
                ->orderByDesc('deleted_at')->orderByDesc('id')
                ->paginate(self::PER_PAGE),
        ]);
    }

    public function show(Service $service, RecordPage $page): View
    {
        Gate::authorize('viewDeleted', Service::class);
        abort_unless($service->trashed(), 404);

        return view('services.show', $page->data($service));
    }

    /** For the repository address of a record that is no longer there. */
    public static function instead(Request $request): RedirectResponse
    {
        $service = Service::onlyTrashed()->find($request->route('service'));
        abort_unless($service !== null && $request->user()?->can('view', $service), 404);

        return redirect($service->pageUrl());
    }
}
