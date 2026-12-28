<?php

namespace App\Domains\Invoices\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Domains\Webshop\PaymentOptions;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Online payment of an invoice by the customer (ADR 0053), from the customer portal or the pay link in the invoice
 * mail. A payment is a row in invoice_payments; the outcome always comes from Mollie itself (webhook or return of the
 * customer), never from the browser. Turning paid happens once (conditional update) and then marks the invoice paid
 * with `paid_via = online`. Same behaviour as the old app (hub/backend/src/verkoop/invoice-payments.js).
 *
 * @phpstan-type StartResult array{checkout_url?: string, paid?: bool, error?: string, status?: int}
 */
final class InvoicePayments
{
    public const string MODULE = 'factuur-online-betalen';

    /** A link works 180 days after the invoice was final, and at least 90 days after the due date (as the old app). */
    private const int DAYS_AFTER_SHARING = 180;

    private const int DAYS_AFTER_DUE = 90;

    public function __construct(
        private readonly InvoicePaymentGateway $gateway,
        private readonly Modules $modules,
        private readonly Settings $settings,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceBook $book,
        private readonly AuditLog $audit,
        private readonly Tenancy $tenancy,
        private readonly PaymentOptions $paymentOptions,
    ) {}

    /**
     * Online paying works: the part is on, "Online betalen" is on (Koppelingen > Betalen, as the old app asked), Mollie has a
     * key and the app has a public address for the webhook.
     */
    public function enabled(): bool
    {
        return $this->modules->isOn(self::MODULE) && $this->paymentOptions->onlineOn() && $this->gateway->available() && $this->origin() !== null;
    }

    /** A final, open invoice (no credit note, an amount above zero, not credited in full). */
    public static function payable(Invoice $invoice): bool
    {
        return $invoice->kind === Invoice::INVOICE && $invoice->status === Invoice::FINAL && $invoice->total_cents > 0 && $invoice->credited_at === null;
    }

    /** Whether a button "Nu betalen" may show for this invoice. */
    public function canPay(Invoice $invoice): bool
    {
        return self::payable($invoice) && $this->enabled();
    }

    /** What is still to pay: the total minus the final credit notes. */
    public function outstanding(Invoice $invoice): int
    {
        return max(0, $invoice->total_cents - $this->lifecycle->creditedSoFar($invoice->id));
    }

