<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;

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
        $user = $this->route('user');

        // The email is the sign-in name, so it can only be corrected while the invite is still unused.
        if ($user instanceof User && $user->isNewInvite()) {
            $rules['email'] = ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)];
        } else {
            unset($rules['email']);
        }

        return $rules;
    }
}
