<?php

namespace App\Http\Requests;

use App\Models\SchoolYear;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The start date of a school year, added or changed. Only one school year can start in a calendar year.
 */
class SchoolYearRequest extends FormRequest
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
            'starts_on' => ['bail', 'required', 'date', 'after_or_equal:2000-01-01', 'before:2101-01-01', $this->freeCalendarYear(...)],
        ];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('starts_on'))->startOfDay();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['starts_on' => 'start date'];
    }

    private function freeCalendarYear(string $attribute, mixed $value, Closure $fail): void
    {
        $year = CarbonImmutable::parse($value)->year;
        $changing = $this->route('schoolYear');

        $taken = SchoolYear::whereYear('starts_on', $year)
            ->when($changing !== null, fn ($query) => $query->whereKeyNot($changing->getKey()))
            ->exists();

        if ($taken) {
            $fail("Another school year already starts in {$year}.");
        }
    }
}
