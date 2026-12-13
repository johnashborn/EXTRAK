<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;

/**
 * Tells the President and the campus's Director that a record was published.
 */
class RecordPublished extends Notification
{
    public function __construct(private readonly Service $service) {}

    /**
     * The President and the Director of the record's campus, when active.
     *
     * @return Collection<int, User>
     */
    public static function recipients(Service $service): Collection
    {
        return User::where('is_active', true)
            ->where(fn ($q) => $q->where('role', Role::President->value)
                ->orWhere(fn ($director) => $director->where('role', Role::CampusDirector->value)->where('campus_id', $service->campus_id)))
            ->get();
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
        $service = $this->service;

        return [
            'message' => "{$service->campus->name} Campus published {$service->title} ({$service->code}).",
            'url' => route('services.show', $service, false),
        ];
    }
}
