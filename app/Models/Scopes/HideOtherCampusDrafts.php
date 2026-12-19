<?php

namespace App\Models\Scopes;

use App\Enums\ServiceState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * A draft is seen only by users allowed to view drafts, and only for their own campus; a Department Uploader sees
 * only the drafts of their own department.
 * With nobody signed in (console, seeders) nothing is filtered.
 */
class HideOtherCampusDrafts implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $table = $model->getTable();
        $department = $user->ownDepartment();
        $canSeeDrafts = $user->hasAbility('view_drafts') && $user->campus_id !== null
            && (! $user->isDepartmentUploader() || $department !== null);

        $builder->where(function (Builder $query) use ($table, $user, $canSeeDrafts, $department) {
            $query->where("{$table}.state", '!=', ServiceState::Draft->value);

            if ($canSeeDrafts) {
                $query->orWhere(function (Builder $own) use ($table, $user, $department) {
                    $own->where("{$table}.campus_id", $user->campus_id);

                    if ($department !== null) {
                        $own->where("{$table}.department_id", $department->id);
                    }
                });
            }
        });
    }
}
