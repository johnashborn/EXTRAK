<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Service;

/**
 * Everything the record page shows, for a record in the repository or a deleted one.
 */
class RecordPage
{
    /**
     * @return array<string, mixed>
     */
    public function data(Service $service): array
    {
        $service->load([
            'campus', 'department', 'category', 'municipality', 'barangays', 'sectors', 'encoder', 'publisher', 'deleter',
            'documents' => fn ($q) => $q->orderBy('id'),
        ]);

        return [
            'service' => $service,
            'history' => ActivityLog::with('user')
                ->where('subject_type', $service->getMorphClass())
                ->where('subject_id', $service->id)
                ->whereIn('action', ['created', 'updated', 'published', 'deleted'])
                ->latest('created_at')->latest('id')->get(),
        ];
    }
}
