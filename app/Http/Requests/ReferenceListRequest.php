<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The scope of a reference list: a municipality for barangays, a campus for departments.
 */
class ReferenceListRequest extends FormRequest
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
        return [
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
        ];
    }

    /** The municipality (barangays) or campus (departments) chosen, if any. */
    public function parentId(string $type): ?int
    {
        $field = $type === 'barangays' ? 'municipality_id' : 'campus_id';

        return (int) ($this->validated($field) ?? 0) ?: null;
    }
}
