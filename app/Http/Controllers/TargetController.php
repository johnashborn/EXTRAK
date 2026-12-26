<?php

namespace App\Http\Controllers;

use App\Models\SchoolYear;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The President's Targets page. Routes are limited to the `manage_targets` ability.
 */
class TargetController extends Controller
{
    public function index(Request $request): View
    {
        return view('targets.index', [
            'years' => SchoolYear::newestFirst(),
            'selected' => SchoolYear::resolve($request->query('school_year')),
            'current' => SchoolYear::current(),
        ]);
    }
}
