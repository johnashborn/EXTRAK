<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // There is exactly one President; the IT handover command (extrack:president) is the only way to make one.
            'role' => ['required', Rule::enum(Role::class)->except([Role::President])],
            'campus_id' => ['required', 'integer', 'exists:campuses,id'],
        ];
    }
}
