<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityFiltersRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityPresenter;
use Illuminate\Contracts\View\View;

class ActivityController extends Controller
{
    public const PER_PAGE = 50;

    public function index(ActivityFiltersRequest $request, ActivityPresenter $presenter): View
    {
        $filters = $request->filters();

        $entries = ActivityLog::with('user')
            ->when(filled($filters['user_id'] ?? null), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(filled($filters['action'] ?? null), fn ($q) => $q->where('action', $filters['action']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->where('created_at', '<=', $filters['to'].' 23:59:59'))
            ->latest('created_at')->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('activity.index', [
            'entries' => $entries,
            'rows' => $presenter->present($entries->getCollection(), $request->user()),
            'filters' => $filters,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'actions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action'),
            'filtered' => collect($filters)->filter(fn ($v) => filled($v))->isNotEmpty(),
        ]);
    }
}
