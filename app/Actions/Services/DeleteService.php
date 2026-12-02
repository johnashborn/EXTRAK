<?php

namespace App\Actions\Services;

use App\Models\Service;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Takes a published record out of the repository. The row is kept (soft delete) with who removed it and why.
 */
class DeleteService
{
    public function __construct(private readonly ActivityLogger $log)
    {
    }

    public function handle(User $by, Service $s, string $reason): void
    {
        DB::transaction(function () use ($by, $s, $reason) {
            $s->forceFill(['deleted_by' => $by->id, 'delete_reason' => $reason])->save();
            $this->log->log($by, 'deleted', $s, ['reason' => $reason, 'code' => $s->code]);
            $s->delete();
        });
    }
}
