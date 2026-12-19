<?php

namespace App\Http\Controllers;

use App\Actions\Scans\CancelScan;
use App\Actions\Scans\StartScan;
use App\Http\Requests\StartScanRequest;
use App\Models\ScanSession;
use App\Services\Scans\ScanQrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The computer's side of a phone scan: start it, watch it, end it. Only the user who started it may. */
class ScanController extends Controller
{
    public function store(StartScanRequest $request, StartScan $start, ScanQrCode $qr): JsonResponse
    {
        ['session' => $session, 'url' => $url] = $start->handle($request->user(), $request->service(), $request->kind());

        return response()->json([
            'id' => $session->id,
            'url' => $url,
            'qr' => $qr->svg($url),
            'localhost' => in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true),
        ]);
    }

    public function show(Request $request, ScanSession $scanSession): JsonResponse
    {
        $this->own($request, $scanSession);

        return response()->json(['state' => $scanSession->state(), 'pages' => $scanSession->pageCount()]);
    }

    public function destroy(Request $request, ScanSession $scanSession, CancelScan $cancel): JsonResponse
    {
        $this->own($request, $scanSession);
        $cancel->handle($scanSession);

        return response()->json(['state' => $scanSession->state(), 'pages' => $scanSession->pageCount()]);
    }

    private function own(Request $request, ScanSession $scanSession): void
    {
        abort_unless((int) $scanSession->user_id === (int) $request->user()->id, 404);
    }
}
