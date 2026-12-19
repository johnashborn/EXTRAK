<?php

namespace App\Services\Scans;

use InvalidArgumentException;

/**
 * Joins JPEGs into one PDF 1.4 file, one page per photo. Each JPEG is embedded as it is (DCTDecode), so nothing is
 * re-encoded. A page is 595 pt wide (A4 width); its height follows the photo, and the image fills the page.
 */
class JpegPdf
{
    private const PAGE_WIDTH = 595;

    /**
     * @param  list<string>  $jpegBytes
     */
    public function make(array $jpegBytes): string
    {
        if ($jpegBytes === []) {
            throw new InvalidArgumentException('A PDF needs at least one page.');
        }

        $objects = [];
        $pageIds = [];
        $nextId = 3; // 1 = catalog, 2 = page tree

        foreach (array_values($jpegBytes) as $bytes) {
            $info = @getimagesizefromstring($bytes);
            if ($info === false || $info[2] !== IMAGETYPE_JPEG) {
                throw new InvalidArgumentException('Every page must be a JPEG image.');
            }

            [$width, $height] = $info;
            $pageHeight = $this->number(self::PAGE_WIDTH * $height / $width);
            $colourSpace = match ($info['channels'] ?? 3) {
                1 => '/DeviceGray',
                4 => '/DeviceCMYK',
                default => '/DeviceRGB',
            };
            $decode = ($info['channels'] ?? 3) === 4 ? ' /Decode [1 0 1 0 1 0 1 0]' : ''; // Adobe CMYK JPEGs are inverted

            $pageId = $nextId++;
            $contentId = $nextId++;
            $imageId = $nextId++;
            $pageIds[] = $pageId;

            $content = 'q '.self::PAGE_WIDTH." 0 0 {$pageHeight} 0 0 cm /Im0 Do Q";

            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::PAGE_WIDTH." {$pageHeight}] "
                ."/Resources << /XObject << /Im0 {$imageId} 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream";
            $objects[$imageId] = "<< /Type /XObject /Subtype /Image /Width {$width} /Height {$height} /ColorSpace {$colourSpace}"
                ."{$decode} /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($bytes)." >>\nstream\n{$bytes}\nendstream";
        }

        $kids = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $pageIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [{$kids}] /Count ".count($pageIds).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
