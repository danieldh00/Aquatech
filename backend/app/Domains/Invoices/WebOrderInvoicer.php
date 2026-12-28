<?php

namespace App\Domains\Invoices;

use App\Domains\Logboek\AppLog;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The invoice of a paid webshop order (ADR 0050): the lines of the order as they were priced, the shipping as a line,
 * prices incl. VAT for a private customer (exactly the totals the shop showed), final and paid at once. One invoice
 * per order (unique index); running twice changes nothing. An order made from a quote with a deposit invoice deducts the
 * deposit that is still open on its first invoice (TAK-0144, QuoteDeposits), so the customer never pays it twice.
 *
 * Reads the order through the models of the domain Webshop, read-only, until that domain offers a directory for it.
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type DraftLine from InvoiceBook
 */
final class WebOrderInvoicer
{
    public function __construct(
        private readonly InvoiceBook $book,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceSettings $settings,
        private readonly CustomerDirectory $customers,
        private readonly InvoiceSender $sender,
        private readonly QuoteDeposits $deposits,
    ) {}

    /** The invoice of the order, made when it does not exist yet; null when invoicing webshop orders is off or the order is neither paid nor shipped. */
    public function invoice(string $orderId): ?Invoice
    {
        $settings = $this->settings->get();
        if (! $settings['web_orders']) {
            return null;
        }
        $order = WebOrder::query()->select(WebOrder::COLUMNS)->whereKey($orderId)->first();
        // Its material went to a work order: that one makes the invoice (ADR 0170).
        if ($order?->status === WebOrder::WORK_ORDER) {
            return null;
        }
        // On account with shipments: one invoice per shipment (TAK-0045), unless the whole order was invoiced before.
        if ($order !== null && self::perShipment($order)) {
            return $this->invoiceShipments($order, $settings);
        }
        $existing = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->orderBy('created_at')->orderBy('id')->value('id');
        if (is_string($existing)) {
            return $this->book->fresh($existing);
        }
        // Paid online: invoiced at once. On account: invoiced when the order is shipped (the old shop did the same).
        if ($order === null || $order->status === WebOrder::CANCELLED || ($order->paid_at === null && $order->status !== WebOrder::SHIPPED)) {
            return null;
        }

        try {
            $made = DB::transaction(function () use ($order, $settings): Invoice {
                $invoice = $this->book->create($this->draft($order), ['source' => 'webshop', 'web_order_id' => $order->id]);
                if (! $this->finalizes($order, $settings)) {
                    return $invoice;
                }
                $final = $this->lifecycle->finalize($invoice, null);

                return $order->paid_at === null ? $final : $this->lifecycle->setPaid($final, true, $order->paid_at, null, via: 'webshop');
            });
            // Mailed right away when the invoicing setting "automatisch versturen" is on (TAK-0045); a draft is never sent.
            try {
                $this->sender->autoSend($made, null);
            } catch (Throwable $error) {
                Log::warning('Factuur van webshopbestelling niet verstuurd', ['order' => $order->number, 'error' => AppLog::describe($error)]);
            }

            return $made;
        } catch (UniqueConstraintViolationException) {
            // Another worker made it at the same moment.
            $id = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->value('id');

            return is_string($id) ? $this->book->fresh($id) : null;
        }
    }

    /** Whether every delivery of this order gets an invoice of its own. */
    private static function perShipment(WebOrder $order): bool
    {
        return $order->paid_at === null && Shipment::query()->where('web_order_id', $order->id)->exists()
            && ! Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNull('web_order_shipment_id')->whereNull('web_order_change_id')->exists();
    }

