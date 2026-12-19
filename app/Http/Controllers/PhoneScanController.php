<?php

namespace App\Http\Controllers;

use App\Actions\Scans\AddScanPage;
use App\Actions\Scans\FinishScan;
use App\Actions\Scans\RemoveScanPage;
use App\Enums\DocumentKind;
use App\Http\Requests\AddScanPageRequest;
use App\Http\Requests\FinishScanRequest;
use App\Models\ScanSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The phone's side: no sign-in, the link's token is the key. The first device to open a usable link claims it
 * (an http-only cookie); any other device is turned away.
 */
class PhoneScanController extends Controller
{
    private const MESSAGES = [
        'in_use' => 'This link is already in use on another phone.',
        'expired' => 'This link has expired. Make a new QR code on the computer.',
        'consumed' => 'This scan has been saved to the record.',
        'finished' => 'Sent. You can put your phone away.',
    ];

    public function show(Request $request, string $token): Response|View
    {
        $session = $this->find($token);
        $problem = $this->problem($request, $session);

        if ($problem === 'finished') {
            return response()->view('scan.phone', ['session' => $session, 'title' => $this->title($request, $session), 'message' => self::MESSAGES['finished'], 'done' => true]);
        }

        if ($problem !== null) {
            return response()->view('scan.phone', ['session' => $session, 'title' => $this->title($request, $session), 'message' => self::MESSAGES[$problem], 'done' => false], 409);
        }

        $cookie = null;
        if (! $session->isClaimed()) {
            $key = Str::random(40);
            $claimed = ScanSession::whereKey($session->id)->whereNull('device_hash')
                ->update(['device_hash' => hash('sha256', $key), 'claimed_at' => now()]);

            if ($claimed === 0) { // another phone got there first
                return response()->view('scan.phone', ['session' => $session, 'title' => $this->title($request, $session), 'message' => self::MESSAGES['in_use'], 'done' => false], 409);
            }

            $cookie = cookie($this->cookieName($session), $key, (int) config('extrack.scan.phone_minutes'), '/', null, null, true, false, 'lax');
            $session->refresh();
        }

        $response = response()->view('scan.phone', [
            'session' => $session,
            'title' => $this->title($request, $session),
            'message' => null,
            'done' => false,
            'pageIds' => collect($session->pages)->pluck('page_id')->all(),
            'maxPages' => (int) config('extrack.scan.max_pages'),
            'urls' => ['pages' => url("/scan/{$token}/pages"), 'finish' => url("/scan/{$token}/finish")],
        ]);

        return $cookie ? $response->withCookie($cookie) : $response;
    }

    public function store(AddScanPageRequest $request, AddScanPage $add, string $token): JsonResponse
    {
        if ($blocked = $this->blocked($request, $token, $session)) {
            return $blocked;
        }

        $add->handle($session, $request->file('photo'), $request->validated('page_id'), $request->validated('page_ids') ?? []);

        return response()->json(['pages' => $session->pageCount()]);
    }

    public function destroy(Request $request, RemoveScanPage $remove, string $token, string $pageId): JsonResponse
    {
        if ($blocked = $this->blocked($request, $token, $session)) {
            return $blocked;
        }

        $remove->handle($session, $pageId);

        return response()->json(['pages' => $session->pageCount()]);
    }

    public function finish(FinishScanRequest $request, FinishScan $finish, string $token): JsonResponse
    {
        if ($blocked = $this->blocked($request, $token, $session)) {
            return $blocked;
        }

        $finish->handle($session, $request->validated('page_ids'));

        return response()->json(['pages' => $session->pageCount()]);
    }

    private function find(string $token): ScanSession
    {
        return ScanSession::with('service')->where('token_hash', hash('sha256', $token))->first() ?? abort(404);
    }

    /** A JSON refusal when the link cannot take pages from this phone, otherwise null (and $session is set). */
    private function blocked(Request $request, string $token, ?ScanSession &$session): ?JsonResponse
    {
        $session = $this->find($token);
        $problem = $this->problem($request, $session);

        if ($problem === null && ! $session->isClaimed()) {
            $problem = 'in_use'; // the page must be opened first, which claims the link
        }

        return $problem === null ? null : response()->json(['message' => self::MESSAGES[$problem]], 409);
    }

    /** Why this phone cannot use the link right now: consumed | expired | in_use | finished, or null when it can. */
    private function problem(Request $request, ScanSession $session): ?string
    {
        return match (true) {
            $session->status === ScanSession::CONSUMED => 'consumed',
            $session->status === ScanSession::CANCELLED => 'expired',
            $session->isClaimed() && ! $this->isOwnDevice($request, $session) => 'in_use',
            $session->status === ScanSession::FINISHED => 'finished',
            ! $session->isUsableByPhone() => 'expired',
            default => null,
        };
    }

    private function isOwnDevice(Request $request, ScanSession $session): bool
    {
        $key = $request->cookie($this->cookieName($session));

        return is_string($key) && $key !== '' && hash_equals((string) $session->device_hash, hash('sha256', $key));
    }

    private function cookieName(ScanSession $session): string
    {
        return "scan_device_{$session->id}";
    }

    /** What the phone page is headed: the kind of document named in the link, and the record once it has a title. */
    private function title(Request $request, ScanSession $session): string
    {
        $kind = DocumentKind::tryFrom($request->string('for')->toString());
        $title = $session->service?->title;

        return match (true) {
            $kind === null => $title ?: 'Accomplishment report',
            filled($title) => "{$kind->label()}: {$title}",
            default => $kind->label(),
        };
    }
}
