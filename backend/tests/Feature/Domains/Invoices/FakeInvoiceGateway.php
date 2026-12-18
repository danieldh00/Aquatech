<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Payments\InvoicePaymentGateway;
use App\Domains\Invoices\Payments\ProviderInvoicePayment;
use App\Domains\Webshop\Orders\PaymentProviderError;
use Carbon\CarbonImmutable;

/**
 * Mollie for invoice payments in the tests: every create gives a new `tr_` id; `pay()` and `fail()` change the state
 * Mollie reports. The same idempotency key gives the same payment back, as Mollie does.
 */
final class FakeInvoiceGateway implements InvoicePaymentGateway
{
    /** @var array<string, ProviderInvoicePayment> */
    public array $payments = [];

    /** @var array<string, string> */
    private array $byKey = [];

    /** @var list<string> */
    public array $cancelled = [];

    public bool $down = false;

    public bool $configured = true;

    public function available(): bool
    {
        return $this->configured;
    }

    public function create(string $invoiceId, string $number, int $amountCents, string $redirectUrl, string $webhookUrl, string $idempotencyKey): ProviderInvoicePayment
    {
        if ($this->down) {
            throw new PaymentProviderError('down');
        }
        if (isset($this->byKey[$idempotencyKey])) {
            return $this->payments[$this->byKey[$idempotencyKey]];
        }
        $id = 'tr_test'.(count($this->payments) + 1);
        $this->byKey[$idempotencyKey] = $id;

        return $this->payments[$id] = new ProviderInvoicePayment($id, 'open', $amountCents, 'https://mollie.test/'.$id, $invoiceId, null, 'test');
    }

    public function fetch(string $providerId): ?ProviderInvoicePayment
    {
        if ($this->down) {
            throw new PaymentProviderError('down');
        }

        return $this->payments[$providerId] ?? null;
    }

    public function cancel(string $providerId): void
    {
        $this->cancelled[] = $providerId;
        $this->set($providerId, 'canceled');
    }

    /** Mollie lists every payment it knows; the fake has no creation time, so the moment is ignored. */
    public function since(CarbonImmutable $from): array
    {
        if ($this->down) {
            throw new PaymentProviderError('down');
        }

        return array_values(array_reverse($this->payments));
    }

    /** A payment that was started elsewhere (the old app), with the invoice in the metadata as the old app wrote it. */
    public function external(string $providerId, string $invoiceId, int $amountCents, string $status = 'open'): void
    {
        $this->payments[$providerId] = new ProviderInvoicePayment($providerId, 'open', $amountCents, 'https://mollie.test/'.$providerId, $invoiceId, null, 'live');
        if ($status !== 'open') {
            $this->set($providerId, $status);
        }
    }

    public function pay(string $providerId): void
    {
        $this->set($providerId, 'paid');
    }

    public function set(string $providerId, string $status): void
    {
        $old = $this->payments[$providerId];
        $this->payments[$providerId] = new ProviderInvoicePayment($old->id, $status, $old->amountCents, $old->checkoutUrl, $old->invoiceId, 'ideal', 'test', $status === 'paid' ? '2026-06-10T10:00:00+00:00' : null);
    }

    public function last(): string
    {
        return (string) array_key_last($this->payments);
    }
}