    /** How many deliveries of an order on account wait for an invoice, after its job failed (Melding: TAK-0529). */
    public function missingDeliveries(WebOrder $order): int
    {
        if ($order->status === WebOrder::WORK_ORDER || ! self::perShipment($order)) {
            return 0;
        }

        return Shipment::query()->where('web_order_id', $order->id)
            ->whereNotIn('id', Invoice::query()->select('web_order_shipment_id')->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_shipment_id'))
            ->count();
    }

    /**
     * The invoice of an order as a draft, without making it: for the work order that took the order over (ADR 0170).
     *
     * @return Draft|null
     */
    public function orderDraft(string $orderId): ?array
    {
        $order = WebOrder::query()->select(WebOrder::COLUMNS)->whereKey($orderId)->first();

        return $order === null ? null : [...$this->draft($order), 'invoice_date' => null, 'reference' => 'Bestelling '.$order->number];
    }

    /**
     * What the invoices of these orders bring in: the amounts of orderDraft() before a deposit, without customer.
     *
     * @param  list<string>  $orderIds
     * @return array<string, Draft>
     */
    public function agreed(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $lines = WebOrderLine::query()->select(WebOrderLine::COLUMNS)->whereIn('web_order_id', $orderIds)->orderBy('position')->get()->groupBy('web_order_id');
        $out = [];
        foreach (WebOrder::query()->select(WebOrder::COLUMNS)->whereIn('id', $orderIds)->get() as $order) {
            $out[$order->id] = [
                'prices_incl' => self::pricesIncl($order), 'vat_reverse_charge' => $order->vat_shifted,
                'lines' => self::orderLines($order, array_values($lines->get($order->id)?->all() ?? []), true),
            ];
        }

        return $out;
    }

    /**
     * Takes back the invoices of a cancelled order that the deposit of its quote paid completely, or whose payment went back
     * (Melding: TAK-0529): a final invoice is credited for what is not credited yet, a draft is removed. The same goes for the unpaid invoice of what was added later. The deposit is then open again for the other orders and invoices of the quote.
     */
    public function withdrawCovered(string $orderId, ?User $actor): void
    {
        foreach (Invoice::query()->select('id')->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->get() as $row) {
            $invoice = $this->book->fresh($row->id);
            if ($invoice->isDraft()) {
                $this->book->delete($invoice);

                continue;
            }
            // A credit that was started by hand can be for a part only; then a second one takes the rest.
            for ($round = 0; $round < 2 && $this->book->fresh($invoice->id)->credited_at === null; $round++) {
                $this->lifecycle->finalize($this->lifecycle->credit($invoice, $actor), $actor);
            }
        }
    }

    /**
     * Holds the invoices of the order that are not credited, whatever their status, until the commit: a payment that comes in
     * meanwhile waits, and then finds the credited invoice. Call inside a transaction with the order locked.
     */
    public function lockInvoices(string $orderId): void
    {
        Invoice::query()->select(['id'])->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * The number of a paid invoice for what was added to the order later, null when there is none (or it was credited).
     */
    public function paidSupplement(string $orderId): ?string
    {
        $number = Invoice::query()->where('web_order_id', $orderId)->whereNotNull('web_order_change_id')->where('kind', Invoice::INVOICE)
            ->where('status', Invoice::PAID)->whereNull('credited_at')->orderBy('created_at')->value('number');

        return is_string($number) ? $number : null;
    }

    /**
     * The additional invoice for the lines a change added to an already paid order (TAK-0041): dated today, final, unpaid, mailed with
     * the bank details (no payment link), linked to the order and to that change. Null when invoicing webshop orders is
     * off, when the order was cancelled meanwhile, when the order has no whole-order invoice (yet: that invoice then still contains the added lines, or the shipments are invoiced one by one), or when the
     * change added nothing. Running twice returns the same invoice (unique index per change).
     */
    public function supplement(string $orderId, string $changeId): ?Invoice
    {
        $settings = $this->settings->get();
        if (! $settings['web_orders']) {
            return null;
        }
        $existing = Invoice::query()->where('web_order_change_id', $changeId)->where('kind', Invoice::INVOICE)->value('id');
        if (is_string($existing)) {
            return $this->book->fresh($existing);
        }
        $order = WebOrder::query()->select(WebOrder::COLUMNS)->whereKey($orderId)->first();
        // Only a whole-order invoice counts: an order on account invoiced per shipment invoices the added lines with their own shipment.
        $hasOriginal = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->whereNull('web_order_shipment_id')->exists();
        if ($order === null || ! $hasOriginal) {
            return null;
        }
        $lines = array_values(WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $orderId)->where('added_by_change_id', $changeId)->orderBy('position')->get()->all());
        if ($lines === []) {
            return null;
        }

        try {
            $made = DB::transaction(function () use ($order, $changeId, $lines, $settings): ?Invoice {
                // Cancelling locks the order too: it either sees this invoice and credits it, or the order is cancelled here.
                $status = WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('status');
                if ($status === WebOrder::CANCELLED) {
                    return null;
                }
                $invoice = $this->book->create([...$this->draft($order, $lines, false, ' (aanvulling)', false), 'invoice_date' => null], ['source' => 'webshop', 'web_order_id' => $order->id, 'web_order_change_id' => $changeId]);

                return $settings['web_orders_finalize'] ? $this->lifecycle->finalize($invoice, null) : $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            $id = Invoice::query()->where('web_order_change_id', $changeId)->where('kind', Invoice::INVOICE)->value('id');

            return is_string($id) ? $this->book->fresh($id) : null;
        }
        if ($made === null) {
            return null;
        }
        try {
            $this->sender->autoSend($made, null);
        } catch (Throwable $error) {
            Log::warning('Bijfactuur van webshopbestelling niet verstuurd', ['order' => $order->number, 'error' => AppLog::describe($error)]);
        }

        return $made;
    }

    /**
     * Invoices every shipment of an order on account that has no invoice yet, oldest first, and returns the first invoice
     * of the order (null when nothing could be invoiced). Only the shipped quantities are invoiced; the shipping costs go
     * on the first invoice of the order. The unique index per shipment keeps a repeated or parallel run from doubling.
     *
     * @param  array{web_orders_finalize: bool}&array<string, mixed>  $settings
     */
    private function invoiceShipments(WebOrder $order, array $settings): ?Invoice
    {
        $done = Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_shipment_id')
            ->pluck('web_order_shipment_id')->all();
        $shipments = Shipment::query()->select(['id', 'number'])->where('web_order_id', $order->id)->orderBy('number')->get();
        foreach ($shipments as $shipment) {
            if (in_array($shipment->id, $done, true)) {
                continue;
            }
            try {
                $final = DB::transaction(function () use ($order, $shipment, $settings, $shipments): Invoice {
                    // Serialise parallel workers of the same order, so the shipping costs land on one invoice only.
                    WebOrder::query()->select(['id'])->whereKey($order->id)->lockForUpdate()->first();
                    $first = ! Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->exists();
                    $draft = $this->draft($order, $this->shipmentLines($order, $shipment->id), $first, $shipments->count() > 1 ? ' (levering '.$shipment->number.')' : '');
                    $invoice = $this->book->create($draft, ['source' => 'webshop', 'web_order_id' => $order->id, 'web_order_shipment_id' => $shipment->id]);

                    return $this->finalizes($order, $settings) ? $this->lifecycle->finalize($invoice, null) : $invoice;
                });
            } catch (UniqueConstraintViolationException) {
                // Another worker invoiced this shipment at the same moment.
                continue;
            }
            try {
                $this->sender->autoSend($final, null);
            } catch (Throwable $error) {
                // A mail problem never blocks invoicing the next shipment; the invoice stays unsent and can be sent by hand.
                Log::warning('Factuur van webshopbestelling niet verstuurd', ['order' => $order->number, 'error' => AppLog::describe($error)]);
            }
        }
        $this->checkSum($order, $shipments->count());
        $first = Invoice::query()->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNull('web_order_change_id')->orderBy('created_at')->orderBy('id')->value('id');

        return is_string($first) ? $this->book->fresh($first) : null;
    }

    /**
     * Once the order is fully shipped and every shipment is invoiced, the invoices together must equal the order total
     * (TAK-0045); a difference is logged for a person to look at, never corrected by itself.
     */
    private function checkSum(WebOrder $order, int $shipmentCount): void
    {
        if ($order->status !== WebOrder::SHIPPED) {
            return;
        }
        $invoices = Invoice::query()->select(['total_cents'])->where('web_order_id', $order->id)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_shipment_id')->get();
        if ($invoices->count() < $shipmentCount || $invoices->sum('total_cents') === $order->total_incl_cents) {
            return;
        }
        Log::warning('Facturen per levering wijken af van het besteltotaal', ['order' => $order->number, 'invoices' => $invoices->sum('total_cents'), 'order_total' => $order->total_incl_cents]);
    }

    /**
     * Whether the invoice is finalized (and so mailed) at once: the invoicing setting is on and the customer is not set to
     * "Automatisch factureren: uit" (TAK-0045); otherwise it stays a concept for a person to check and send. An order
     * paid online is always finalized and marked paid: a concept would never receive the paid state.
     *
     * @param  array{web_orders_finalize: bool}&array<string, mixed>  $settings
     */
    private function finalizes(WebOrder $order, array $settings): bool
    {
        if (! $settings['web_orders_finalize']) {
            return false;
        }
        if ($order->paid_at !== null) {
            return true;
        }
        $profile = $order->customer_id === null ? null : $this->customers->invoiceProfile($order->customer_id);

        return $profile === null || $profile['auto_invoice'];
    }

    /**
     * The order lines of one shipment with the shipped quantity, in order position.
     *
     * @return list<WebOrderLine>
     */
    private function shipmentLines(WebOrder $order, string $shipmentId): array
    {
        $shipped = [];
        foreach (ShipmentLine::query()->where('shipment_id', $shipmentId)->get() as $shipmentLine) {
            $shipped[$shipmentLine->web_order_line_id] = $shipmentLine->qty;
        }
        $lines = [];
        foreach (WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get() as $line) {
            $qty = $shipped[$line->id] ?? 0;
            if ($qty > 0) {
                $line->qty = $qty;
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param  list<WebOrderLine>|null  $orderLines  the lines to invoice; null = all lines of the order
     * @param  bool  $withShipping  put the shipping costs on this invoice
     * @return Draft
     */
    private function draft(WebOrder $order, ?array $orderLines = null, bool $withShipping = true, string $referenceSuffix = '', bool $deductDeposit = true): array
    {
        $pricesIncl = self::pricesIncl($order);
        $wholeOrder = $orderLines === null;
        $lines = self::orderLines($order, $orderLines ?? array_values(WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get()->all()), $withShipping);
        if ($deductDeposit && $order->quote_id !== null) {
            $base = [];
            foreach ($lines as $line) {
                $base[$line['vat_rate']] = ($base[$line['vat_rate']] ?? 0) + intdiv($line['quantity_hundredths'] * $line['unit_price_cents'], 100);
            }
            $open = $this->deposits->open($order->quote_id, $order->id);
            if ($order->paid_at !== null && $order->deposit_deduction !== null) {
                // Paid up front: exactly the deposit that was not asked again (OrderAmountDue), however much is open now.
                $kept = $order->deposit_deduction;
                $open = array_values(array_filter(array_map(static function (array $deposit) use ($kept): array {
                    $gross = min($deposit['gross_cents'], $kept[$deposit['rate']] ?? 0);

                    return $gross === $deposit['gross_cents'] ? $deposit : QuoteDeposits::part($deposit, $gross);
                }, $open), static fn (array $deposit): bool => $deposit['gross_cents'] > 0));
            }
            $quoteNumber = $open === [] ? '' : $open[0]['quote_number'];
            foreach (QuoteDeposits::lines($open, $base, $pricesIncl, static fn (int $rate): string => InvoiceText::get('deposit_deducted', ['number' => $quoteNumber, 'rate' => $rate]), $pricesIncl ? null : $base) as $deduction) {
                $lines[] = $deduction;
            }
        }
        $address = $order->billing_address ?? $order->address;
        $company = self::field($address, 'company');
        $name = self::field($address, 'name') !== '' ? self::field($address, 'name') : $order->name;
        $profile = $order->customer_id === null ? null : $this->customers->invoiceProfile($order->customer_id);

        $draft = [
            'customer_id' => $profile === null ? null : $order->customer_id,
            'invoice_date' => ($order->paid_at ?? now())->setTimezone('Europe/Amsterdam')->toDateString(),
            'language' => 'nl',
            'reference' => 'Webshopbestelling '.$order->number.$referenceSuffix,
            'customer' => [
                'name' => $company !== '' ? $company : $name,
                'contact' => $company !== '' ? $name : null,
                'address' => self::addressText($address),
                'email' => $order->email,
                'phone' => $order->phone,
                'vat_number' => $order->vat_shifted && $order->vat_number !== null ? $order->vat_number : ($profile['vat_number'] ?? null),
            ],
            'prices_incl' => $pricesIncl,
            // VAT shifted to the buyer on the order (ADR 0092): 0% and the note on the invoice, with the number that was checked then.
            'vat_reverse_charge' => $order->vat_shifted,
            'settled_vat_number' => $order->vat_shifted ? $order->vat_number : null,
            'lines' => $lines,
        ];

        $totals = InvoiceMath::totals(array_map(static fn (array $line): array => [
            'quantity_hundredths' => $line['quantity_hundredths'], 'unit_price_cents' => $line['unit_price_cents'],
            'vat_rate' => $line['vat_rate'], 'revenue_group' => $line['revenue_group'] ?? 'producten',
        ], array_values(array_filter($lines, static fn (array $line): bool => ! ($line['is_deposit'] ?? false)))), $pricesIncl, reverseCharge: $order->vat_shifted);
        if ($wholeOrder && $totals['total_cents'] !== $order->total_incl_cents) {
            Log::warning('Factuur van webshopbestelling wijkt af van het besteltotaal', ['order' => $order->number, 'invoice' => $totals['total_cents'], 'order_total' => $order->total_incl_cents]);
        }

        return $draft;
    }

    /**
     * A quote is in prices excl. VAT, so the invoice of its order is too, also of a private customer: a rounded unit price
     * incl. VAT times the quantity would be another amount than was agreed and paid (orders of before TAK-0382 say incl.).
     */
    public static function pricesIncl(WebOrder $order): bool
    {
        return ! $order->prices_excl && $order->quote_id === null;
    }

    /**
     * @param  list<WebOrderLine>  $orderLines
     * @return list<DraftLine>
     */
    private static function orderLines(WebOrder $order, array $orderLines, bool $withShipping): array
    {
        $pricesIncl = self::pricesIncl($order);
        $lines = [];
        foreach ($orderLines as $line) {
            $lines[] = [
                'article_id' => $line->article_id,
                'code' => $line->code,
                'description' => $line->name,
                'quantity_hundredths' => $line->qty * 100,
                'unit' => $line->unit,
                'unit_price_cents' => $pricesIncl ? $line->unit_incl_cents : $line->unit_excl_cents,
                'vat_rate' => $line->vat_rate,
                'revenue_group' => 'producten',
            ];
        }
        if ($withShipping && $order->shipping_excl_cents > 0) {
            $lines[] = [
                'description' => InvoiceText::get('web_order_line', ['method' => strtoupper($order->shipping_method)]),
                'quantity_hundredths' => 100,
                'unit_price_cents' => $pricesIncl ? $order->shipping_excl_cents + $order->shipping_vat_cents : $order->shipping_excl_cents,
                'vat_rate' => WebOrder::SHIPPING_VAT_RATE,
                'revenue_group' => 'overig',
            ];
        }

        return $lines;
    }

    /**
     * An address as text, one part per line.
     *
     * @param  array<string, string>  $address
     */
    public static function addressText(array $address): string
    {
        $street = trim(self::field($address, 'street').' '.self::field($address, 'house_number'));
        $city = trim(self::field($address, 'postcode').' '.self::field($address, 'city'));
        $country = self::field($address, 'country');
        $country = $country !== 'NL' ? $country : '';

        return implode("\n", array_filter([$street, $city, $country], static fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<string, string>  $address
     */
    private static function field(array $address, string $key): string
    {
        return array_key_exists($key, $address) ? trim($address[$key]) : '';
    }
}
