<?php

namespace App\Http\Requests;

use App\Models\Service;
use App\Services\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * The map's campus, department, category, year and school-year filters. On the page a bad value sends the person back to the plain map
 * with a message; on the data route it is a 422 in the standard JSON shape.
 */
class MapFiltersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', Service::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'school_year' => ['nullable', 'integer', Rule::exists('school_years', 'id')],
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
        if ($this->routeIs('map.data')) {
            throw new HttpResponseException(
                ApiResponse::error('Some map filters were not valid.', $validator->errors()->toArray())
            );
        }

        throw new HttpResponseException(
            redirect()->route('map.index')->withErrors($validator)
        );
    }
}
