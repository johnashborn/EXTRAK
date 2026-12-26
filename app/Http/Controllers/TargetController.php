<?php

namespace App\Http\Controllers;

use App\Actions\Targets\SaveCampusTargets;
use App\Http\Requests\SaveCampusTargetsRequest;
use App\Models\Campus;
use App\Models\SchoolYear;
use App\Services\TargetProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The President's Targets page. Routes are limited to the `manage_targets` ability.
 */
class TargetController extends Controller
{
    public function index(Request $request, TargetProgress $progress): View
    {
        $selected = SchoolYear::resolve($request->query('school_year'));
        // The university's row and the campuses' rows; department targets are the campuses' own business.
        $targets = $selected?->targets()->whereNull('department_id')->get() ?? collect();

        return view('targets.index', [
            'years' => SchoolYear::newestFirst(),
            'selected' => $selected,
            'current' => SchoolYear::current(),
            'campuses' => Campus::orderBy('name')->get(),
            'progress' => $selected ? $progress->campuses($selected) : [],
            'university' => $selected ? $progress->university($selected) : null,
            'universityTarget' => $targets->firstWhere('campus_id', null)?->services_target,
            'shares' => $targets->whereNotNull('campus_id')->pluck('services_target', 'campus_id'),
            'savedNote' => $targets->sortBy([['updated_at', 'desc'], ['id', 'desc']])->first()?->savedNote(),
        ]);
    }

    public function update(SaveCampusTargetsRequest $request, SchoolYear $schoolYear, SaveCampusTargets $save): RedirectResponse
    {
        $save->handle($request->user(), $schoolYear, $request->universityTarget(), $request->shares());

        // Lands on the target panel, where the saved note is, not at the top of the page.
        return redirect()->to(route('targets.index', ['school_year' => $schoolYear->id]).'#targets-form')
            ->with('status', "Targets for {$schoolYear->name()} saved.");
    }
}
