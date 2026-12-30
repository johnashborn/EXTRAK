<?php

namespace App\View\Components\Shell;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;

/**
 * Sidebar links, shown by ability (config('extrack.permissions')), never by role name.
 * A link whose route does not exist yet renders as a disabled item, so later pages light up on their own.
 * A link marked 'own_campus' opens the user's own campus page and is left out for users without a campus.
 */
class Sidebar extends Component
{
    /** @var list<array{label: string, icon: string, route: string, active: list<string>, ability?: string, group?: string, own_campus?: bool}> */
    private const LINKS = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'dashboard', 'active' => ['dashboard']],
        ['label' => 'Repository', 'icon' => 'archive', 'route' => 'services.index', 'active' => ['services.index', 'services.show', 'services.edit']],
        ['label' => 'Map', 'icon' => 'map', 'route' => 'map.index', 'active' => ['map.*']],
        ['label' => 'Department targets', 'icon' => 'target', 'route' => 'department_targets.edit', 'active' => ['department_targets.*'], 'ability' => 'manage_department_targets', 'own_campus' => true],
        ['label' => 'Targets', 'icon' => 'target', 'route' => 'targets.index', 'active' => ['targets.*'], 'ability' => 'manage_targets', 'group' => 'Administration'],
        ['label' => 'Users', 'icon' => 'users', 'route' => 'users.index', 'active' => ['users.*'], 'ability' => 'manage_users', 'group' => 'Administration'],
        ['label' => 'Reference data', 'icon' => 'database', 'route' => 'settings.index', 'active' => ['settings.*'], 'ability' => 'manage_reference', 'group' => 'Administration'],
        ['label' => 'Deleted records', 'icon' => 'trash', 'route' => 'deleted_services.index', 'active' => ['deleted_services.*'], 'ability' => 'view_deleted', 'group' => 'Administration'],
        ['label' => 'Activity log', 'icon' => 'history', 'route' => 'activity.index', 'active' => ['activity.*'], 'ability' => 'view_activity', 'group' => 'Administration'],
    ];

    /** @var array<string, list<array{label: string, icon: string, url: ?string, active: bool}>> */
    public array $groups = [];

    /** @var array{label: string, url: ?string, active: bool}|null */
    public ?array $addService = null;

    public string $scope;

    public function __construct(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        foreach (self::LINKS as $link) {
            if (isset($link['ability']) && ! $user->hasAbility($link['ability'])) {
                continue;
            }
            $ownCampus = $link['own_campus'] ?? false;
            if ($ownCampus && $user->campus === null) {
                continue;
            }

            $this->groups[$link['group'] ?? ''][] = [
                'label' => $link['label'],
                'icon' => $link['icon'],
                'url' => Route::has($link['route']) ? route($link['route'], $ownCampus ? $user->campus : []) : null,
                'active' => $request->routeIs(...$link['active']),
            ];
        }

        if ($user->hasAbility('create') && $user->canStartRecords()) {
            $this->addService = [
                'label' => 'Add completed service',
                'url' => Route::has('services.create') ? route('services.create') : null,
                'active' => $request->routeIs('services.create'),
            ];
        }

        $this->scope = $user->campus ? "{$user->campus->name} Campus" : 'All campuses';
        if ($department = $user->ownDepartment()) {
            $this->scope .= " · {$department->code}";
        }
    }

    public function render(): View
    {
        return view('components.shell.sidebar');
    }
}
