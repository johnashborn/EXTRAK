<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;

/**
 * Tells the President, the campus's Director and the campus's Extension Directors that a record was published.
 */
class RecordPublished extends Notification
{
    public function __construct(private readonly Service $service) {}

    /**
     * The President, and the Campus Director and Extension Directors of the record's campus, when active.
     * Whoever published it is not told about their own action.
     *
     * @return Collection<int, User>
     */
    public static function recipients(Service $service): Collection
    {
        return User::where('is_active', true)
            ->where(fn ($q) => $q->where('role', Role::President->value)
                ->orWhere(fn ($own) => $own->whereIn('role', [Role::CampusDirector->value, Role::ExtensionDirector->value])->where('campus_id', $service->campus_id)))
            ->when($service->published_by, fn ($q, $publisher) => $q->whereKeyNot($publisher))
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
