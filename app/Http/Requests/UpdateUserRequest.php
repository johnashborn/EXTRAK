<?php

namespace App\Http\Requests;

use App\Models\User;

class UpdateUserRequest extends InviteUserRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('user')) ?? false;
    }

    protected function currentDepartmentId(): ?int
    {
        $user = $this->route('user');

        return $user instanceof User ? $user->department_id : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['email']);

        return $rules;
    }
}
