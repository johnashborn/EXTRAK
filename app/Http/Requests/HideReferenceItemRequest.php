<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HideReferenceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage_reference');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['is_hidden' => ['required', 'boolean']];
    }

    public function hidden(): bool
    {
        return $this->boolean('is_hidden');
    }
}
