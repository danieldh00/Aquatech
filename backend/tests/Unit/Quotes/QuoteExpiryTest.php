<?php

namespace Tests\Unit\Quotes;

use App\Domains\Quotes\Quote;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * A quote is valid through its last day until midnight in the Netherlands, not in UTC (Melding: TAK-0192).
 */
final class QuoteExpiryTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function quoteValidUntil(string $day): Quote
    {
        $quote = new Quote;
        $quote->valid_until = CarbonImmutable::parse($day);

        return $quote;
    }

    public function test_the_last_day_is_over_at_midnight_in_the_netherlands(): void
    {
        // 22:30 UTC on 1 July is 00:30 on 2 July in the Netherlands (summer time).
        CarbonImmutable::setTestNow('2026-07-01 22:30:00');
        $this->assertTrue($this->quoteValidUntil('2026-07-01')->isExpired());
        $this->assertFalse($this->quoteValidUntil('2026-07-02')->isExpired());
    }

    public function test_the_last_day_is_still_open_in_the_evening(): void
    {
        CarbonImmutable::setTestNow('2026-07-01 18:00:00');
        $this->assertFalse($this->quoteValidUntil('2026-07-01')->isExpired());
    }
}
