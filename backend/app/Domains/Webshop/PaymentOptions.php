<?php

namespace App\Domains\Webshop;

use App\Domains\Settings\Settings;

/**
 * How customers may pay in the shop (setting `shopPaymentOptions`, Beheer > Webshop > Betalen), as the old shop did:
 * whether online payment is offered, who may order on account, how long an unpaid online order holds its stock and whether
 * the customer gets one reminder mail after an hour.
 * Online payment still needs a Mollie key and the web address of the shop (SettingsPayments); this only switches it off.
 *
 * @phpstan-type Options array{online: bool, on_account: string, hold_hours: int, payment_reminder: bool}
 */
final class PaymentOptions
{
    public const string KEY = 'shopPaymentOptions';

    /** Everybody, business customers only or nobody may order on account. */
    public const array ON_ACCOUNT = ['iedereen', 'zakelijk', 'nooit'];

    public const int DEFAULT_HOLD_HOURS = 24;

    public const int MAX_HOLD_HOURS = 168;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return Options
     */
    public function all(): array
    {
        $stored = $this->settings->array(self::KEY);
        $onAccount = $stored['on_account'] ?? null;
        $hours = $stored['hold_hours'] ?? null;

        return [
            'online' => ($stored['online'] ?? true) !== false,
            'on_account' => is_string($onAccount) && in_array($onAccount, self::ON_ACCOUNT, true) ? $onAccount : 'iedereen',
            'hold_hours' => is_int($hours) && $hours >= 1 && $hours <= self::MAX_HOLD_HOURS ? $hours : self::DEFAULT_HOLD_HOURS,
            'payment_reminder' => ($stored['payment_reminder'] ?? true) !== false,
        ];
    }

    /** Whether online payment is switched on (it also needs a key and a web address). */
    public function onlineOn(): bool
    {
        return $this->all()['online'];
    }

    /** Whether this kind of customer may order on account. */
    public function onAccountFor(bool $business): bool
    {
        $mode = $this->all()['on_account'];

        return $mode === 'iedereen' || ($mode === 'zakelijk' && $business);
    }

    /** Whether an unpaid online order gets one reminder mail. */
    public function reminderOn(): bool
    {
        return $this->all()['payment_reminder'];
    }

    public function holdHours(): int
    {
        return $this->all()['hold_hours'];
    }

    /**
     * @param  Options  $options
     */
    public function save(array $options): void
    {
        $this->settings->set(self::KEY, $options);
    }
}
