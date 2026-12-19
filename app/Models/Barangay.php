<?php

namespace App\Models;

use App\Models\Concerns\CanBeHidden;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['psgc_code', 'municipality_id', 'name', 'latitude', 'longitude', 'is_hidden'])]
class Barangay extends Model
{
    use CanBeHidden;

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
