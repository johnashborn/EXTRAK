<?php

namespace Tests\Unit;

use App\Services\CompactNumber;
use PHPUnit\Framework\TestCase;

class CompactNumberTest extends TestCase
{
    public function test_people(): void
    {
        $this->assertSame('99,999', CompactNumber::people(99_999));
        $this->assertSame('100K', CompactNumber::people(100_000));
        $this->assertSame('123.5K', CompactNumber::people(123_456));
        $this->assertSame('1M', CompactNumber::people(999_950));
        $this->assertSame('1M', CompactNumber::people(999_999));
        $this->assertSame('123.5M', CompactNumber::people(123_456_789));
        $this->assertSame('0', CompactNumber::people(null));
    }

    public function test_pesos(): void
    {
        $this->assertSame('₱999,999.99', CompactNumber::pesos(999_999.99));
        $this->assertSame('₱1M', CompactNumber::pesos(1_000_000));
        $this->assertSame('₱1.23M', CompactNumber::pesos(1_234_567));
        $this->assertSame('₱1B', CompactNumber::pesos(999_999_999));
        $this->assertSame('₱1.23B', CompactNumber::pesos(1_234_566_789.05));
        $this->assertSame('₱0.00', CompactNumber::pesos(null));
        $this->assertSame('₱0.00', CompactNumber::exactPesos(null));
    }
}
