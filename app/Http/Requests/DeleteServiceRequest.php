<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeleteServiceRequest extends FormRequest
{
    /** Checked before the reason, so someone without the right gets a 403, not a validation message. */
    public function authorize(): bool
    {
        return $this->user()?->can('delete', $this->route('service')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:255']];
    }

    public function reason(): string
    {
        return trim($this->validated('reason'));
    }
}
