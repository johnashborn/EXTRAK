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

class ScanToFile
{
    public function __construct(private readonly JpegPdf $pdf) {}

    /**
     * Joins the scan's pages, in order, into one PDF in a temporary file, ready to go through the normal upload path.
     * The caller deletes the temporary file when it is done. The scan itself is left as it is (ConsumeScan spends it).
     *
     * @param  string  $label  what was scanned, as in "The scanned report is larger than ..."
     * @param  string  $field  the form field an error belongs to
     * @param  string  $about  put before an error that does not say which scan it means
     *
     * @throws ValidationException when the pages are gone, or the PDF is larger than the file limit
     */
    public function handle(ScanSession $session, string $name, string $label = 'report', string $field = 'report_file', string $about = ''): UploadedFile
    {
        $disk = Storage::disk(AttachDocument::DISK);
        $pages = array_map(
            fn (array $page) => $disk->get($session->directory().'/'.$page['file']),
            array_values($session->pages ?? []),
        );

        if ($pages === [] || in_array(null, $pages, true)) { // another save used them a moment ago
            throw ValidationException::withMessages([$field => $about.ConsumeScan::REFUSED]);
        }

        $pdf = $this->pdf->make($pages);

        $maxMb = config('extrack.files.max_mb');
        if (strlen($pdf) > (float) $maxMb * 1024 * 1024) {
            throw ValidationException::withMessages([
                $field => "The scanned {$label} is larger than {$maxMb} MB. Remove some pages or scan again.",
            ]);
        }

        $path = tempnam(sys_get_temp_dir(), 'scan');
        if ($path === false || file_put_contents($path, $pdf) === false) {
            $path !== false && @unlink($path);

            throw new RuntimeException('Could not write the scanned pages to a temporary file.');
        }

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    /**
     * "<title> – scanned report.pdf", with the characters Windows does not allow in a file name taken out. A name the
     * record already has gets a number, so two attendance sheets can be told apart.
     *
     * @param  list<string>  $taken
     */
    public static function name(string $title, string $label, array $taken = []): string
    {
        $safe = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]+/u', '', $title) ?? '';
        $safe = trim(preg_replace('/\s+/u', ' ', $safe) ?? '', ' .');
        $safe = rtrim(Str::limit($safe, 150, ''), ' .');

        $base = ($safe !== '' ? $safe : 'Accomplishment report')." – scanned {$label}";
        $name = "{$base}.pdf";
        for ($n = 2; in_array($name, $taken, true); $n++) {
            $name = "{$base} {$n}.pdf";
        }

        return $name;
    }
}
