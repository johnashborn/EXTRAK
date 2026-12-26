<?php

namespace App\Actions\Targets;

use App\Models\SchoolYear;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;

class ChangeSchoolYearStart
{
    public function __construct(private readonly ActivityLogger $log) {}

    public function handle(User $by, SchoolYear $year, CarbonImmutable $startsOn): SchoolYear
    {
        $from = $year->starts_on->toDateString();
        $to = $startsOn->toDateString();

        if ($from !== $to) {
            $year->update(['starts_on' => $startsOn]);
            $this->log->log($by, 'school_year_changed', $year, ['from' => $from, 'to' => $to]);
        }

        return $year;
    }
}
