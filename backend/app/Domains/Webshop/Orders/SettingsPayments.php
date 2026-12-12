<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Settings\Settings;

/**
 * Online payment with the Mollie key from the settings of the organisation (Beheer > Instellingen > Webshop betalen,
 * stored encrypted). Without a key online payment is not offered. The key is read per call, so a changed key counts
 * at once.
 */
final class SettingsPayments implements PaymentGateway
{
    public const string KEY_SETTING = 'mollieApiKey';

    public function __construct(private readonly Settings $settings) {}

    public function available(): bool
    {
        return $this->mollie() !== null;
    }

    public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
    {
        return ($this->mollie() ?? throw new PaymentProviderError('No Mollie key configured.'))->create($order, $redirectUrl, $webhookUrl);
    }

    public function fetch(string $providerId): ?ProviderPayment
    {
        return $this->mollie()?->fetch($providerId);
    }

    private function mollie(): ?MollieGateway
    {
        $key = $this->settings->string(self::KEY_SETTING);

        return $key === '' ? null : new MollieGateway($key);
    }
}
