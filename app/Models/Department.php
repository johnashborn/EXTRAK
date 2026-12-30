<?php

namespace App\Models;

use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A department (college) of one campus. Hidden departments are no longer offered for new records.
 */
#[Fillable(['campus_id', 'code', 'name', 'is_hidden'])]
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_hidden' => 'boolean'];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @param  Builder<Department>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_hidden', false);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class);
    }

    /**
     * The departments that can be given a target for a school year: the visible ones, and hidden ones that already
     * have one, so that it can still be cleared.
     *
     * @param  Builder<Department>  $query
     */
    public function scopeTakingTarget(Builder $query, SchoolYear $year): void
    {
        $query->where(fn (Builder $q) => $q->where('is_hidden', false)
            ->orWhereHas('targets', fn (Builder $t) => $t->where('school_year_id', $year->getKey())));
    }

    /**
     * The departments a record of this campus can take: the visible ones, plus the record's own when it is hidden.
     *
     * @return Collection<int, Department>
     */
    public static function offeredTo(int $campusId, ?int $current = null): Collection
    {
        return static::where('campus_id', $campusId)
            ->where(fn (Builder $q) => $q->where('is_hidden', false)->orWhere('id', $current ?? 0))
            ->orderBy('code')->get();
    }

    /**
     * Every campus's departments for a filter list: the visible ones, plus the one already chosen when it is hidden.
     * Ordered by campus name, then code.
     *
     * @return Collection<int, Department>
     */
    public static function forFilter(?int $chosen = null): Collection
    {
        return static::with('campus')
            ->where(fn (Builder $q) => $q->where('is_hidden', false)->orWhere('id', $chosen ?? 0))
            ->get()->sortBy('code')->sortBy(fn (Department $d) => $d->campus->name)->values();
    }

    /** "CCIS · College of Computing and Information Sciences" */
    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }
}
