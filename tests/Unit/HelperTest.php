<?php

namespace Tests\Unit;

use Tests\TestCase;

class HelperTest extends TestCase
{
    public function test_rupiah_formats_numbers_correctly(): void
    {
        $this->assertSame('Rp0', rupiah(0));
        $this->assertSame('Rp12.500', rupiah(12500));
        $this->assertSame('Rp1.250.000', rupiah(1250000));
        $this->assertSame('-Rp5.000', rupiah(-5000));
        $this->assertSame('21.000', format_dots(21000));
    }
}
