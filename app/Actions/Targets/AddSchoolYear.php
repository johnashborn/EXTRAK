<?php

namespace App\Actions\Targets;

use App\Models\SchoolYear;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;

class AddSchoolYear
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(User $by, CarbonImmutable $startsOn): SchoolYear
    {
        $year = SchoolYear::create(['starts_on' => $startsOn]);

        $this->log->log($by, 'school_year_added', $year, ['name' => $year->name(), 'starts_on' => $year->starts_on->toDateString()]);

        return $year;
    }
}
