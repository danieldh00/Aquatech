<?php

namespace App\Domains\WorkOrders;

use Carbon\CarbonImmutable;

/**
 * One article of one work order over time: what was taken for the job and what of it was booked off (Melding: TAK-0520).
 * Quantities in ten-thousandths.
 */
final readonly class JobGoods
{
    /**
     * @param  list<array{quantity: int, at: CarbonImmutable, used_on: string}>  $registered  material lines (negative = returned), with the day of use
     * @param  list<array{quantity: int, at: CarbonImmutable}>  $extras  Meerwerk
     * @param  list<array{quantity: int, at: CarbonImmutable}>  $booked  what the work order took from stock (positive)
     * @param  int  $planned  what the final nacalculatie books when nothing was registered
     * @param  int  $delivered  registered material that a sales order next to the work order delivers and books off itself
     */
    public function __construct(
        public string $workOrderId,
        public string $number,
        public string $articleId,
        private array $registered,
        private array $extras,
        private array $booked,
        private int $planned,
        private int $delivered,
        private ?CarbonImmutable $completedAt,
        private ?CarbonImmutable $settledAt,
    ) {}

    /**
     * What was off the shelf at a moment and not booked off yet. A line counts when it was registered by then, or later with
     * an earlier day of use.
     *
     * A job that was Gereed at that moment with only a plan had taken its material already: what is registered afterwards, on
     * any day, tells how much that was; until then the plan does. Only the time of registration decides that, not a day of use
     * filled in afterwards.
     */
    public function takenAt(CarbonImmutable $moment): int
    {
        if ($this->settledAt !== null && $this->settledAt->lessThanOrEqualTo($moment)) {
            return 0;
        }
        $day = $moment->setTimezone('Europe/Amsterdam')->toDateString();
        $known = array_filter($this->registered, static fn (array $line): bool => $line['at']->lessThanOrEqualTo($moment));
        $completed = $this->completedAt?->lessThanOrEqualTo($moment) === true;
        $lines = $completed && $known === []
            ? array_filter($this->registered, static fn (array $line): bool => $line['quantity'] > 0)
            : array_filter($this->registered, static fn (array $line): bool => $line['used_on'] < $day || $line['at']->lessThanOrEqualTo($moment));
        $taken = $lines !== []
            ? max(0, array_sum(array_column($lines, 'quantity')) - $this->delivered)
            : ($completed ? $this->planned : 0);

        return max(0, $taken + self::until($this->extras, $moment) - self::until($this->booked, $moment));
    }

    /**
     * @param  list<array{quantity: int, at: CarbonImmutable}>  $rows
     */
    private static function until(array $rows, CarbonImmutable $moment): int
    {
        return array_sum(array_column(array_filter($rows, static fn (array $row): bool => $row['at']->lessThanOrEqualTo($moment)), 'quantity'));
    }
}
