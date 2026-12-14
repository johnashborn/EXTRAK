<?php

namespace App\Actions\Scans;

use App\Actions\Documents\AttachDocument;
use App\Models\ScanSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RemoveScanPage
{
    public function handle(ScanSession $session, string $pageId): void
    {
        DB::transaction(function () use ($session, $pageId) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $page = collect($locked->pages)->firstWhere('page_id', $pageId);

            if ($page === null) {
                return;
            }

            Storage::disk(AttachDocument::DISK)->delete($locked->directory().'/'.$page['file']);
            $locked->update(['pages' => collect($locked->pages)->reject(fn ($p) => $p['page_id'] === $pageId)->values()->all()]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
