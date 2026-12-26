<?php

namespace App\Actions\Targets;

use App\Models\SchoolYear;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Validation\ValidationException;

class RemoveSchoolYear
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @throws ValidationException when the school year has targets
     */
    public function handle(User $by, SchoolYear $year): void
    {
        if ($year->hasTargets()) {
            throw ValidationException::withMessages(['starts_on' => 'This school year has targets, so it cannot be removed.']);
        }

        $name = $year->name();
        $year->delete();

        $this->log->log($by, 'school_year_removed', $year, ['name' => $name]);
    }
}
