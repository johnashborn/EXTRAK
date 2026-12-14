<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use App\Services\Scans\JpegPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ScanToReportFile
{
    public function __construct(private readonly JpegPdf $pdf) {}

    /**
     * Joins the scan's pages, in order, into one PDF in a temporary file, ready to go through the normal report path.
     * The caller deletes the temporary file when it is done. The scan itself is left as it is (ConsumeScan spends it).
     *
     * @throws ValidationException when the PDF is larger than the file limit
     */
    public function handle(ScanSession $session, string $title): UploadedFile
    {
        $disk = Storage::disk(AttachDocument::DISK);
        $pages = array_map(
            fn (array $page) => (string) $disk->get($session->directory().'/'.$page['file']),
            array_values($session->pages ?? []),
        );

        $pdf = $this->pdf->make($pages);

        $maxMb = config('extrack.files.max_mb');
        if (strlen($pdf) > (float) $maxMb * 1024 * 1024) {
            throw ValidationException::withMessages([
                'report_file' => "The scanned report is larger than {$maxMb} MB. Remove some pages or scan again.",
            ]);
        }

        $path = tempnam(sys_get_temp_dir(), 'scan');
        if ($path === false || file_put_contents($path, $pdf) === false) {
            throw new RuntimeException('Could not write the scanned report to a temporary file.');
        }

        return new UploadedFile($path, $this->fileName($title), 'application/pdf', null, true);
    }

    /** "<title> – scanned report.pdf", with the characters Windows does not allow in a file name taken out. */
    private function fileName(string $title): string
    {
        $safe = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]+/u', '', $title) ?? '';
        $safe = trim(preg_replace('/\s+/u', ' ', $safe) ?? '', ' .');
        $safe = rtrim(Str::limit($safe, 150, ''), ' .');

        return ($safe !== '' ? $safe : 'Accomplishment report').' – scanned report.pdf';
    }
}
