<?php

namespace App\Http\Requests;

use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * A campus's shares of its target among its departments. A blank share means no target.
 */
class SaveDepartmentTargetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('divideTarget', $this->campus());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shares' => ['bail', 'nullable', 'array', $this->knownDepartments(...)],
            'shares.*' => ['bail', 'nullable', 'integer', 'between:0,9999'],
        ];
    }

    /**
     * Nothing can be divided before the President has given the campus its target.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $year = $this->schoolYear();

            if (! $year->targets()->where('campus_id', $this->campus()->id)->whereNull('department_id')->exists()) {
                $validator->errors()->add('shares', "The University President has not set {$this->campus()->name}'s target for {$year->name()} yet.");
            }
        }];
    }

    /**
     * @return array<int, ?int>
     */
    public function shares(): array
    {
        return array_map(fn ($share) => $share === null ? null : (int) $share, (array) $this->validated('shares'));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->departments()->mapWithKeys(fn (Department $d) => ["shares.{$d->id}" => "{$d->code}'s share"])->all();
    }

    private function knownDepartments(string $attribute, mixed $value, Closure $fail): void
    {
        if (array_diff(array_keys($value), $this->departments()->pluck('id')->all()) !== []) {
            $fail('One of the departments cannot be given a target. Reload the page and try again.');
        }
    }

    /**
     * @return Collection<int, Department>
     */
    private function departments(): Collection
    {
        return $this->campus()->departments()->takingTarget($this->schoolYear())->get();
    }

    private function campus(): Campus
    {
        return $this->route('campus');
    }

    private function schoolYear(): SchoolYear
    {
        return $this->route('schoolYear');
    }
}
