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
            // A Department Uploader needs a visible department of the chosen campus (their current one stays valid when
            // editing); every other role must not send one.
            'department_id' => $this->input('role') === Role::DepartmentUploader->value
                ? ['required', 'integer', Rule::exists('departments', 'id')
                    ->where('campus_id', $this->integer('campus_id'))
                    ->where(fn ($query) => $query->where('is_hidden', false)->orWhere('id', $this->currentDepartmentId() ?? 0))]
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'department_id.required' => 'Choose a department of this campus.',
            'department_id.exists' => 'Choose a department of this campus.',
            'department_id.integer' => 'Choose a department of this campus.',
            'department_id.prohibited' => 'Only a Department Uploader has a department.',
        ];
    }

    /** The department the edited account already has, so a department hidden since then does not block saving. */
    protected function currentDepartmentId(): ?int
    {
        return null;
    }
}
