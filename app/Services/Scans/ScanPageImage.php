<?php

namespace App\Services\Scans;

use GdImage;
use InvalidArgumentException;

/**
 * Turns whatever the phone sent into a page to store: a JPEG upright by its EXIF orientation, with the long edge no
 * longer than page_max_px, and no metadata. Anything GD cannot decode is refused.
 */
class ScanPageImage
{
    /** Text is as sharp at 70 as at 85, in a much smaller file. The others are for pages too heavy for their share. */
    private const QUALITIES = [70, 55, 40];

    private const MAX_PIXELS = 40_000_000;

    public function normalise(string $bytes): string
    {
        // Check the declared size first: decoding a huge image would exhaust memory.
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('The image is missing, unreadable or too large.');
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            throw new InvalidArgumentException('The bytes are not an image GD can read.');
        }

        $source = $this->upright($source, $this->orientation($bytes));

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, (int) config('extrack.scan.page_max_px') / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        // A fresh white canvas also flattens transparent PNGs onto white.
        $page = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($page, 0, 0, imagecolorallocate($page, 255, 255, 255));
        imagecopyresampled($page, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $this->encode($page);
    }

    /** The JPEG of a page, small enough that a scan with the most pages allowed still fits the file limit. */
    private function encode(GdImage $page): string
    {
        $share = 0.98 * config('extrack.files.max_mb') * 1024 * 1024 / config('extrack.scan.max_pages');

        foreach (self::QUALITIES as $quality) {
            ob_start();
            imagejpeg($page, null, $quality);
            $jpeg = (string) ob_get_clean();

            if (strlen($jpeg) <= $share) {
                break;
            }
        }

        return $jpeg;
    }

    /** The EXIF orientation of a JPEG (1 when there is none, or the file is not a JPEG). */
    private function orientation(string $bytes): int
    {
        if ((@getimagesizefromstring($bytes)[2] ?? null) !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return 1;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream, 'IFD0');
        fclose($stream);

        return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    /** Undoes the EXIF orientation: first the turn (imagerotate is counter-clockwise), then the mirror. */
    private function upright(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => 270,
            8 => 90,
            default => 0,
        };
        $flip = match ($orientation) {
            2, 5 => IMG_FLIP_HORIZONTAL,
            4, 7 => IMG_FLIP_VERTICAL,
            default => null,
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated instanceof GdImage) {
                $image = $rotated;
            }
        }

        if ($flip !== null) {
            imageflip($image, $flip);
        }

        return $image;
    }
}
