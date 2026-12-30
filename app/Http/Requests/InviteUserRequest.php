<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\User;
use App\Rules\UniversityEmail;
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
            'email' => [...$this->emailRules(), 'unique:users,email'],
            // A special case: the President lets in an email that is not a BISU account, and says why (activity log).
            'outside_email' => ['sometimes', 'boolean'],
            'outside_reason' => ['nullable', 'required_if_accepted:outside_email', 'string', 'max:200'],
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
            'outside_reason.required_if_accepted' => 'Say why this person has no BISU email.',
        ];
    }

    /**
     * The email must be a BISU account unless the President ticked the special case.
     *
     * @return list<mixed>
     */
    protected function emailRules(): array
    {
        return ['required', 'string', 'email', 'max:255', ...($this->boolean('outside_email') ? [] : [new UniversityEmail])];
    }

    /** Why a non-BISU email was let in, or null when the email is a BISU account and needs no reason. */
    public function outsideReason(): ?string
    {
        $email = (string) $this->validated('email', '');

        return $email !== '' && ! UniversityEmail::matches($email) ? $this->validated('outside_reason') : null;
    }

    /** The department the edited account already has, so a department hidden since then does not block saving. */
    protected function currentDepartmentId(): ?int
    {
        return null;
    }
}
