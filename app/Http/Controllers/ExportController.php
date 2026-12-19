<?php

namespace App\Http\Controllers;

use App\Http\Requests\RepositoryFiltersRequest;
use App\Models\Service;
use App\Services\ReportExport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The print pages and CSV files behind the "Export report" buttons.
 */
class ExportController extends Controller
{
    public function consolidated(RepositoryFiltersRequest $request, ReportExport $reports): View
    {
        Gate::authorize('viewAny', Service::class);

        return view('exports.consolidated', [
            'report' => $reports->consolidated($request->filters(), $request->user()),
            'filters' => array_filter($request->filters(), fn ($value) => filled($value)),
        ]);
    }

    public function consolidatedCsv(RepositoryFiltersRequest $request, ReportExport $reports): Response
    {
        Gate::authorize('viewAny', Service::class);

        return $this->csv($reports, $reports->consolidated($request->filters(), $request->user()));
    }

    public function service(Service $service, ReportExport $reports): View
    {
        Gate::authorize('export', $service);

        return view('exports.service', ['report' => $reports->service($service), 'service' => $service]);
    }

    public function serviceCsv(Service $service, ReportExport $reports): Response
    {
        Gate::authorize('export', $service);

        return $this->csv($reports, $reports->service($service));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function csv(ReportExport $reports, array $report): Response
    {
        $name = $report['filename'].'.csv';

        return response($reports->toCsv($report['csv']), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, str_replace('%', '', Str::ascii($name))),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
