<?php

namespace App\Http\Controllers;

use App\Http\Requests\MapFiltersRequest;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Services\ApiResponse;
use App\Services\DashboardStats;
use App\Services\MapPins;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/**
 * The map of published services, one pin per barangay.
 */
class MapController extends Controller
{
    public function index(MapFiltersRequest $request, MapPins $map, DashboardStats $stats): View
    {
        $filters = $request->filters();
        $pins = $map->forFilters($filters);

        return view('map.index', [
            'pins' => $pins,
            'towns' => $map->byMunicipality($pins),
            'filters' => $filters,
            'schoolYear' => filled($filters['school_year'] ?? null) ? SchoolYear::findOrFail((int) $filters['school_year']) : null,
            'campuses' => Campus::orderBy('name')->get(),
            'departments' => Department::forFilter(filled($filters['department_id'] ?? null) ? (int) $filters['department_id'] : null),
            'categories' => Category::orderBy('name')->get(),
            'years' => $stats->years(),
            'mapSettings' => config('extrack.map'),
            'colours' => config('extrack.campus_colours'),
            'neutral' => config('extrack.campus_colour_neutral'),
            'filtered' => collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty(),
        ]);
    }

    public function data(MapFiltersRequest $request, MapPins $map): JsonResponse
    {
        return ApiResponse::ok($map->forFilters($request->filters()));
    }
}
