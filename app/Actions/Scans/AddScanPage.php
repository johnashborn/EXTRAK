<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use App\Services\Scans\ScanPageImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AddScanPage
{
    public function __construct(private readonly ScanPageImage $images) {}

    /**
     * A page id that is already in the session is ignored, so a retried upload adds nothing. `$order` is the phone's own
     * list, so a page that failed and arrived later still goes to its place.
     *
     * @param  list<string>  $order
     */
    public function handle(ScanSession $session, UploadedFile $photo, string $pageId, array $order = []): void
    {
        if (collect($session->pages)->contains('page_id', $pageId)) {
            return;
        }

        try {
            $jpeg = $this->images->normalise((string) file_get_contents($photo->getRealPath()));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['photo' => 'That file is not a photo.']);
        }

        $disk = Storage::disk(AttachDocument::DISK);

        DB::transaction(function () use ($session, $pageId, $order, $jpeg, $disk) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isUsableByPhone()) {
                throw ValidationException::withMessages(['photo' => 'This link has expired. Make a new QR code on the computer.']);
            }

            $pages = $locked->pages;

            if (collect($pages)->contains('page_id', $pageId)) {
                return;
            }

            if (count($pages) >= (int) config('extrack.scan.max_pages')) {
                throw ValidationException::withMessages([
                    'photo' => 'This scan already has the most pages allowed ('.config('extrack.scan.max_pages').').',
                ]);
            }

            $file = Str::random(20).'.jpg';
            $disk->put($locked->directory().'/'.$file, $jpeg);

            $pages[] = ['page_id' => $pageId, 'file' => $file];
            $locked->update(['pages' => ScanSession::inOrder($pages, $order)]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
