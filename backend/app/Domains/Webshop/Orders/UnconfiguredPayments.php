<?php

namespace App\Domains\Webshop\Orders;

/**
 * No payment provider is configured: online payment is not offered.
 */
final class UnconfiguredPayments implements PaymentGateway
{
    public function available(): bool
    {
        return false;
    }

    public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
    {
        throw new PaymentProviderError('No payment provider configured.');
    }

    public function fetch(string $providerId): ?ProviderPayment
    {
        return null;
    }
}
