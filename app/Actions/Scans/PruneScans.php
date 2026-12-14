<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use Illuminate\Support\Facades\Storage;

/**
 * Clean-up: sessions older than keep_hours go with their files; the files of consumed and cancelled sessions go at once;
 * folders whose session row no longer exists (its user or record was deleted) go too.
 */
class PruneScans
{
    public function handle(): void
    {
        $disk = Storage::disk(AttachDocument::DISK);

        ScanSession::where('created_at', '<', now()->subHours((int) config('extrack.scan.keep_hours')))
            ->each(function (ScanSession $session) use ($disk) {
                $disk->deleteDirectory($session->directory());
                $session->delete();
            });

        ScanSession::whereIn('status', [ScanSession::CONSUMED, ScanSession::CANCELLED])
            ->each(fn (ScanSession $session) => $disk->deleteDirectory($session->directory()));

        $known = ScanSession::pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach ($disk->directories('scans') as $directory) {
            if (! in_array(basename($directory), $known, true)) {
                $disk->deleteDirectory($directory);
            }
        }
    }
}
