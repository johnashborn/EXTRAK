<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many services are expected in a school year: of the whole university (no campus), a campus, or a department.
 */
#[Fillable(['school_year_id', 'campus_id', 'department_id', 'services_target', 'set_by'])]
class Target extends Model
{
    protected function casts(): array
    {
        return ['services_target' => 'integer'];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
