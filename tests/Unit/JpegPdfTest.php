<?php

namespace Tests\Unit;

use App\Services\Scans\JpegPdf;
use PHPUnit\Framework\TestCase;

class JpegPdfTest extends TestCase
{
    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 60, 60));
        ob_start();
        imagejpeg($image, null, 80);

        return (string) ob_get_clean();
    }

    public function test_makes_a_pdf_with_one_page_per_jpeg(): void
    {
        $pdf = (new JpegPdf)->make([$this->jpeg(100, 150), $this->jpeg(120, 80)]);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertSame(2, preg_match_all('#/Type /Page(?!s)#', $pdf));
        $this->assertSame(2, substr_count($pdf, '/DCTDecode'));
        $this->assertStringEndsWith('%%EOF', rtrim($pdf));
    }

    public function test_page_height_follows_the_photo_aspect(): void
    {
        $pdf = (new JpegPdf)->make([$this->jpeg(1000, 1500)]);

        $this->assertStringContainsString('/MediaBox [0 0 595 892.5]', $pdf);
    }
}
