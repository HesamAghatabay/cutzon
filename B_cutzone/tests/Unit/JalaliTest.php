<?php

namespace Tests\Unit;

use App\Support\Jalali;
use PHPUnit\Framework\TestCase;

class JalaliTest extends TestCase
{
    public function test_known_dates_are_converted_correctly(): void
    {
        $this->assertSame([1405, 9, 9], Jalali::fromDate('2026-11-30'));
        $this->assertSame([1405, 1, 1], Jalali::fromDate('2026-03-21'));
        $this->assertSame([1404, 1, 1], Jalali::fromDate('2025-03-21'));
        $this->assertSame([1403, 1, 1], Jalali::fromDate('2024-03-20'));
        $this->assertSame([1404, 12, 29], Jalali::fromDate('2026-03-20'));
    }

    public function test_formatting_uses_persian_digits_and_month_names(): void
    {
        $this->assertSame('۱۹ آذر', Jalali::dayMonth('2026-12-10'));
        $this->assertSame('۱۴۰۵/۱/۱', Jalali::full('2026-03-21'));
        $this->assertSame('پنجشنبه', Jalali::weekday('2026-12-10'));
        $this->assertSame('شنبه', Jalali::weekday('2026-12-12'));
    }
}
