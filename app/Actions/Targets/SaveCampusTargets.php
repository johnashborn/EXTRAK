<?php

namespace App\Actions\Targets;

use App\Models\Campus;
use App\Models\SchoolYear;
use App\Models\Target;
use App\Models\User;
use App\Notifications\TargetChanged;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Saves the university target of a school year and the campuses' shares of it (spec 6.5). Only numbers that changed
 * are written and logged, and only the campuses whose share changed are told.
 */
class SaveCampusTargets
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<int, ?int>  $shares  campus id => its share, null for no target; a campus left out is not touched
     */
    public function handle(User $by, SchoolYear $year, int $universityTarget, array $shares): void
    {
        $changed = DB::transaction(function () use ($by, $year, $universityTarget, $shares) {
            // The table cannot enforce one row per campus (its department is null), so saves of a year take turns.
            SchoolYear::whereKey($year->getKey())->lockForUpdate()->first();

            // Keyed by campus id; 0 is the university's own row.
            $rows = $year->targets()->whereNull('department_id')->get()->keyBy(fn (Target $row) => (int) $row->campus_id);

            $universityChanged = $this->set($by, $year, null, $rows->get(0), $universityTarget);

            $changed = [];
            foreach (Campus::whereKey(array_keys($shares))->orderBy('name')->get() as $campus) {
                $number = $shares[$campus->id];

                if ($this->set($by, $year, $campus, $rows->get($campus->id), $number)) {
                    $changed[$campus->id] = $number;
                }
            }

            // A removed share leaves no row to say when the year was saved, so the university's row records it.
            // Not logged or notified: its number is the same.
            if (! $universityChanged && $changed !== []) {
                $rows->get(0)->fill(['set_by' => $by->getKey()])->touch();
            }

            return $changed;
        });

        foreach ($changed as $campusId => $number) {
            Notification::send(
                User::where('is_active', true)->where('campus_id', $campusId)->get(),
                TargetChanged::forCampus($year, $campusId, $number),
            );
        }
    }

    /** Writes, changes or removes one row. False when the number is already what was asked. */
    private function set(User $by, SchoolYear $year, ?Campus $campus, ?Target $row, ?int $number): bool
    {
        $from = $row?->services_target;

        if ($from === $number) {
            return false;
        }

        if ($number === null) {
            $row->delete();
        } else {
            $row ??= new Target(['school_year_id' => $year->getKey(), 'campus_id' => $campus?->getKey()]);
            $row->fill(['services_target' => $number, 'set_by' => $by->getKey()])->save();
        }

        // A removed row is gone, so its entry is about the school year.
        $this->log->log($by, 'target_set', $number === null ? $year : $row, [
            'school_year' => $year->name(), 'campus' => $campus?->name, 'from' => $from, 'to' => $number,
        ]);

        return true;
    }
}
