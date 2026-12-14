<?php

namespace App\Actions\Scans;

use App\Models\ScanSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinishScan
{
    public function handle(ScanSession $session): void
    {
        DB::transaction(function () use ($session) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ScanSession::OPEN) {
                return; // cancelled or consumed meanwhile: leave it alone
            }

            if ($locked->pageCount() === 0) {
                throw ValidationException::withMessages(['photo' => 'Take a photo of page 1 first.']);
            }

            $locked->update(['status' => ScanSession::FINISHED, 'finished_at' => now()]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
