<?php

namespace App\Domains\Invoices;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\OrderInvoices;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The credit note of a completed webshop return (ADR 0052): the approved pieces against the final invoices of the order,
 * plus the shipping when a private customer has sent everything back (with earlier returns). One credit note per return
 * and invoice (unique index); running twice changes nothing, and a draft left behind is finalised on the next run.
 *
 * A discount (a line that lowers the invoice) goes back in proportion to the value of the returned pieces, the last piece
 * takes the rest of it. What a settled deposit paid goes back to that deposit (InvoiceLifecycle::creditPart).
 *
 * The rest of a partly shipped order that is not delivered any more is credited the same way (creditDropped).
 *
 * Reads the return and the order through the models of the domain Webshop, read-only, like WebOrderInvoicer.
 *
 * @phpstan-import-type OpenLine from InvoiceLifecycle
 *
 * @phpstan-type Wanted array{code: string, price: int, left: int}
 */
final class WebReturnCreditor
{
    public function __construct(
        private readonly InvoiceBook $book,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceSettings $settings,
        private readonly OrderInvoices $orderInvoices,
    ) {}

    /**
     * The credit notes of the return, made when they do not exist yet; the answer is the first one. Null when invoicing webshop orders is off, the
     * return is not completed (approved is enough with the setting "credit on approval"), the order has no final invoice, or nothing of the return is still on the invoice.
     *
     * @throws InvoiceRefused
     */
    public function credit(string $returnId): ?Invoice
    {
        $settings = $this->settings->get();
        if (! $settings['web_orders']) {
            return null;
        }
        $made = $this->creditsOf($returnId);
        if ($made === []) {
            $return = WebReturn::query()->select(['id', 'web_order_id', 'number', 'status'])->whereKey($returnId)->first();
            $ready = $return !== null && ($return->status === WebReturn::COMPLETED || ($return->status === WebReturn::APPROVED && $settings['web_credit_on_approval']));
            if ($return === null || ! $ready) {
                return null;
            }
            try {
                // All or none: a run that stops halfway starts again with every invoice.
                $made = DB::transaction(fn (): array => $this->make($return));
            } catch (UniqueConstraintViolationException) {
                // Another worker made them at the same moment.
                $made = $this->creditsOf($returnId);
            }
        }
        $credits = array_map(fn (Invoice $credit): Invoice => $this->finish($credit, $settings['web_orders_finalize']), $made);

        return $credits[0] ?? null;
    }

    /**
     * The credit notes of a return that exist, oldest first.
     *
     * @return list<Invoice>
     */
    private function creditsOf(string $returnId): array
    {
        return array_values(array_map(
            fn (Invoice $row): Invoice => $this->book->fresh($row->id),
            Invoice::query()->select(['id'])->where('web_return_id', $returnId)->orderBy('created_at')->orderBy('id')->get()->all(),
        ));
    }

    /**
     * Credits the returned pieces on the final invoices of the order (one per delivery and per addition), the newest
     * first: the shipping is on the first invoice, so by then it is known whether the customer keeps anything. A line
     * added later with its own invoice is credited there and nowhere else, also when the original has the same code.
     *
     * @return list<Invoice>
     */
    private function make(WebReturn $return): array
    {
        $originals = Invoice::query()->select(['id', 'web_order_change_id'])->where('web_order_id', $return->web_order_id)->where('kind', Invoice::INVOICE)
            ->where('status', '!=', Invoice::DRAFT)->orderByDesc('created_at')->orderByDesc('id')->get();
        if ($originals->isEmpty()) {
            // No final invoice (yet): the beheerder credits by hand in Facturen once it is there.
            Log::info('Retour zonder definitieve factuur: geen creditnota gemaakt', ['return' => $return->number]);

            return [];
        }
        $private = WebOrder::query()->whereKey($return->web_order_id)->value('customer_group') !== Buyer::BUSINESS;

        return $this->creditPieces($originals->all(), $this->returnedPieces($return), $private, ['web_return_id' => $return->id], 'retour '.$return->number);
    }

