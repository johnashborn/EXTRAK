<?php

namespace App\Http\Requests;

use App\Services\RepositoryQuery;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * The repository's search box and filters. A bad value sends the person back to the plain list with a message.
 */
class RepositoryFiltersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'campus_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'category_id' => ['nullable', 'integer'],
            'municipality_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'sector_id' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
            'school_year' => ['nullable', 'integer', Rule::exists('school_years', 'id')],
            'month' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'sort' => ['nullable', Rule::in(RepositoryQuery::SORTS)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->validated();
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            redirect()->route('services.index')->withErrors($validator)
        );
    }
}
