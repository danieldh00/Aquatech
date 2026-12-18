<?php

namespace App\Domains\Invoices\Payments;

use App\Domains\Webshop\Orders\PaymentProviderError;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Bind;

/**
 * Online payment of invoices (ADR 0053): Mollie with the key of the webshop (`mollieApiKey`), as in the old app.
 * Tests bind their own gateway.
 */
#[Bind(MollieInvoiceGateway::class)]
interface InvoicePaymentGateway
{
    public function available(): bool;

    /**
     * @throws PaymentProviderError
     */
    public function create(string $invoiceId, string $number, int $amountCents, string $redirectUrl, string $webhookUrl, string $idempotencyKey): ProviderInvoicePayment;

    /**
     * The payment as Mollie knows it now; null when Mollie does not know it.
     *
     * @throws PaymentProviderError
     */
    public function fetch(string $providerId): ?ProviderInvoicePayment;

    /**
     * Cancels an open payment (the amount to pay changed after a credit note).
     *
     * @throws PaymentProviderError
     */
    public function cancel(string $providerId): void;

    /**
     * All payments Mollie made at or after a moment, newest first (also shop payments: the caller filters on the
     * invoice in the metadata). Used to find payments the webhook never reported (TAK-0124).
     *
     * @return list<ProviderInvoicePayment>
     *
     * @throws PaymentProviderError
     */
    public function since(CarbonImmutable $from): array;
}
