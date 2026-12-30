<?php

namespace App\Policies;

use App\Models\Campus;
use App\Models\User;

class CampusPolicy
{
    /** A campus's targets and progress: its own staff, and the President, who is bound to no campus. */
    public function track(User $user, Campus $campus): bool
    {
        return $user->hasAbility('view_tracking') && (! $user->isCampusBound() || $user->campus_id === $campus->id);
    }

    public function divideTarget(User $user, Campus $campus): bool
    {
        return $user->hasAbility('manage_department_targets') && $user->campus_id === $campus->id;
    }
}
