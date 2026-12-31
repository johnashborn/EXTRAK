<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Support\Str;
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
            $rules['email'] = ['sometimes', ...$this->emailRules(), Rule::unique('users', 'email')->ignore($user->id)];
        } else {
            unset($rules['email']);
        }

        // An email left as it is was already accepted, so a special case needs no new tick or reason.
        if (! $this->changesEmail()) {
            $rules['outside_reason'] = ['nullable', 'string', 'max:200'];
        }

        return $rules;
    }

    /**
     * @return list<mixed>
     */
    protected function emailRules(): array
    {
        return $this->changesEmail() ? parent::emailRules() : ['required', 'string', 'email', 'max:255'];
    }

    /** Whether the submitted email differs, ignoring case, from the one the account has. */
    private function changesEmail(): bool
    {
        $user = $this->route('user');
        $email = $this->input('email');

        return ! $user instanceof User || ! is_string($email) || Str::lower($email) !== Str::lower($user->email);
    }
}
