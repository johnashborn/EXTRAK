<?php

namespace App\Services\Scans;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class ScanQrCode
{
    /** The link as an inline SVG QR code, about 220 px wide. */
    public function svg(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd));

        // Drop the XML prolog so the markup can sit inside a page.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $writer->writeString($url)));
    }
}
