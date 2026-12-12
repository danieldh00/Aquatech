<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Container\Attributes\Bind;

/**
 * Online payment of webshop orders (ADR 0046). The default has no provider: online payment is off until the Mollie
 * key is set in the settings of the organisation; that binding comes with the Settings domain (ADR 0046).
 */
#[Bind(UnconfiguredPayments::class)]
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
