<?php

namespace App\Http\Controllers;

use App\Actions\Targets\SaveDepartmentTargets;
use App\Http\Requests\SaveDepartmentTargetsRequest;
use App\Models\Campus;
use App\Models\SchoolYear;
use App\Services\TargetProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A campus's target divided among its departments. The Extension Director edits it; others who track the campus only
 * read it.
 */
class DepartmentTargetController extends Controller
{
    public function edit(Request $request, Campus $campus, TargetProgress $progress): View
    {
        // Another campus's page does not exist as far as this user is concerned.
        abort_unless($request->user()->can('track', $campus), 404);

        $selected = SchoolYear::resolve($request->query('school_year'));
        $targets = $selected?->targets()->where('campus_id', $campus->id)->get() ?? collect();
        $departmentTargets = $targets->whereNotNull('department_id');

        return view('targets.departments', [
            'campus' => $campus,
            'years' => SchoolYear::newestFirst(),
            'selected' => $selected,
            'canDivide' => $request->user()->can('divideTarget', $campus),
            'campusTarget' => $targets->firstWhere('department_id', null)?->services_target,
            'done' => $selected ? $progress->campus($selected, $campus)->done : 0,
            'departments' => $selected ? $campus->departments()->takingTarget($selected)->get() : collect(),
            'progress' => $selected ? $progress->departments($selected, $campus) : [],
            'shares' => $departmentTargets->pluck('services_target', 'department_id'),
            'savedNote' => $departmentTargets->sortBy([['updated_at', 'desc'], ['id', 'desc']])->first()?->savedNote(),
        ]);
    }

    public function update(SaveDepartmentTargetsRequest $request, Campus $campus, SchoolYear $schoolYear, SaveDepartmentTargets $save): RedirectResponse
    {
        $save->handle($request->user(), $schoolYear, $campus, $request->shares());

        // Lands on the target panel, where the saved note is.
        return redirect()->to(route('department_targets.edit', [$campus, 'school_year' => $schoolYear->id]).'#targets-form')
            ->with('status', "Department targets for {$schoolYear->name()} saved.");
    }
}
