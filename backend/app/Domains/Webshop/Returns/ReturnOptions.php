<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Settings\Settings;

/**
 * The cooling-off period of a private customer (setting `shopReturnOptions`, Beheer > Webshop > Retouren, Melding:
 * TAK-0370): the days after receipt (never fewer than the law gives) and the days added to the shipping date when the
 * day of receipt is not known.
 *
 * @phpstan-type Options array{cooling_off_days: int, receipt_days: int}
 */
final class ReturnOptions
{
    public const string KEY = 'shopReturnOptions';

    /** The legal minimum for a consumer (art. 6:230o BW). */
    public const int MIN_COOLING_OFF_DAYS = 14;

    public const int MAX_COOLING_OFF_DAYS = 365;

    public const int DEFAULT_RECEIPT_DAYS = 5;

    public const int MAX_RECEIPT_DAYS = 60;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return Options
     */
    public function all(): array
    {
        $stored = $this->settings->array(self::KEY);
        $days = $stored['cooling_off_days'] ?? null;
        $receipt = $stored['receipt_days'] ?? null;

        return [
            'cooling_off_days' => is_int($days) && $days >= self::MIN_COOLING_OFF_DAYS && $days <= self::MAX_COOLING_OFF_DAYS ? $days : self::MIN_COOLING_OFF_DAYS,
            'receipt_days' => is_int($receipt) && $receipt >= 0 && $receipt <= self::MAX_RECEIPT_DAYS ? $receipt : self::DEFAULT_RECEIPT_DAYS,
        ];
    }

    public function coolingOffDays(): int
    {
        return $this->all()['cooling_off_days'];
    }

    /**
     * @param  Options  $options
     */
    public function save(array $options): void
    {
        $this->settings->set(self::KEY, $options);
    }
}
