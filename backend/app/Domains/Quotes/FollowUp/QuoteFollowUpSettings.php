<?php

namespace App\Domains\Quotes\FollowUp;

use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;

/**
 * The settings of the quote follow-up (setting `quoteFollowUp`, Beheer > Instellingen > Offerte-opvolging; ADR 0133):
 * after how many days without an answer a friendly reminder goes and how many reminders a quote gets at most. On and
 * off is the module "Automatische opvolging". Until saved here, the values of the old app (parked at the take-over) count.
 *
 * @phpstan-type FollowUp array{after_days: int, max_reminders: int}
 */
final class QuoteFollowUpSettings
{
    public const string SETTING = 'quoteFollowUp';

    public const string MODULE = 'offerte-opvolging';

    public const int MIN_DAYS = 2;

    public const int MAX_DAYS = 60;

    public const int MAX_REMINDERS = 2;

    private const int DEFAULT_DAYS = 7;

    public function __construct(private readonly Settings $settings, private readonly ParkedSettings $parked) {}

    /**
     * @return FollowUp
     */
    public function get(): array
    {
        $own = $this->settings->array(self::SETTING);
        if ($own === []) {
            $old = $this->parked->value('quoteFollowUp');
            $own = is_array($old) ? self::fromOld($old) : [];
        }

        return self::clean($own);
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return FollowUp
     */
    public function save(array $input): array
    {
        $clean = self::clean($input);
        $this->settings->set(self::SETTING, $clean);

        return $clean;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return FollowUp
     */
    public static function clean(array $raw): array
    {
        $days = is_int($raw['after_days'] ?? null) ? $raw['after_days'] : self::DEFAULT_DAYS;
        $reminders = is_int($raw['max_reminders'] ?? null) ? $raw['max_reminders'] : 1;

        return [
            'after_days' => min(self::MAX_DAYS, max(self::MIN_DAYS, $days)),
            'max_reminders' => min(self::MAX_REMINDERS, max(1, $reminders)),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $old
     * @return array{after_days: mixed, max_reminders: mixed}
     */
    private static function fromOld(array $old): array
    {
        return ['after_days' => $old['afterDays'] ?? null, 'max_reminders' => $old['maxReminders'] ?? null];
    }
}
