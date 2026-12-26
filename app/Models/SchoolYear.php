<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\SchoolYearFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school year, known only by the day it starts. It ends the day before the next one starts; the newest ends a year
 * after its start, less a day. No two start in the same calendar year, so the names never clash.
 */
#[Fillable(['starts_on'])]
class SchoolYear extends Model
{
    /** @use HasFactory<SchoolYearFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date'];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
    }

    /** "SY 2026–2027" */
    public function name(): string
    {
        return "SY {$this->starts_on->year}\u{2013}".($this->starts_on->year + 1);
    }

    public function endsOn(): CarbonImmutable
    {
        $next = static::where('starts_on', '>', $this->starts_on)->orderBy('starts_on')->first();

        return ($next?->starts_on ?? $this->starts_on->addYear())->subDay();
    }

    public function contains(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $day >= $this->starts_on->toDateString() && $day <= $this->endsOn()->toDateString();
    }

    /**
     * Every month the school year touches, first to last, as `Y-m`.
     *
     * @return list<string>
     */
    public function months(): array
    {
        $months = [];
        $end = $this->endsOn();

        for ($month = $this->starts_on->startOfMonth(); $month <= $end; $month = $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    public function hasTargets(): bool
    {
        return $this->targets()->exists();
    }

    /** The school year today falls in, or null before the first one and after the newest one's end. */
    public static function current(?CarbonInterface $today = null): ?self
    {
        return static::containing($today ?? CarbonImmutable::today());
    }

    public static function containing(CarbonInterface $date): ?self
    {
        $year = static::newestFirst()->first(fn (self $year) => $year->starts_on->toDateString() <= $date->toDateString());

        return $year?->contains($date) ? $year : null;
    }

    /**
     * @return Collection<int, SchoolYear>
     */
    public static function newestFirst(): Collection
    {
        return static::orderByDesc('starts_on')->get();
    }

    /** The school year a page shows: the one asked for, else the current one, else the newest. */
    public static function resolve(mixed $requestedId): ?self
    {
        $requested = is_numeric($requestedId) ? static::find((int) $requestedId) : null;

        return $requested ?? static::current() ?? static::newestFirst()->first();
    }
}
