<?php

namespace App\Actions\Targets;

use App\Enums\Role;
use App\Models\Campus;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Target;
use App\Models\User;
use App\Notifications\TargetChanged;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Saves a campus's division of its target among its departments (spec 6.5). Only numbers that changed are written and
 * logged, and only the uploaders of a department whose number changed are told. The campus's own share is not touched.
 */
class SaveDepartmentTargets
{
    public function __construct(private readonly ActivityLogger $log) {}

    /**
     * @param  array<int, ?int>  $shares  department id => its share, null for no target; a department left out is not
     *                                    touched
     */
    public function handle(User $by, SchoolYear $year, Campus $campus, array $shares): void
    {
        $changed = DB::transaction(function () use ($by, $year, $campus, $shares) {
            // The table cannot enforce one row per department and year, so saves of a year take turns.
            SchoolYear::whereKey($year->getKey())->lockForUpdate()->first();

            $rows = $year->targets()->where('campus_id', $campus->getKey())->whereNotNull('department_id')->get()
                ->keyBy(fn (Target $row) => (int) $row->department_id);

            $changed = [];
            foreach ($campus->departments()->whereKey(array_keys($shares))->get() as $department) {
                $number = $shares[$department->id];

                if ($this->set($by, $year, $campus, $department, $rows->get($department->id), $number)) {
                    $changed[] = [$department, $number];
                }
            }

            // A removed share leaves no row to say when the campus was last divided, so one that stays records it.
            if ($changed !== [] && array_filter(array_column($changed, 1), fn (?int $n) => $n !== null) === []) {
                // By `exists`: touching a deleted row would insert it again.
                $rows->first(fn (Target $row) => $row->exists)?->fill(['set_by' => $by->getKey()])->touch();
            }

            return $changed;
        });

        foreach ($changed as [$department, $number]) {
            Notification::send(
                User::where('is_active', true)->where('role', Role::DepartmentUploader->value)
                    ->where('department_id', $department->id)->get(),
                TargetChanged::forDepartment($year, $department, $number),
            );
        }
    }

    /** Writes, changes or removes one row. False when the number is already what was asked. */
    private function set(User $by, SchoolYear $year, Campus $campus, Department $department, ?Target $row, ?int $number): bool
    {
        $from = $row?->services_target;

        if ($from === $number) {
            return false;
        }

        if ($number === null) {
            $row->delete();
        } else {
            $row ??= new Target([
                'school_year_id' => $year->getKey(), 'campus_id' => $campus->getKey(), 'department_id' => $department->getKey(),
            ]);
            $row->fill(['services_target' => $number, 'set_by' => $by->getKey()])->save();
        }

        // A removed row is gone, so its entry is about the school year.
        $this->log->log($by, 'department_target_set', $number === null ? $year : $row, [
            'school_year' => $year->name(), 'campus' => $campus->name, 'department' => $department->code,
            'from' => $from, 'to' => $number,
        ]);

        return true;
    }
}