    /**
     * Credits the pieces of a partly shipped order that are not delivered any more, on the final invoices of the order as a
     * whole and of what was added later. An invoice per shipment only holds what was shipped, so it is left alone. Call
     * inside a transaction with the order locked, before its lines change (Melding: TAK-0529).
     *
     * @param  non-empty-list<array{line: WebOrderLine, qty: int}>  $dropped
     * @return int|null what was paid on those invoices and is credited now, in cents; null when there is no such invoice
     *
     * @throws OrderRefused
     */
    public function creditDropped(WebOrder $order, array $dropped): ?int
    {
        $originals = Invoice::query()->select(['id', 'web_order_change_id', 'status', 'total_cents'])->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)
            ->whereNull('web_order_shipment_id')->orderByDesc('created_at')->orderByDesc('id')->lockForUpdate()->get();
        if ($originals->isEmpty()) {
            return null;
        }
        if ($originals->contains(static fn (Invoice $row): bool => $row->status === Invoice::DRAFT)) {
            throw new OrderRefused(409, 'invoice_draft');
        }
        $changes = $this->orderInvoices->supplementedChanges($order->id);
        $price = WebOrderInvoicer::pricesIncl($order) ? 'unit_incl_cents' : 'unit_excl_cents';
        $wanted = [];
        foreach ($dropped as ['line' => $line, 'qty' => $qty]) {
            $change = in_array($line->added_by_change_id, $changes, true) ? (string) $line->added_by_change_id : '';
            $wanted[$change][] = ['code' => mb_strtoupper($line->code), 'price' => $line->{$price}, 'left' => $qty * 100];
        }
        $paid = 0;
        $finalize = $this->settings->get()['web_orders_finalize'];
        foreach ($this->creditPieces($originals->all(), $wanted, false, [], 'het vervallen deel van bestelling '.$order->number) as $credit) {
            $original = $originals->firstWhere('id', $credit->credit_of_id);
            // The office may have given part back by hand: never more than what is left of the invoice.
            $left = $original === null ? 0 : OpenAmount::of($original);
            $this->finish($credit, $finalize);
            if ($original?->status === Invoice::PAID) {
                $paid += min(-$credit->total_cents, $left);
            }
        }

