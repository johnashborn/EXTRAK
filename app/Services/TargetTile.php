<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\SchoolYear;
use App\Models\User;

/**
 * The dashboard tile that shows where the viewer's own scope stands against its target in the current school year:
 * the university for the President, the campus for its users, and a Department Uploader's own department.
 */
final class TargetTile
{
    public function __construct(private readonly TargetProgress $progress) {}

    /**
     * @return array{label: string, shown: string, note: string, url: string}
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
                'label' => $label, 'shown' => 'Not set', 'note' => 'No school year set yet',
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
            'url' => route('services.index', $scope + ['school_year' => $year->id]),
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
