<?php

namespace App\Notifications;

use App\Models\SchoolYear;
use Illuminate\Notifications\Notification;

/**
 * Tells a campus's users that the President changed or removed the campus's target.
 */
class TargetChanged extends Notification
{
    public function __construct(
        private readonly SchoolYear $year,
        private readonly int $campusId,
        private readonly ?int $target,
    ) {}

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
        $year = $this->year->name();

        return [
            'message' => $this->target === null
                ? "Your campus for {$year} no longer has a target."
                : "Your campus's target for {$year} is now {$this->target} ".($this->target === 1 ? 'service' : 'services').'.',
            // The path only, so the link works on whatever host the reader uses.
            'url' => parse_url(url('/campuses/'.$this->campusId), PHP_URL_PATH),
        ];
    }
}
