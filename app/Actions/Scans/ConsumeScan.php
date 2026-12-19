<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Spends a scan together with the save that uses its pages: both happen or neither does, so two presses of Save cannot
 * make two records from one scan, and a failed save leaves the pages for the next try.
 */
class ConsumeScan
{
    public const REFUSED = "That phone scan can't be used any more. Scan again or choose a file.";

    /**
     * @template T
     *
     * @param  Closure(): T  $save
     * @param  string  $field  the form field an error belongs to
     * @param  string  $about  put before an error, to say which scan it means
     * @return T
     *
     * @throws ValidationException when the scan was spent, cancelled or got another page meanwhile
     */
    public function during(ScanSession $session, Closure $save, string $field = 'report_file', string $about = ''): mixed
    {
        return DB::transaction(function () use ($session, $save, $field, $about) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->first();
            if ($locked === null || ! in_array($locked->status, [ScanSession::OPEN, ScanSession::FINISHED], true)) {
                throw ValidationException::withMessages([$field => $about.self::REFUSED]);
            }

            // The PDF was made from the pages read a moment ago; one that arrived since would be deleted unseen.
            if ($locked->pages !== $session->pages) {
                throw ValidationException::withMessages([$field => $about.'The phone is still sending pages. Wait until it is done, then save again.']);
            }

            $locked->update(['status' => ScanSession::CONSUMED, 'consumed_at' => now(), 'pages' => []]);
            DB::afterCommit(fn () => Storage::disk(AttachDocument::DISK)->deleteDirectory($locked->directory()));

            return $save();
        });
    }
}
