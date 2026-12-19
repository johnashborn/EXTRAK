<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAbility('manage_users');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasAbility('manage_users');
    }

    public function create(User $user): bool
    {
        return $user->hasAbility('manage_users');
    }

    /** The President's account is changed only by the IT handover command, never from the Users page. */
    public function update(User $user, User $target): bool
    {
        return $user->hasAbility('manage_users') && $target->role !== Role::President;
    }

    /** A new link to set a password (lost invite, forgotten password); the President's comes from the IT command. */
    public function makeLink(User $user, User $target): bool
    {
        return $user->hasAbility('manage_users') && $target->is_active && $target->role !== Role::President;
    }

    /** Deactivating or reactivating; nobody may change their own state, and the President's account is left to IT. */
    public function setActive(User $user, User $target): bool
    {
        return $user->hasAbility('manage_users') && ! $user->is($target) && $target->role !== Role::President;
    }
}