    /**
     * The payment attempts of an invoice, oldest first.
     *
     * @return list<array{id: string, status: string, amount_cents: int, method: string|null, created_at: string|null, paid_at: string|null}>
     */
    public static function attempts(string $invoiceId): array
    {
        return array_values(InvoicePayment::query()->select(InvoicePayment::COLUMNS)->where('invoice_id', $invoiceId)->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (InvoicePayment $payment): array => [
                'id' => $payment->id, 'status' => $payment->status, 'amount_cents' => $payment->amount_cents, 'method' => $payment->method,
                'created_at' => $payment->created_at?->toIso8601ZuluString(), 'paid_at' => $payment->paid_at?->toIso8601ZuluString(),
            ])->all());
    }

    /**
     * Makes sure the customer has a payment page: the running payment when it is still open with the right amount,
     * otherwise a new one. Never two payments with a different amount open at the same time.
     *
     * @return StartResult
     */
    public function start(Invoice $invoice, ?string $returnUrl = null): array
    {
        if (! $this->enabled()) {
            return ['error' => 'Online betalen staat niet aan.', 'status' => 409];
        }
        if ($invoice->status === Invoice::PAID) {
            return ['paid' => true];
        }
        if ($invoice->credited_at !== null) {
            return ['error' => 'Deze factuur is gecrediteerd en hoeft niet meer betaald te worden.', 'status' => 409];
        }
        if (! self::payable($invoice)) {
            return ['error' => 'Deze factuur kan niet online betaald worden.', 'status' => 409];
        }
        $amount = $this->outstanding($invoice);
        if ($amount <= 0) {
            return ['error' => 'Deze factuur is gecrediteerd en hoeft niet meer betaald te worden.', 'status' => 409];
        }
        $origin = (string) $this->origin();

        try {
            $last = $this->latest($invoice);
            if ($last !== null && in_array($last->status, [InvoicePayment::OPEN, InvoicePayment::PAID], true) && $last->checkout_url !== null) {
                $current = $this->gateway->fetch($last->provider_id);
                if ($current !== null && $current->state() === InvoicePayment::PAID) {
                    if (! $this->belongs($current, $invoice, $last)) {
                        return ['error' => 'De betaling hoort niet bij deze factuur.', 'status' => 409];
                    }
                    $applied = $this->apply($invoice, $last, $current);

                    return $applied === 'after_credit'
                        ? ['error' => 'Uw betaling is ontvangen, maar de factuur is intussen deels gecrediteerd. Neem contact op als het bedrag niet klopt.', 'status' => 409]
                        : ['paid' => true];
                }
                if ($current !== null && $current->state() === InvoicePayment::OPEN) {
                    if ($last->amount_cents === $amount) {
                        return ['checkout_url' => $last->checkout_url];
                    }
                    // The amount changed (partial credit): cancel the old payment, so the customer never pays too much.
                    try {
                        $this->gateway->cancel($last->provider_id);
                    } catch (PaymentProviderError) {
                        return ['error' => 'Er loopt nog een betaling voor een eerder bedrag; probeer het later opnieuw of neem contact op.', 'status' => 409];
                    }
                    $current = $this->gateway->fetch($last->provider_id);
                }
                if ($current !== null && $this->belongs($current, $invoice, $last)) {
                    $this->apply($invoice, $last, $current);
                }
            }

            $count = InvoicePayment::query()->where('invoice_id', $invoice->id)->count();
            $created = $this->gateway->create(
                $invoice->id,
                (string) $invoice->number,
                $amount,
                $returnUrl ?? $origin.'/app/portaal?betaald='.$invoice->id,
                $origin.'/api/public/invoices/'.$invoice->id.'/payments',
                'factuur:'.$invoice->id.':'.($count + 1).':'.$amount,
            );
            if ($created->checkoutUrl === null) {
                throw new PaymentProviderError('Mollie gave no checkout page.');
            }
            // A second click at the same moment: the same idempotency key gave the same payment; ON CONFLICT keeps the first row.
            InvoicePayment::query()->insertOrIgnore([
                'id' => (string) Str::uuid(), 'tenant_id' => $this->tenancy->id(), 'invoice_id' => $invoice->id, 'provider_id' => $created->id,
                'status' => InvoicePayment::OPEN, 'amount_cents' => $amount, 'checkout_url' => $created->checkoutUrl, 'mode' => $created->mode,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['checkout_url' => $created->checkoutUrl];
        } catch (PaymentProviderError $error) {
            Log::warning('Invoice payment could not start', ['invoice' => $invoice->number, 'error' => $error->getMessage()]);

            return ['error' => 'De betaalpagina is nu niet bereikbaar. Probeer het zo opnieuw.', 'status' => 502];
        }
    }

    /**
     * Asks Mollie for a payment of this invoice and processes it. Only a payment that is ours (row in our table,
     * metadata and amount match) counts. Without an id the latest attempt is checked.
     *
     * @throws PaymentProviderError
     */
    public function sync(Invoice $invoice, ?string $providerId = null): void
    {
        $row = $providerId === null
            ? $this->latest($invoice)
            : InvoicePayment::query()->select(InvoicePayment::COLUMNS)->where('invoice_id', $invoice->id)->where('provider_id', $providerId)->first();
        if (! $this->gateway->available()) {
            return;
        }
        if ($row === null) {
            // A payment we have no row for: started in the old app after its data was taken over (TAK-0124).
            if ($providerId !== null && ($payment = $this->gateway->fetch($providerId)) !== null) {
                $this->adopt($invoice, $payment);
            }

            return;
        }
        $payment = $this->gateway->fetch($row->provider_id);
        if ($payment === null) {
            return;
        }
        if (! $this->belongs($payment, $invoice, $row)) {
            Log::warning('Invoice payment does not match its invoice', ['invoice' => $invoice->number, 'payment' => $row->provider_id]);

            return;
        }
        $this->apply($invoice, $row, $payment);
    }

    /**
     * A staff member put an invoice that was paid online back to open: its paid attempts become `teruggezet`, so a
     * repeated webhook or check never makes it paid again (FU-26 of the old app).
     */
    public function revertedByHand(Invoice $invoice): void
    {
        InvoicePayment::query()->where('invoice_id', $invoice->id)->where('status', InvoicePayment::PAID)->update(['status' => InvoicePayment::REVERTED, 'updated_at' => now()]);
    }

    /** The personal pay link for the invoice mail; null when the invoice cannot be paid online now. */
    public function linkFor(Invoice $invoice): ?string
    {
        if (! $this->canPay($invoice)) {
            return null;
        }

        return $this->origin().self::linkPath($invoice->id, $this->signature($invoice->id));
    }

    /** Path of the pay link (after the origin). */
    public static function linkPath(string $invoiceId, string $signature): string
    {
        return '/api/public/invoices/'.$invoiceId.'/pay/'.$signature;
    }

    /**
     * The invoice behind a pay link from a mail: `invalid` for a wrong signature or an invoice that is not final,
     * `expired` after the link time. The tenant scope stays on: a public request runs in the one organisation (ADR 0011).
     */
    public function fromLink(string $invoiceId, string $signature): Invoice|string
    {
        if (! hash_equals($this->signature($invoiceId), $signature)) {
            return 'invalid';
        }
        $invoice = Invoice::query()->select(Invoice::COLUMNS)->whereKey($invoiceId)->first();
        if ($invoice === null || $invoice->kind !== Invoice::INVOICE || $invoice->isDraft()) {
            return 'invalid';
        }
        $limits = [$invoice->due_date->addDays(self::DAYS_AFTER_DUE)->endOfDay()];
        if ($invoice->finalized_at !== null) {
            $limits[] = $invoice->finalized_at->addDays(self::DAYS_AFTER_SHARING);
        }

        return CarbonImmutable::now()->greaterThan(max($limits)) ? 'expired' : $invoice;
    }

    /** Scheme and host of the public address of the app (else of the shop, as the old app did); null without one. */
    public function origin(): ?string
    {
        foreach (['appPublicUrl', 'shopPublicUrl'] as $key) {
            $parts = parse_url($this->settings->string($key));
            if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            }
        }

        return null;
    }

    /** HMAC over tenant and invoice with a key of its own derived from the app key: nothing to store, not to guess. */
    private function signature(string $invoiceId): string
    {
        $key = hash_hmac('sha256', 'factuur-betaallink', config()->string('app.key'), true);

        return substr(rtrim(strtr(base64_encode(hash_hmac('sha256', $this->tenancy->id().':'.$invoiceId, $key, true)), '+/', '-_'), '='), 0, 32);
    }

    /**
     * Catches up on payments the webhook never reported (TAK-0124): Mollie is asked for every open attempt made at or
     * after the moment, and for every payment Mollie made since then that carries an invoice of ours but has no row
     * here (started in the old app after the cutover). Safe to run again: paid counts once.
     *
     * @return array{checked: int, adopted: int, paid: int}
     *
     * @throws PaymentProviderError
     */
    public function reconcile(CarbonImmutable $from): array
    {
        $counts = ['checked' => 0, 'adopted' => 0, 'paid' => 0];
        if (! $this->gateway->available()) {
            return $counts;
        }
        $open = InvoicePayment::query()->select(InvoicePayment::COLUMNS)->where('status', InvoicePayment::OPEN)->where('created_at', '>=', $from)->orderBy('created_at')->get();
        $invoices = [];
        foreach ($open as $row) {
            $invoices[$row->invoice_id] = true;
        }
        $listed = $this->gateway->since($from);
        foreach ($listed as $payment) {
            if ($payment->invoiceId !== null && Str::isUuid($payment->invoiceId)) {
                $invoices[$payment->invoiceId] = true;
            }
        }
        $found = Invoice::query()->select(Invoice::COLUMNS)->whereIn('id', array_keys($invoices))->get()->keyBy('id');
        $wasPaid = static fn (string $id): bool => Invoice::query()->whereKey($id)->value('status') === Invoice::PAID;

        foreach ($open as $row) {
            $invoice = $found->get($row->invoice_id);
            $payment = $invoice instanceof Invoice ? $this->gateway->fetch($row->provider_id) : null;
            if (! $invoice instanceof Invoice || $payment === null) {
                continue;
            }
            $counts['checked']++;
            $before = $wasPaid($invoice->id);
            if ($this->belongs($payment, $invoice, $row)) {
                $this->apply($invoice, $row, $payment);
            }
            $counts['paid'] += ! $before && $wasPaid($invoice->id) ? 1 : 0;
        }
        foreach ($listed as $payment) {
            $invoice = $payment->invoiceId !== null ? $found->get($payment->invoiceId) : null;
            if (! $invoice instanceof Invoice || InvoicePayment::query()->where('provider_id', $payment->id)->exists()) {
                continue;
            }
            $counts['checked']++;
            $before = $wasPaid($invoice->id);
            if ($this->adopt($invoice, $payment)) {
                $counts['adopted']++;
            }
            $counts['paid'] += ! $before && $wasPaid($invoice->id) ? 1 : 0;
        }
        if ($counts['adopted'] > 0 || $counts['paid'] > 0) {
            $this->audit->record('factuurbetalingen_afgestemd', null, ['from' => $from->toIso8601ZuluString(), ...$counts]);
        }

        return $counts;
    }

    /**
     * Takes a Mollie payment we have no row for into invoice_payments and processes it, but only when Mollie itself
     * says it is for this invoice (metadata, a positive euro amount) and the invoice is a final invoice. The id comes
     * from a public webhook, so nothing is trusted without asking Mollie first.
     */
    private function adopt(Invoice $invoice, ProviderInvoicePayment $payment): bool
    {
        if ($payment->invoiceId !== $invoice->id || $payment->amountCents <= 0 || $invoice->kind !== Invoice::INVOICE || $invoice->isDraft()) {
            return false;
        }
        $inserted = InvoicePayment::query()->insertOrIgnore([
            'id' => (string) Str::uuid(), 'tenant_id' => $this->tenancy->id(), 'invoice_id' => $invoice->id, 'provider_id' => mb_substr($payment->id, 0, 40),
            'status' => InvoicePayment::OPEN, 'amount_cents' => $payment->amountCents, 'checkout_url' => $payment->checkoutUrl, 'mode' => $payment->mode,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = InvoicePayment::query()->select(InvoicePayment::COLUMNS)->where('invoice_id', $invoice->id)->where('provider_id', $payment->id)->first();
        if ($row === null) {
            return false;
        }
        if ($inserted > 0) {
            Log::info('Invoice payment from the old app taken over', ['invoice' => $invoice->number, 'payment' => $payment->id]);
        }
        $this->apply($invoice, $row, $payment);

        return $inserted > 0;
    }

    private function latest(Invoice $invoice): ?InvoicePayment
    {
        return InvoicePayment::query()->select(InvoicePayment::COLUMNS)->where('invoice_id', $invoice->id)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    private function belongs(ProviderInvoicePayment $payment, Invoice $invoice, InvoicePayment $row): bool
    {
        return $payment->id === $row->provider_id && $payment->invoiceId === $invoice->id && $payment->amountCents === $row->amount_cents;
    }

    /**
     * Processes the state of a payment. Paid counts once: the row turns paid and the invoice is marked paid. A payment
     * that comes in on an invoice that was credited meanwhile stays visible as paid, but the invoice stays open: the
     * money has to go back by hand (audit `factuur_betaald_na_creditering`). The same goes for a payment on an invoice that
     * was already paid (audit `factuur_dubbel_betaald`).
     *
     * @return 'paid'|'after_credit'|'reverted'|'open'|'failed'
     */
    private function apply(Invoice $invoice, InvoicePayment $row, ProviderInvoicePayment $payment): string
    {
        $state = $payment->state();
        if ($state === InvoicePayment::FAILED) {
            InvoicePayment::query()->whereKey($row->id)->where('status', InvoicePayment::OPEN)->update(['status' => InvoicePayment::FAILED, 'updated_at' => now()]);

            return 'failed';
        }
        if ($state !== InvoicePayment::PAID) {
            return 'open';
        }

        return DB::transaction(function () use ($invoice, $row, $payment): string {
            $fresh = InvoicePayment::query()->select(['id', 'status'])->whereKey($row->id)->lockForUpdate()->first();
            if ($fresh === null || $fresh->status === InvoicePayment::REVERTED) {
                return 'reverted';
            }
            $turnedPaid = $fresh->status !== InvoicePayment::PAID;
            $paidAt = $payment->paidAt !== null ? CarbonImmutable::parse($payment->paidAt) : CarbonImmutable::now();
            if ($turnedPaid) {
                InvoicePayment::query()->whereKey($row->id)->update(['status' => InvoicePayment::PAID, 'paid_at' => $paidAt, 'method' => $payment->method, 'updated_at' => now()]);
            }
            // Lock the invoice: two webhooks at once make it paid only once.
            $current = Invoice::query()->select(Invoice::COLUMNS)->whereKey($invoice->id)->lockForUpdate()->first();
            if ($current === null || $current->status !== Invoice::FINAL) {
                if ($turnedPaid && $current !== null) {
                    // Paid before, by bank or by another payment: the customer paid twice.
                    $this->audit->record('factuur_dubbel_betaald', null, ['invoice' => $current->id, 'number' => (string) $current->number, 'payment' => $payment->id]);
                    Log::error('Invoice paid online while it was already paid, refund by hand', ['invoice' => $current->number, 'payment' => $payment->id]);
                }

                return 'paid';
            }
            if ($current->credited_at !== null || $payment->amountCents > $this->outstanding($current)) {
                if ($turnedPaid) {
                    $this->audit->record('factuur_betaald_na_creditering', null, ['invoice' => $current->id, 'number' => (string) $current->number, 'payment' => $payment->id]);
                    Log::error('Invoice paid online after a credit note, refund by hand', ['invoice' => $current->number, 'payment' => $payment->id]);
                }

                return 'after_credit';
            }
            $this->lifecycle->setPaid($this->book->fresh($current->id), true, $paidAt, null, via: 'online');
            $this->audit->record('factuur_betaald_online', null, ['invoice' => $current->id, 'number' => (string) $current->number, 'payment' => $payment->id]);

            return 'paid';
        });
    }
}
