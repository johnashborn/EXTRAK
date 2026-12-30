<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Service;
use App\Models\User;
use App\Services\DashboardStats;
use App\Services\TargetTile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardStats $stats, TargetTile $targetTile): View
    {
        $user = $request->user();
        $campus = $user->isCampusBound() ? $user->campus : null;
        $year = $stats->resolveYear($request->query('year'));

        $data = [
            'user' => $user,
            'year' => $year,
            'years' => $stats->years($campus),
            'stats' => $stats->forYear($year, $campus),
            'target' => $targetTile->for($user, $campus),
        ];

        if ($campus === null) {
            // The department breakdown is for one campus at a time; a missing or unknown pick falls back to the first by name.
            $campuses = Campus::orderBy('name')->get();
            $picked = $campuses->firstWhere('id', (int) $request->query('dept_campus')) ?? $campuses->first();

            return view('dashboard.president', $data + [
                'campuses' => $campuses,
                'targetPanel' => $targetTile->campusPanel(),
                'deptCampus' => $picked,
                'departments' => $picked ? $stats->byDepartment($year, $picked) : [],
            ]);
        }

        return view('dashboard.campus', $data + [
            'campus' => $campus,
            'deptCampus' => $campus,
            'departments' => $stats->byDepartment($year, $campus),
            'drafts' => $this->drafts($user, $campus, $stats),
            // A Department Uploader without a usable department is told so, instead of an empty list.
            'noDepartment' => $user->isDepartmentUploader() && $user->ownDepartment() === null,
        ]);
    }

    /**
     * @return Collection<int, Service>|null
     */
    private function drafts(User $user, Campus $campus, DashboardStats $stats): ?Collection
    {
        if (! $user->hasAbility('view_drafts')) {
            return null;
        }

        if ($user->isDepartmentUploader()) {
            $department = $user->ownDepartment();

            return $department === null ? collect() : $stats->drafts($campus, departmentId: $department->id);
        }

        return $stats->drafts($campus);
    }
}
