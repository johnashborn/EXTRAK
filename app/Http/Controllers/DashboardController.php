<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Services\DashboardStats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardStats $stats): View
    {
        $user = $request->user();
        $campus = $user->isCampusBound() ? $user->campus : null;
        $year = $stats->resolveYear($request->query('year'));

        $data = [
            'user' => $user,
            'year' => $year,
            'years' => $stats->years($campus),
            'stats' => $stats->forYear($year, $campus),
        ];

        if ($campus === null) {
            // The department breakdown is for one campus at a time; a missing or unknown pick falls back to the first by name.
            $campuses = Campus::orderBy('name')->get();
            $picked = $campuses->firstWhere('id', (int) $request->query('dept_campus')) ?? $campuses->first();

            return view('dashboard.president', $data + [
                'campuses' => $campuses,
                'deptCampus' => $picked,
                'departments' => $picked ? $stats->byDepartment($year, $picked) : [],
            ]);
        }

        return view('dashboard.campus', $data + [
            'campus' => $campus,
            'deptCampus' => $campus,
            'departments' => $stats->byDepartment($year, $campus),
            'drafts' => $user->hasAbility('view_drafts') ? $stats->drafts($campus) : null,
        ]);
    }
}
