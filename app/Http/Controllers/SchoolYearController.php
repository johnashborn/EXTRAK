<?php

namespace App\Http\Controllers;

use App\Actions\Targets\AddSchoolYear;
use App\Actions\Targets\ChangeSchoolYearStart;
use App\Actions\Targets\RemoveSchoolYear;
use App\Http\Requests\SchoolYearRequest;
use App\Models\SchoolYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Adding, moving and removing school years. Routes are limited to the `manage_targets` ability.
 */
class SchoolYearController extends Controller
{
    public function store(SchoolYearRequest $request, AddSchoolYear $add): RedirectResponse
    {
        $year = $add->handle($request->user(), $request->startsOn());

        return $this->back($year, "{$year->name()} added.");
    }

    public function update(SchoolYearRequest $request, SchoolYear $schoolYear, ChangeSchoolYearStart $change): RedirectResponse
    {
        $year = $change->handle($request->user(), $schoolYear, $request->startsOn());

        return $this->back($year, "{$year->name()} saved.");
    }

    public function destroy(Request $request, SchoolYear $schoolYear, RemoveSchoolYear $remove): RedirectResponse
    {
        $remove->handle($request->user(), $schoolYear);

        return redirect()->route('targets.index')->with('status', "{$schoolYear->name()} removed.");
    }

    private function back(SchoolYear $year, string $status): RedirectResponse
    {
        return redirect()->route('targets.index', ['school_year' => $year->id])->with('status', $status);
    }
}
