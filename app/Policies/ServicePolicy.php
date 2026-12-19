<?php

namespace App\Policies;

use App\Enums\ServiceState;
use App\Models\Service;
use App\Models\User;

/**
 * The section 5 table. Abilities come from config('extrack.permissions'); the own-campus and own-department limits live here.
 */
class ServicePolicy
{
    /** The repository lists published records. */
    public function viewAny(User $user): bool
    {
        return $user->hasAbility('view_published');
    }

    public function view(User $user, Service $service): bool
    {
        if ($service->trashed()) {
            return $this->viewDeleted($user);
        }

        if ($service->state === ServiceState::Published) {
            return $user->hasAbility('view_published');
        }

        return $user->hasAbility('view_drafts') && $this->ownScope($user, $service);
    }

    /** The list of deleted records, and opening one of them or its files. */
    public function viewDeleted(User $user): bool
    {
        return $user->hasAbility('view_deleted');
    }

    /**
     * A new record belongs to the uploader's campus (and, for a Department Uploader, to their department),
     * so the account needs a campus and, for that role, a valid department that is not hidden.
     */
    public function create(User $user): bool
    {
        return $user->hasAbility('create') && $user->canStartRecords();
    }

    public function update(User $user, Service $service): bool
    {
        $ability = $service->state === ServiceState::Published ? 'edit_published' : 'edit_draft';

        return ! $service->trashed() && $user->hasAbility($ability) && $this->ownScope($user, $service);
    }

    public function publish(User $user, Service $service): bool
    {
        return $user->hasAbility('publish')
            && $this->ownScope($user, $service)
            && $service->state === ServiceState::Draft;
    }

    public function discard(User $user, Service $service): bool
    {
        return $user->hasAbility('discard_draft')
            && $this->ownScope($user, $service)
            && $service->state === ServiceState::Draft;
    }

    public function delete(User $user, Service $service): bool
    {
        return ! $service->trashed() && $user->hasAbility('delete_published') && $service->state === ServiceState::Published;
    }

    /** Reports are made from published records only; a draft has nothing final to report. */
    public function export(User $user, Service $service): bool
    {
        return ! $service->trashed() && $service->state === ServiceState::Published && $user->hasAbility('view_published');
    }

    /**
     * The record is the user's to work on: their campus, and for a Department Uploader also their own department.
     * A hidden department still counts, so its uploader can finish the records it already has.
     */
    private function ownScope(User $user, Service $service): bool
    {
        if (! $this->ownCampus($user, $service)) {
            return false;
        }

        if (! $user->isDepartmentUploader()) {
            return true;
        }

        $department = $user->ownDepartment();

        return $department !== null && $service->department_id !== null && (int) $department->id === (int) $service->department_id;
    }

    private function ownCampus(User $user, Service $service): bool
    {
        return $user->campus_id !== null && (int) $user->campus_id === (int) $service->campus_id;
    }
}
