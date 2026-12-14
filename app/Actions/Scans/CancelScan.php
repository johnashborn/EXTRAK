<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CancelScan
{
    /** Ends the scan: the phone's link stops working and the pages are deleted. A consumed scan is left as it is. */
    public function handle(ScanSession $session): void
    {
        $cancelled = DB::transaction(function () use ($session) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [ScanSession::CONSUMED, ScanSession::CANCELLED], true)) {
                return false;
            }

            $locked->update(['status' => ScanSession::CANCELLED, 'pages' => []]);
            $session->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($cancelled) {
            Storage::disk(AttachDocument::DISK)->deleteDirectory($session->directory());
        }
    }
}
