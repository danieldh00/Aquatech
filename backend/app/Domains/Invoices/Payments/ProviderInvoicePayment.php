<?php

namespace App\Domains\Invoices\Payments;

/**
 * A payment as Mollie reports it, in the words of Mollie (open, pending, authorized, paid, canceled, expired, failed).
 * `invoiceId` comes from the metadata; an amount that is not a well-formed euro amount is -1.
 */
final readonly class ProviderInvoicePayment
{
    public function __construct(
        public string $id,
        public string $status,
        public int $amountCents,
        public ?string $checkoutUrl,
        public ?string $invoiceId,
        public ?string $method = null,
        public ?string $mode = null,
        public ?string $paidAt = null,
    ) {}

    /** Our word for the state: betaald, open or mislukt. */
    public function state(): string
    {
        return match ($this->status) {
            'paid' => InvoicePayment::PAID,
            'canceled', 'expired', 'failed' => InvoicePayment::FAILED,
            default => InvoicePayment::OPEN,
        };
    }
}
