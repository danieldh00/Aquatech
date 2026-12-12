<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Container\Attributes\Bind;

/**
 * Online payment of webshop orders (ADR 0046). Mollie with the key from the settings of the organisation; without a
 * key online payment is off (SettingsPayments). Tests bind their own gateway.
 */
#[Bind(SettingsPayments::class)]
interface PaymentGateway
{
    public function available(): bool;

    /**
     * @throws PaymentProviderError
     */
    public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment;

    /**
     * The payment as the provider knows it now; null when the provider does not know it.
     *
     * @throws PaymentProviderError
     */
    public function fetch(string $providerId): ?ProviderPayment;
}
