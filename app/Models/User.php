<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password', 'role', 'campus_id', 'department_id',
    'is_active', 'auth_provider', 'external_id', 'last_login_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Invited, but never signed in: the email can still be corrected. */
    public function isNewInvite(): bool
    {
        return $this->password === null && $this->last_login_at === null;
    }

    public function isDepartmentUploader(): bool
    {
        return $this->role === Role::DepartmentUploader;
    }

    /**
     * The department a Department Uploader works for, when the account is set up properly: the department exists and
     * belongs to the account's own campus. Null for every other role and for a broken account.
     */
    public function ownDepartment(): ?Department
    {
        if (! $this->isDepartmentUploader() || $this->department_id === null || $this->campus_id === null) {
            return null;
        }

        $department = $this->department;

        return $department !== null && (int) $department->campus_id === (int) $this->campus_id ? $department : null;
    }

    /** Can this account start new records? Extension Directors can; a Department Uploader needs a valid, visible department. */
    public function canStartRecords(): bool
    {
        if ($this->campus_id === null) {
            return false;
        }

        return ! $this->isDepartmentUploader() || ($this->ownDepartment() !== null && ! $this->ownDepartment()->is_hidden);
    }

    public function hasAbility(string $ability): bool
    {
        return in_array($this->role?->value, (array) (config('extrack.permissions')[$ability] ?? []), true);
    }

    public function isCampusBound(): bool
    {
        return $this->role !== Role::President;
    }
}
