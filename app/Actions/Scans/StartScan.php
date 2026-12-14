<?php

namespace App\Actions\Scans;

use App\Models\ScanSession;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Str;

class StartScan
{
    public function __construct(private readonly PruneScans $prune) {}

    /** @return array{session: ScanSession, url: string} */
    public function handle(User $by, ?Service $service): array
    {
        $this->prune->handle();

        $token = Str::random(48); // shown once, in the link; only its hash is kept

        $session = ScanSession::create([
            'user_id' => $by->id,
            'service_id' => $service?->id,
            'token_hash' => hash('sha256', $token),
            'status' => ScanSession::OPEN,
            'pages' => [],
        ]);

        return ['session' => $session, 'url' => rtrim((string) config('extrack.scan.phone_url'), '/').'/scan/'.$token];
    }
}
