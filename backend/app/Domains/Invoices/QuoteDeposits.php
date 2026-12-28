<?php

namespace App\Domains\Invoices;

use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The deposit of a quote that is not yet deducted (TAK-0144). A deposit invoice of a quote is deducted once: on the
 * first invoice of a sales order made from the quote, or on the final invoice of the quote or its work order, whichever
 * comes first. What is still open is the final, not credited deposit invoices of the quote minus what was credited of them
 * and minus every deposit line (`is_deposit`) on a not credited invoice of the quote or of one of its orders, as far as a
 * credit note of that invoice did not give it back. Per VAT rate, incl. VAT, so an
 * invoice in prices incl. or excl. VAT deducts the same amount and nothing is ever invoiced twice.
 *
 * @phpstan-type OpenDeposit array{rate: int, gross_cents: int, net_cents: int, quote_number: string}
 */
final class QuoteDeposits
{
    /**
     * The deposit still to deduct per VAT rate, highest rate first. Inside a transaction the quote is locked for
     * deposits until the commit, so two invoices made at the same moment never deduct the same deposit. What a prepaid
     * order of the quote keeps for itself (`deposit_deduction`, OrderAmountDue) is not open for others until that order has
     * its invoice, or is cancelled (Melding: TAK-0371).
     *
     * @param  string|null  $forOrderId  the order that asks: what it keeps itself is open for it
     * @return list<OpenDeposit>
     */
    public function open(string $quoteId, ?string $forOrderId = null): array
    {
        if (DB::transactionLevel() > 0) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['quote-deposit:'.$quoteId]);
        }
        $gross = [];
        $depositInvoices = Invoice::query()->select(['id', 'deposit', 'prices_incl'])->where('quote_id', $quoteId)->whereNotNull('deposit')->where('kind', Invoice::INVOICE)
            ->whereNull('credited_at')->where('status', '!=', Invoice::DRAFT)->get();
        $deposits = $depositInvoices->pluck('id')->all();
        $depositById = $depositInvoices->keyBy('id');
        $quoteNumber = (string) ($depositInvoices->first()?->deposit['quote_number'] ?? '');
        foreach ($deposits === [] ? [] : InvoiceLine::query()->select(['invoice_id', 'amount_cents', 'vat_rate'])->whereIn('invoice_id', $deposits)->get() as $line) {
            // A deposit invoice is made in prices incl. VAT (the agreed amount exactly, TAK-0192); older ones are in prices excl. VAT.
            $depositIncl = (bool) $depositById->get($line->invoice_id)?->prices_incl;
            $gross[$line->vat_rate] = ($gross[$line->vat_rate] ?? 0) + ($depositIncl ? $line->amount_cents : Money::incl($line->amount_cents, $line->vat_rate));
        }
        if ($gross === []) {
            return [];
        }
        foreach (self::finalCredits($deposits)->get() as $credit) {
            foreach (InstalmentPlans::grossByRate($credit->vat_breakdown['vat'] ?? []) as $rate => $cents) {
                $gross[$rate] = ($gross[$rate] ?? 0) + $cents;
            }
        }
        $orders = WebOrder::query()->select('id')->where('quote_id', $quoteId);
        $deducting = Invoice::query()->select(['id', 'prices_incl', 'vat_reverse_charge'])->where('kind', Invoice::INVOICE)->whereNull('credited_at')->whereNull('deposit')
            ->where(static fn ($query) => $query->where('quote_id', $quoteId)->orWhereIn('web_order_id', $orders))->get()->keyBy('id');
        if ($deducting->isNotEmpty()) {
            // A deposit line of an invoice is negative, one of its credit notes positive.
            foreach (self::finalCredits($deducting->keys()->all())->get() as $credit) {
                $deducting->put($credit->id, $credit);
            }
            foreach (InvoiceLine::query()->select(['invoice_id', 'amount_cents', 'vat_rate'])->whereIn('invoice_id', $deducting->keys()->all())->where('is_deposit', true)->get() as $line) {
                $pricesIncl = (bool) $deducting->get($line->invoice_id)?->prices_incl;
                $rate = $deducting->get($line->invoice_id)?->vatRateOf($line) ?? $line->vat_rate;
                $gross[$rate] = ($gross[$rate] ?? 0) + ($pricesIncl ? $line->amount_cents : Money::incl($line->amount_cents, $rate));
            }
        }
        $keeping = WebOrder::query()->select(['id', 'deposit_deduction'])->where('quote_id', $quoteId)->whereIn('status', [WebOrder::NEW, WebOrder::SHIPPED])->whereNotNull('deposit_deduction')
            ->when($forOrderId !== null, static fn ($query) => $query->whereKeyNot($forOrderId))
            ->whereNotIn('id', Invoice::query()->select('web_order_id')->whereNotNull('web_order_id')->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id'))->get();
        foreach ($keeping as $order) {
            foreach ($order->deposit_deduction ?? [] as $rate => $cents) {
                $gross[$rate] = ($gross[$rate] ?? 0) - $cents;
            }
        }
        krsort($gross);
        $open = [];
        foreach ($gross as $rate => $amount) {
            if ($amount > 0) {
                $open[] = ['rate' => $rate, 'gross_cents' => $amount, 'net_cents' => self::netOf($amount, $rate), 'quote_number' => $quoteNumber];
            }
        }

        return $open;
    }

    /**
     * The final credit notes of these invoices.
     *
     * @param  array<array-key, mixed>  $invoiceIds
     * @return Builder<Invoice>
     */
    private static function finalCredits(array $invoiceIds): Builder
    {
        return Invoice::query()->select(['id', 'prices_incl', 'vat_reverse_charge', 'vat_breakdown'])->where('kind', Invoice::CREDIT)->where('status', '!=', Invoice::DRAFT)->whereIn('credit_of_id', $invoiceIds);
    }

    /**
     * Deposit lines (negative, `is_deposit`) for an invoice, never more per VAT rate than the invoice itself has on that
     * rate, so an invoice never goes below zero; the rest stays open for the next invoice.
     *
     * @param  list<OpenDeposit>  $open
     * @param  array<int, int>  $baseByRate  the amount of the invoice per VAT rate, in the price mode of the invoice
     * @param  callable(int): string  $description  the text of the line for a VAT rate
     * @param  array<int, int>|null  $exactBase  the real net base per VAT rate of an invoice in prices excl. VAT without a discount: the deduction is then chosen so the total drops by exactly the deposit (TAK-0192)
     * @return list<array{description: string, quantity_hundredths: int, unit_price_cents: int, vat_rate: int, revenue_group: string, is_deposit: true}>
     */
    public static function lines(array $open, array $baseByRate, bool $pricesIncl, callable $description, ?array $exactBase = null): array
    {
        $lines = [];
        foreach ($open as $deposit) {
            $available = max(0, $baseByRate[$deposit['rate']] ?? 0);
            $net = isset($exactBase[$deposit['rate']]) ? self::exactNet($deposit, $exactBase[$deposit['rate']]) : $deposit['net_cents'];
            $amount = min($pricesIncl ? $deposit['gross_cents'] : $net, $available);
            if ($amount <= 0) {
                continue;
            }
            $lines[] = [
                'description' => $description($deposit['rate']),
                'quantity_hundredths' => 100, 'unit_price_cents' => -$amount, 'vat_rate' => $deposit['rate'],
                'revenue_group' => 'overig', 'is_deposit' => true,
            ];
        }

        return $lines;
    }

    /**
     * The net amount to deduct on an invoice in prices excl. VAT so the invoice total drops by exactly the deposit incl.
     * VAT: the VAT is figured over the whole base of the rate, so a net amount next to the plain one can fit where the
     * plain one is a cent off (TAK-0192). Without a fit the plain net amount stays.
     *
     * @param  OpenDeposit  $deposit
     */
    private static function exactNet(array $deposit, int $base): int
    {
        $rate = $deposit['rate'];
        foreach ([0, -1, 1, -2, 2, -3, 3] as $step) {
            $net = $deposit['net_cents'] + $step;
            if ($net > 0 && $net <= $base && $net + Money::vatOf($base, $rate) - Money::vatOf($base - $net, $rate) === $deposit['gross_cents']) {
                return $net;
            }
        }

        return $deposit['net_cents'];
    }

    /**
     * A part of an open deposit.
     *
     * @param  OpenDeposit  $deposit
     * @return OpenDeposit
     */
    public static function part(array $deposit, int $grossCents): array
    {
        return [...$deposit, 'gross_cents' => $grossCents, 'net_cents' => self::netOf($grossCents, $deposit['rate'])];
    }

    /**
     * Whether an invoice in prices excl. VAT can have exactly this total on a rate. With 21% some totals do not exist:
     * € 55,97 gives € 67,72 and € 55,98 gives € 67,74.
     */
    public static function possibleTotal(int $gross, int $rate): bool
    {
        return Money::incl(self::netOf($gross, $rate), $rate) === $gross;
    }

    /** The amount excl. VAT whose amount incl. VAT is exactly $gross (as the deposit split of the quote does). */
    private static function netOf(int $gross, int $rate): int
    {
        $guess = Money::mulDiv($gross, 100, 100 + $rate);
        foreach ([0, -1, 1, -2, 2] as $step) {
            if (Money::incl($guess + $step, $rate) === $gross) {
                return $guess + $step;
            }
        }

        return $guess;
    }
}
