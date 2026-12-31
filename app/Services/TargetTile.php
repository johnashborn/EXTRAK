<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\SchoolYear;
use App\Models\User;

/**
 * The dashboard's targets in the current school year. The tile shows where the viewer's own scope stands: the university
 * for the President, the campus for its users, and a Department Uploader's own department. The panel lists every campus
 * for the President.
 */
final class TargetTile
{
    public function __construct(private readonly TargetProgress $progress) {}

    /**
     * `percent` draws the tile's bar, and is null when there is no target to measure against.
     *
     * @return array{label: string, shown: string, note: string, percent: ?int, url: string}
     */
    public function for(User $user, ?Campus $campus): array
    {
        $department = $campus !== null && $user->isDepartmentUploader() ? $user->ownDepartment() : null;
        $label = match (true) {
            $department !== null => "{$department->code} target",
            $campus !== null => 'Campus target',
            default => 'University target',
        };
        $scope = array_filter(['campus_id' => $campus?->id, 'department_id' => $department?->id]);

        $year = SchoolYear::current();
        if ($year === null) {
            return [
                'label' => $label, 'shown' => 'Not set', 'percent' => null,
                'note' => SchoolYear::query()->exists() ? 'No current school year' : 'No school year set yet',
                'url' => $campus === null ? route('targets.index') : route('services.index', $scope),
            ];
        }

        $progress = match (true) {
            $department !== null => $this->progress->department($year, $department),
            $campus !== null => $this->progress->campus($year, $campus),
            default => $this->progress->university($year),
        };

        $note = $this->note($progress, $year);
        if ($department !== null) {
            $whole = $this->progress->campus($year, $campus);
            $note .= ". {$campus->name}: ".$this->shown($whole).'.';
        }

        return [
            'label' => $label,
            'shown' => $this->shown($progress),
            'note' => $note,
            'percent' => $progress->target === null ? null : $progress->percent(),
            // Campus users open their Campuses page, which defaults to the current school year.
            'url' => match (true) {
                $department !== null => route('tracking.department', [$campus, $department]),
                $campus !== null => route('tracking.campus', $campus),
                default => route('services.index', ['school_year' => $year->id]),
            },
        ];
    }

    /**
     * Every campus against its target. `hasTargets` is false while neither the university nor any campus has one;
     * department shares alone do not count. `anyYear` tells "none current" from "none at all".
     *
     * @return array{year: ?SchoolYear, anyYear: bool, hasTargets: bool, rows: list<array{campus: Campus, progress: Progress}>}
     */
    public function campusPanel(): array
    {
        $year = SchoolYear::current();
        if ($year === null) {
            return ['year' => null, 'anyYear' => SchoolYear::query()->exists(), 'hasTargets' => false, 'rows' => []];
        }

        $progress = $this->progress->campuses($year);

        return [
            'year' => $year,
            'anyYear' => true,
            'hasTargets' => $this->progress->university($year)->target !== null
                || collect($progress)->contains(fn (Progress $p) => $p->target !== null),
            'rows' => Campus::orderBy('name')->get()
                ->map(fn (Campus $c) => ['campus' => $c, 'progress' => $progress[$c->id]])
                ->all(),
        ];
    }

    private function shown(Progress $progress): string
    {
        return $progress->target === null ? 'Not set' : "{$progress->done} of {$progress->target}";
    }

    private function note(Progress $progress, SchoolYear $year): string
    {
        return match (true) {
            $progress->target === null => "None set for {$year->name()}",
            $progress->met() => "Met for {$year->name()}",
            default => "{$progress->left()} to go in {$year->name()}",
        };
    }
}
