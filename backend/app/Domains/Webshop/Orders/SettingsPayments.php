<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Settings\Settings;

/**
 * Online payment with the Mollie key from the settings of the organisation (Beheer > Instellingen > Webshop betalen,
 * stored encrypted). Online payment is offered only with a key and the web address of the shop (return page and
 * webhook come from it, ShopAddress). Read per call, so a changed setting counts at once.
 */
final class SettingsPayments implements PaymentGateway
{
    public const string KEY_SETTING = 'mollieApiKey';

    public function __construct(private readonly Settings $settings, private readonly ShopAddress $address) {}

    public function available(): bool
    {
        return $this->mollie() !== null && $this->address->base() !== null;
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
