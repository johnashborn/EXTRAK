<?php

namespace App\Http\Requests;

use App\Models\SchoolYear;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The start date of a school year, added or changed. Only one school year can start in a calendar year, and a changed
 * one stays between its neighbours.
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
            'starts_on' => ['bail', 'required', 'date', 'after_or_equal:2000-01-01', 'before:2101-01-01', $this->freeCalendarYear(...), $this->betweenNeighbours(...)],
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

    /** Moving a school year past another would swap their periods, and with them what their targets judge. */
    private function betweenNeighbours(string $attribute, mixed $value, Closure $fail): void
    {
        $changing = $this->route('schoolYear');
        if ($changing === null) {
            return;
        }

        $day = CarbonImmutable::parse($value)->toDateString();
        $others = SchoolYear::whereKeyNot($changing->getKey());
        $previous = (clone $others)->where('starts_on', '<', $changing->starts_on)->orderByDesc('starts_on')->first();
        $next = (clone $others)->where('starts_on', '>', $changing->starts_on)->orderBy('starts_on')->first();

        if (($previous === null || $day > $previous->starts_on->toDateString())
            && ($next === null || $day < $next->starts_on->toDateString())) {
            return;
        }

        $describe = fn (SchoolYear $year) => "{$year->name()} starts ({$year->starts_on->format('j M Y')})";
        $bounds = array_filter([
            $previous === null ? null : 'after '.$describe($previous),
            $next === null ? null : 'before '.$describe($next),
        ]);

        $fail('The new start date must be '.implode(' and ', $bounds).'.');
    }
}
