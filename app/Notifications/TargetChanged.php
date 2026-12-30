<?php

namespace App\Notifications;

use App\Models\Department;
use App\Models\SchoolYear;
use Illuminate\Notifications\Notification;

/**
 * Tells a campus's users that the President changed or removed the campus's target, or a department's uploaders that
 * the Extension Director changed or removed the department's.
 */
class TargetChanged extends Notification
{
    private function __construct(
        private readonly string $message,
        private readonly string $url,
    ) {}

    public static function forCampus(SchoolYear $year, int $campusId, ?int $target): self
    {
        $name = $year->name();

        return new self(
            $target === null
                ? "Your campus for {$name} no longer has a target."
                : "Your campus's target for {$name} is now ".self::services($target).'.',
            route('tracking.campus', [$campusId, 'school_year' => $year->getKey()], false),
        );
    }

    public static function forDepartment(SchoolYear $year, Department $department, ?int $target): self
    {
        $name = $year->name();

        return new self(
            $target === null
                ? "{$department->code} no longer has a target for {$name}."
                : "{$department->code}'s target for {$name} is now ".self::services($target).'.',
            route('department_targets.edit', [$department->campus_id, 'school_year' => $year->getKey()]),
        );
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        // The path and query only, so the link works on whatever host the reader uses.
        $query = parse_url($this->url, PHP_URL_QUERY);

        return [
            'message' => $this->message,
            'url' => parse_url($this->url, PHP_URL_PATH).($query ? "?{$query}" : ''),
        ];
    }

    private static function services(int $number): string
    {
        return $number.($number === 1 ? ' service' : ' services');
    }
}
