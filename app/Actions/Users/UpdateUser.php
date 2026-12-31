<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\UserManagerGuard;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly UserManagerGuard $managers,
    ) {}

    /**
     * @param  array{name: string, email?: string, role: string|Role, campus_id?: int|string|null, department_id?: int|string|null, outside_reason?: string|null}  $data
     */
    public function handle(User $by, User $target, array $data): User
    {
        $role = $data['role'] instanceof Role ? $data['role'] : Role::from($data['role']);
        $campusId = $role === Role::President || empty($data['campus_id']) ? null : (int) $data['campus_id'];

        // Only a Department Uploader has a department.
        $departmentId = $role === Role::DepartmentUploader && ! empty($data['department_id']) ? (int) $data['department_id'] : null;

        $accessChanges = $target->role !== $role || $target->campus_id !== $campusId || $target->department_id !== $departmentId;

        if ($accessChanges) {
            $this->managers->assertAnotherManagerRemains($target, $role, true, 'role');

            if ($by->is($target)) {
                throw ValidationException::withMessages([
                    'role' => "You can't change your own role, campus or department.",
                ]);
            }
        }

        $target->name = $data['name'];
        // Capitals alone do not make another email: the stored one stays, and with it the link already sent.
        if (isset($data['email']) && $target->isNewInvite() && Str::lower($data['email']) !== Str::lower($target->email)) {
            $target->email = $data['email'];
        }
        $target->role = $role;
        $target->campus_id = $campusId;
        $target->department_id = $departmentId;

        $changes = [];
        foreach (array_keys($target->getDirty()) as $field) {
            $old = $target->getOriginal($field);
            $new = $target->getAttribute($field);
            $changes[$field] = [
                'from' => $old instanceof Role ? $old->value : $old,
                'to' => $new instanceof Role ? $new->value : $new,
            ];
        }

        $target->save();

        // A corrected email that is not a BISU account carries the President's reason (a special case).
        if (isset($changes['email']) && filled($data['outside_reason'] ?? null)) {
            $changes['outside_email'] = $data['outside_reason'];
        }

        if ($changes !== []) {
            $this->log->log($by, 'user_updated', $target, $changes);
        }

        return $target;
    }
}
