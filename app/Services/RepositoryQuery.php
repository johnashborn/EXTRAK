<?php

namespace App\Services;

use App\Enums\ServiceState;
use App\Models\SchoolYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns the repository's search, filters and sort into a query on published records.
 */
class RepositoryQuery
{
    public const SORTS = ['newest', 'oldest', 'reached', 'title'];

    /** The columns the search box looks in. */
    private const SEARCH_COLUMNS = ['title', 'description', 'narrative', 'code', 'partners'];

    /**
     * @param  Builder<\App\Models\Service>  $q
     * @param  array<string, mixed>  $filters
     * @return Builder<\App\Models\Service>
     */
    public function apply(Builder $q, array $filters): Builder
    {
        $q->where('state', ServiceState::Published->value);

        if (($term = trim((string) ($filters['q'] ?? ''))) !== '') {
            $q->where(function (Builder $query) use ($term) {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $query->orWhereLike($column, "%{$term}%");
                }
                $query->orWhereHas('municipality', fn (Builder $m) => $m->whereLike('name', "%{$term}%"))
                    ->orWhereHas('barangays', fn (Builder $b) => $b->whereLike('barangays.name', "%{$term}%"));
            });
        }

        foreach (['campus_id', 'department_id', 'category_id', 'municipality_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $q->where($column, (int) $filters[$column]);
            }
        }

        if (filled($filters['barangay_id'] ?? null)) {
            $barangay = (int) $filters['barangay_id'];
            $q->whereHas('barangays', fn (Builder $b) => $b->where('barangays.id', $barangay));
        }

        if (filled($filters['year'] ?? null)) {
            $q->whereYear('end_date', (int) $filters['year']);
        }

        if (filled($filters['school_year'] ?? null)) {
            $q->endedIn(SchoolYear::findOrFail((int) $filters['school_year']));
        }

        if (filled($filters['month'] ?? null)) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $filters['month']);
            $q->whereYear('end_date', $month->year)->whereMonth('end_date', $month->month);
        }

        if (filled($filters['sector_id'] ?? null)) {
            $sector = (int) $filters['sector_id'];
            $q->whereHas('sectors', fn (Builder $s) => $s->where('beneficiary_sectors.id', $sector));
        }

        return match ($filters['sort'] ?? 'newest') {
            'oldest' => $q->orderBy('end_date')->orderBy('id'),
            'reached' => $q->orderByDesc('beneficiaries')->orderByDesc('id'),
            'title' => $q->orderBy('title')->orderBy('id'),
            default => $q->orderByDesc('end_date')->orderByDesc('id'),
        };
    }
}
