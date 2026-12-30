<?php

namespace App\Http\Controllers;

use App\Enums\ServiceState;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardStats;
use App\Services\TargetProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Campuses pages: every campus at a glance, one campus, and one of its departments, over a school year.
 */
class TrackingController extends Controller
{
    private const RECENT = 10;

    public function index(Request $request, DashboardStats $stats, TargetProgress $progress): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAbility('view_tracking'), 404);

        // A campus user's overview is their own campus page.
        if ($user->isCampusBound()) {
            abort_if($user->campus === null, 404);

            return redirect()->route('tracking.campus', [$user->campus, ...$request->only('school_year')]);
        }

        $selected = SchoolYear::resolve($request->query('school_year'));
        $data = ['selected' => $selected, 'years' => SchoolYear::newestFirst()];

        if ($selected === null) {
            return view('tracking.index', $data);
        }

        [$from, $to] = [$selected->starts_on, $selected->endsOn()];

        return view('tracking.index', $data + [
            'campuses' => Campus::orderBy('name')->get(),
            'progress' => $progress->campuses($selected),
            'university' => $progress->university($selected),
            'latest' => $stats->latestByCampus($from, $to),
            'drafts' => $stats->draftCounts(),
        ]);
    }

    public function campus(Request $request, Campus $campus, DashboardStats $stats, TargetProgress $progress): View
    {
        // Another campus's page does not exist as far as this user is concerned.
        abort_unless($request->user()->can('track', $campus), 404);

        $selected = SchoolYear::resolve($request->query('school_year'));
        $data = ['campus' => $campus, 'selected' => $selected, 'years' => SchoolYear::newestFirst()];

        if ($selected === null) {
            return view('tracking.campus', $data);
        }

        [$from, $to] = [$selected->starts_on, $selected->endsOn()];
        $campusProgress = $progress->campus($selected, $campus);
        $departmentProgress = $progress->departments($selected, $campus);

        return view('tracking.campus', $data + $this->drafts($request->user(), $campus, $stats) + [
            'progress' => $campusProgress,
            'departmentProgress' => $departmentProgress,
            'departments' => $stats->byDepartmentInRange($from, $to, $campus, array_values(array_filter(array_keys($departmentProgress)))),
            'shareSum' => (int) collect($departmentProgress)->sum('target'),
            'stats' => $stats->forRange($from, $to, $campus, recent: self::RECENT),
            'months' => $stats->monthly($selected, $campus),
            'canDivide' => $request->user()->can('divideTarget', $campus),
        ]);
    }

    /**
     * The drafts waiting on a campus page, counted for those the dashboard would list them for: all of the campus's, or a
     * Department Uploader's own department's (`draftsOf` is its code). Null means no drafts section, also for an uploader
     * with no usable department, whom the dashboard already tells so. The President, bound
     * to no campus, is given the campus-wide number although drafts themselves stay closed to that account.
     *
     * @return array{drafts: ?int, draftsOf: ?string}
     */
    private function drafts(User $user, Campus $campus, DashboardStats $stats): array
    {
        $none = ['drafts' => null, 'draftsOf' => null];

        if ($user->isCampusBound() && ! $user->hasAbility('view_drafts')) {
            return $none;
        }

        if ($user->isDepartmentUploader()) {
            $department = $user->ownDepartment();

            return $department === null ? $none : [
                'drafts' => $stats->draftCounts($campus, $department)->get($campus->id, 0),
                'draftsOf' => $department->code,
            ];
        }

        return ['drafts' => $stats->draftCounts($campus)->get($campus->id, 0), 'draftsOf' => null];
    }

    public function department(Request $request, Campus $campus, Department $department, DashboardStats $stats, TargetProgress $progress): View
    {
        abort_unless($request->user()->can('track', $campus), 404);

        $selected = SchoolYear::resolve($request->query('school_year'));
        $data = ['campus' => $campus, 'department' => $department, 'selected' => $selected, 'years' => SchoolYear::newestFirst()];

        if ($selected === null) {
            return view('tracking.department', $data);
        }

        return view('tracking.department', $data + [
            'progress' => $progress->department($selected, $department),
            'stats' => $stats->forRange($selected->starts_on, $selected->endsOn(), $campus, $department),
            'months' => $stats->monthly($selected, $campus, $department),
            'services' => Service::query()->where('state', ServiceState::Published->value)
                ->where('campus_id', $campus->id)->where('department_id', $department->id)->endedIn($selected)
                ->with('barangays:id,name')
                ->orderByDesc('end_date')->orderByDesc('id')
                ->paginate(config('extrack.per_page'))->withQueryString(),
        ]);
    }
}
