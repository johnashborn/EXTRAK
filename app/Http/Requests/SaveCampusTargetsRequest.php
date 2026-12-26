<?php

namespace App\Http\Requests;

use App\Models\Campus;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The university target of a school year and the campuses' shares of it. A blank share means no target.
 */
class SaveCampusTargetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage_targets');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'university' => ['bail', 'required', 'integer', 'between:1,9999'],
            'shares' => ['bail', 'nullable', 'array', $this->knownCampuses(...)],
            'shares.*' => ['bail', 'nullable', 'integer', 'between:0,9999'],
        ];
    }

    public function universityTarget(): int
    {
        return (int) $this->validated('university');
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
        $names = ['university' => 'university target'];

        foreach (Campus::pluck('name', 'id') as $id => $name) {
            $names["shares.{$id}"] = "{$name}'s share";
        }

        return $names;
    }

    private function knownCampuses(string $attribute, mixed $value, Closure $fail): void
    {
        if (array_diff(array_keys($value), Campus::pluck('id')->all()) !== []) {
            $fail('One of the campuses no longer exists. Reload the page and try again.');
        }
    }
}