        return $paid;
    }

    /**
     * @param  array<Invoice>  $originals  the final invoices, newest first
     * @param  array<string, list<Wanted>>  $wanted  per change id, see returnedPieces()
     * @param  array{web_return_id?: string}  $links
     * @param  string  $why  what the pieces are credited for, on the credit note
     * @return list<Invoice>
     */
    private function creditPieces(array $originals, array $wanted, bool $private, array $links, string $why): array
    {
        $keepsPieces = false;
        $credits = [];
        $invoices = $wanted === [] ? [] : array_map(fn (Invoice $row): Invoice => $this->book->fresh($row->id), array_values($originals));
        foreach ($invoices as $index => $original) {
            $change = (string) $original->web_order_change_id;
            $wanted[$change] ??= [];
            // Pieces that are at their own price on an older invoice wait for that one.
            $later = [];
            foreach (array_slice($invoices, $index + 1) as $older) {
                foreach ((string) $older->web_order_change_id === $change ? $older->lines : [] as $line) {
                    $later[mb_strtoupper((string) $line->code).'|'.$line->unit_price_cents] = true;
                }
            }
            $credit = $this->lifecycle->creditPart(
                $original,
                $this->picker($wanted[$change], $later, $keepsPieces, $private),
                $links,
                'Creditering van factuur '.$original->number.' voor '.$why,
                null,
            );
            if ($credit !== null) {
                $credits[] = $credit;
            }
        }
        $rest = [];
        foreach (array_merge(...array_values($wanted)) as $entry) {
            if ($entry['left'] > 0) {
                $rest[] = $entry['code'];
            }
        }
        if ($rest !== []) {
            Log::warning('Creditnota: niet helemaal gecrediteerd: niet alle stuks staan op een definitieve factuur', ['for' => $why, 'codes' => array_values(array_unique($rest))]);
        }

        return $credits;
    }

    /**
     * Per line of the invoice how much to credit: the returned pieces by code and price, in invoice order. The office may
     * have changed the price on a draft invoice, so pieces that are nowhere at their own price go by code alone.
     *
     * @param  list<Wanted>  $wanted  what is returned and not credited yet
     * @param  array<string, true>  $later  `code|price` of the lines on the older invoices, which come next
     * @param  bool  $keepsPieces  whether the customer keeps pieces of the order, over all invoices so far
     * @return callable(list<OpenLine>): list<int>
     */
    private function picker(array &$wanted, array $later, bool &$keepsPieces, bool $private): callable
    {
        return function (array $open) use (&$wanted, $later, &$keepsPieces, $private): array {
            /** @var list<OpenLine> $open */
            $take = array_fill(0, count($open), 0);
            $isPiece = static fn (InvoiceLine $line): bool => (string) $line->code !== '' && $line->amount_cents >= 0;
            foreach ([true, false] as $samePrice) {
                foreach ($wanted as $number => $entry) {
                    if (! $samePrice && isset($later[$entry['code'].'|'.$entry['price']])) {
                        continue;
                    }
                    foreach ($open as $index => ['line' => $line, 'left' => $left]) {
                        if (! $isPiece($line) || mb_strtoupper((string) $line->code) !== $entry['code'] || ($samePrice && $line->unit_price_cents !== $entry['price'])) {
                            continue;
                        }
                        $pieces = max(0, min($left - $take[$index], $wanted[$number]['left']));
                        $take[$index] += $pieces;
                        $wanted[$number]['left'] -= $pieces;
                    }
                }
            }
            $piecesLeft = array_any($open, static fn (array $entry, int $index): bool => $isPiece($entry['line']) && $take[$index] < $entry['left']);
            $keepsPieces = $keepsPieces || $piecesLeft;
            // Nothing of this invoice comes back: a discount that an earlier credit by hand left out is not for this return.
            $returned = array_sum($take) > 0;
            foreach ($open as $index => ['line' => $line, 'left' => $left]) {
                if ($isPiece($line)) {
                    continue;
                }
                $shipping = $line->amount_cents >= 0 && $private && ! $keepsPieces && $line->revenue_group === 'overig';
                if (! $piecesLeft && ($line->is_deposit || $shipping)) {
                    $take[$index] = $left;
                } elseif ($returned && $line->amount_cents < 0 && ! $line->is_deposit) {
                    $take[$index] = self::discountShare($open, $take, $index, $piecesLeft);
                }
            }

            return array_values($take);
        };
    }

    /**
     * How much of a discount goes back with these pieces, in cents: its share of what was sold at the same VAT rate and is
     * back by now, minus what earlier credit notes gave.
     *
     * @param  list<OpenLine>  $open
     * @param  array<int, int>  $take
     */
    private static function discountShare(array $open, array $take, int $discount, bool $piecesLeft): int
    {
        ['line' => $row, 'left' => $left, 'whole' => $whole] = $open[$discount];
        $sold = 0;
        $kept = 0;
        foreach ($open as $index => ['line' => $line, 'left' => $lineLeft]) {
            if ($line->amount_cents > 0 && $line->vat_rate === $row->vat_rate && $line->revenue_group !== 'overig') {
                $sold += $line->amount_cents;
                $kept += InvoiceMath::lineAmount($lineLeft - $take[$index], $line->unit_price_cents);
            }
        }
        if ($sold <= 0) {
            return $piecesLeft ? 0 : $left;
        }

        return max(0, min($left, Money::mulDiv($whole, $sold - $kept, $sold) - ($whole - $left)));
    }

    /**
     * The approved pieces of the return in hundredths, with the code and the price they have on an invoice: under the id of
     * the change for a line that has its own additional invoice (final or not), under '' for every other line.
     *
     * @return array<string, list<Wanted>>
     */
    private function returnedPieces(WebReturn $return): array
    {
        $changes = $this->orderInvoices->supplementedChanges($return->web_order_id);
        $order = WebOrder::query()->select(['id', 'prices_excl', 'quote_id'])->whereKey($return->web_order_id)->firstOrFail();
        $price = WebOrderInvoicer::pricesIncl($order) ? 'unit_incl_cents' : 'unit_excl_cents';
        $rows = WebReturnLine::query()->join('web_order_lines', 'web_order_lines.id', '=', 'web_return_lines.web_order_line_id')
            ->where('web_return_lines.web_return_id', $return->id)->where('web_return_lines.qty', '>', 0)->orderBy('web_order_lines.position')
            ->select(['web_order_lines.code', 'web_order_lines.added_by_change_id', 'web_return_lines.qty'])->selectRaw('web_order_lines.'.$price.' as price')->toBase()->get();
        $wanted = [];
        foreach ($rows as $row) {
            /** @var object{code: string, added_by_change_id: string|null, qty: int|string, price: int|string} $row */
            $change = in_array($row->added_by_change_id, $changes, true) ? (string) $row->added_by_change_id : '';
            $wanted[$change][] = ['code' => mb_strtoupper($row->code), 'price' => (int) $row->price, 'left' => (int) $row->qty * 100];
        }

        return $wanted;
    }

    /**
     * Finalises a draft credit note when webshop invoices are finalised at once. When it comes above what is left (the
     * office gave part back already by hand) it stays a draft: which amount is right is for the office.
     */
    private function finish(Invoice $credit, bool $finalize): Invoice
    {
        if (! $finalize || ! $credit->isDraft()) {
            return $credit;
        }
        try {
            return $this->lifecycle->finalize($credit, null);
        } catch (InvoiceRefused $refused) {
            Log::warning('Creditnota van een retour blijft concept: '.$refused->getMessage(), ['credit' => $credit->id]);

            return $credit;
        }
    }
}
