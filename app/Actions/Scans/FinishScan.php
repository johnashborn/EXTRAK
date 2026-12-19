<?php

namespace App\Actions\Scans;

use App\Models\ScanSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinishScan
{
    /**
     * Ends the phone's part. `$pageIds` are the pages the phone shows, in its order: the report gets exactly those, so a
     * page that arrived late goes to its place and one the person removed while offline is left out.
     *
     * @param  list<string>|null  $pageIds
     */
    public function handle(ScanSession $session, ?array $pageIds = null): void
    {
        DB::transaction(function () use ($session, $pageIds) {
            $locked = ScanSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ScanSession::OPEN) {
                return; // cancelled or consumed meanwhile: leave it alone
            }

            $pages = $locked->pages ?? [];
            if ($pageIds !== null) {
                $missing = array_diff($pageIds, array_column($pages, 'page_id'));
                if ($missing !== []) {
                    throw ValidationException::withMessages(['photo' => 'Page '.(array_key_first($missing) + 1).' did not arrive. Remove it and take it again.']);
                }
                $pages = array_values(array_filter(ScanSession::inOrder($pages, $pageIds), fn (array $page) => in_array($page['page_id'], $pageIds, true)));
            }
            if ($pages === []) {
                throw ValidationException::withMessages(['photo' => 'Take a photo of page 1 first.']);
            }

            $locked->update(['status' => ScanSession::FINISHED, 'finished_at' => now(), 'pages' => $pages]);
            $session->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
