<?php

namespace App\Actions\Scans;

use App\Models\ScanSession;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Runs a save of the record form whose files come partly from phone scans: every scan becomes a temporary PDF, and all
 * of them are spent in the same transaction as the save, so either everything is saved or every scan is kept.
 */
class SaveWithScans
{
    public function __construct(
        private readonly ScanToFile $toFile,
        private readonly ConsumeScan $consume,
    ) {}

    /**
     * @template T
     *
     * @param  array<string, array{session: ScanSession, label: string, name: string, about: string}>  $scans  by form field
     * @param  Closure(array<string, UploadedFile>): T  $save  gets the PDFs under the same form fields
     * @return T
     */
    public function handle(array $scans, Closure $save): mixed
    {
        $files = [];

        try {
            foreach ($scans as $field => $scan) {
                $files[$field] = $this->toFile->handle($scan['session'], $scan['name'], $scan['label'], $field, $scan['about']);
            }

            $run = fn () => $save($files);
            foreach ($scans as $field => $scan) {
                $run = fn () => $this->consume->during($scan['session'], $run, $field, $scan['about']);
            }

            return $run();
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }
    }
}
