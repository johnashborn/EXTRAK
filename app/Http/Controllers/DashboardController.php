<?php

namespace App\Http\Controllers;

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
            return view('dashboard.president', $data);
        }

        return view('dashboard.campus', $data + [
            'campus' => $campus,
            'drafts' => $user->hasAbility('view_drafts') ? $stats->drafts($campus) : null,
        ]);
    }
}
