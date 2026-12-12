<?php

namespace App\Domains\Webshop\Refunds;

use Illuminate\Container\Attributes\Bind;

/**
 * Refunds at the payment provider (ADR 0058): Mollie with the key from the settings (MollieRefunds). Tests bind their
 * own gateway. Every refund carries the id of its row as reference, so an earlier attempt can always be found again.
 */
#[Bind(MollieRefunds::class)]
interface RefundGateway
{
    public function available(): bool;

    /**
     * @throws RefundError
     */
    public function create(string $paymentId, int $amountCents, string $description, string $reference): ProviderRefund;

    /**
     * The refund of a payment that carries this reference; null when there is none.
     *
     * @throws RefundError
     */
    public function find(string $paymentId, string $reference): ?ProviderRefund;
}
