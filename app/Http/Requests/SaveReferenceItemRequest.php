<?php

namespace App\Http\Requests;

use App\Services\ReferenceTypes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding or renaming one reference item. Names are unique within their scope:
 * all of a kind, a municipality's barangays, or a campus's departments.
 */
class SaveReferenceItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage_reference');
    }

    public function type(): string
    {
        return (string) $this->route('type');
    }

    /** The item being renamed, or null when adding. */
    private function itemId(): ?int
    {
        return $this->route('item') !== null ? (int) $this->route('item') : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->itemId();
        $unique = fn (string $table, string $column, ?string $scopeColumn = null, mixed $scope = null) => Rule::unique($table, $column)
            ->ignore($id)
            ->when($scopeColumn !== null, fn ($rule) => $rule->where($scopeColumn, $scope));

        return match ($this->type()) {
            'campuses' => ['name' => ['required', 'string', 'max:50', $unique('campuses', 'name')]],
            'categories' => ['name' => ['required', 'string', 'max:100', $unique('categories', 'name')]],
            'sectors' => ['name' => ['required', 'string', 'max:100', $unique('beneficiary_sectors', 'name')]],
            'barangays' => [
                'municipality_id' => [$id === null ? 'required' : 'prohibited', 'integer', 'exists:municipalities,id'],
                'name' => ['required', 'string', 'max:100', $unique('barangays', 'name', 'municipality_id', $this->municipalityId())],
            ],
            'departments' => [
                'campus_id' => [$id === null ? 'required' : 'prohibited', 'integer', 'exists:campuses,id'],
                'code' => ['required', 'string', 'max:20', $unique('departments', 'code', 'campus_id', $this->campusId())],
                'name' => ['required', 'string', 'max:255', $unique('departments', 'name', 'campus_id', $this->campusId())],
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'This name is already in use here.',
            'code.unique' => 'This code is already used by another department of the campus.',
        ];
    }

    private function municipalityId(): mixed
    {
        return $this->itemId() === null
            ? $this->input('municipality_id')
            : ReferenceTypes::find('barangays', $this->itemId())->municipality_id;
    }

    private function campusId(): mixed
    {
        return $this->itemId() === null
            ? $this->input('campus_id')
            : ReferenceTypes::find('departments', $this->itemId())->campus_id;
    }
}
