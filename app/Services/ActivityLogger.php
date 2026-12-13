<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * Logs that a user opened a file, unless they already did within config('extrack.activity.view_repeat_minutes').
     */
    public function logView(?User $by, Model $document): ?ActivityLog
    {
        $minutes = (int) config('extrack.activity.view_repeat_minutes');

        $recent = $minutes > 0 && ActivityLog::where('action', 'document_viewed')
            ->where('user_id', $by?->id)
            ->where('subject_type', $document->getMorphClass())
            ->where('subject_id', $document->getKey())
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->exists();

        return $recent ? null : $this->log($by, 'document_viewed', $document);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function log(?User $by, string $action, Model $subject, array $changes = []): ActivityLog
    {
        return ActivityLog::create([
            'user_id' => $by?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'changes' => $changes === [] ? null : $changes,
        ]);
    }
}
