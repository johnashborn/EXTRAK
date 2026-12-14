<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ConsumeScan
{
    /** The pages have become the record's report: the session is spent and its files are deleted. */
    public function handle(ScanSession $session): void
    {
        DB::transaction(function () use ($session) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $locked->update(['status' => ScanSession::CONSUMED, 'consumed_at' => now(), 'pages' => []]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });

        Storage::disk(AttachDocument::DISK)->deleteDirectory($session->directory());
    }
}
