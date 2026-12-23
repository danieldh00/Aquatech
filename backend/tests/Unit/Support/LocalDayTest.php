<?php

namespace Tests\Unit\Support;

use App\Support\LocalDay;
use PHPUnit\Framework\TestCase;

final class LocalDayTest extends TestCase
{
    public function test_a_moment_gets_the_day_in_amsterdam(): void
    {
        $this->assertSame('2026-12-23', LocalDay::of('2026-12-22T23:30:00.000000Z'));
        $this->assertSame('2026-07-02', LocalDay::of('2026-07-01 22:15:00+00'));
        $this->assertSame('2026-07-01', LocalDay::of('2026-07-01T21:59:00Z'));
        $this->assertSame('', LocalDay::of(null));
        $this->assertSame('', LocalDay::of(''));
    }

    public function test_the_label_reads_like_the_dates_on_the_screens(): void
    {
        $this->assertSame('23 dec 2026', LocalDay::label('2026-12-22T23:30:00.000000Z'));
        $this->assertSame('2 mrt 2026', LocalDay::label('2026-03-02 09:00:00+00'));
        $this->assertSame('', LocalDay::label(null));
    }
}
