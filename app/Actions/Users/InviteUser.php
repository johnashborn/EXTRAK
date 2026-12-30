<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SignInLinks;

class InviteUser
{
    public function __construct(
        private readonly ActivityLogger $log,
        private readonly SignInLinks $links,
    ) {}

    /**
     * Creates the user with no password and returns the signed invite link. Nothing is sent. `$by` is null for a server command.
     *
     * @param  array{name: string, email: string, role: string|Role, campus_id?: int|null, department_id?: int|null, outside_reason?: string|null}  $data
     * @return array{user: User, url: string}
     */
    public function handle(?User $by, array $data): array
    {
        $role = $data['role'] instanceof Role ? $data['role'] : Role::from($data['role']);

        $user = new User;
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->role = $role;
        $user->campus_id = $role === Role::President ? null : ($data['campus_id'] ?? null);
        $user->department_id = $role === Role::DepartmentUploader ? ($data['department_id'] ?? null) : null;
        $user->is_active = true;
        $user->auth_provider = config('extrack.auth_provider');
        $user->password = null;
        $user->save();

        $this->log->log($by, 'user_invited', $user, [
            'email' => $user->email,
            'role' => $role->value,
            'campus_id' => $user->campus_id,
            'department_id' => $user->department_id,
            // Why the President let in an email that is not a BISU account (a special case).
            ...(filled($data['outside_reason'] ?? null) ? ['outside_email' => $data['outside_reason']] : []),
        ]);

        return ['user' => $user, 'url' => $this->links->make($user)];
    }
}
