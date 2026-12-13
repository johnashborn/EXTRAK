<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * For reference lists with an `is_hidden` column: hidden items are left out of form choices,
 * but a record that already uses one keeps it.
 */
trait CanBeHidden
{
    public function initializeCanBeHidden(): void
    {
        $this->mergeCasts(['is_hidden' => 'boolean']);
    }

    /**
     * The items a form can offer: the visible ones, plus any hidden item a record already uses.
     *
     * @param  Builder<static>  $query
     * @param  array<int, int|string|null>  $current
     */
    public function scopeOffered(Builder $query, array $current = []): void
    {
        $ids = array_map('intval', array_filter($current, fn ($id) => $id !== null && $id !== ''));

        $query->where(fn (Builder $q) => $q->where('is_hidden', false)->orWhereIn($this->getQualifiedKeyName(), $ids));
    }
}
