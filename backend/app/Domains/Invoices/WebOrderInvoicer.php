<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The invoice of a paid webshop order (ADR 0050): the lines of the order as they were priced, the shipping as a line,
 * prices incl. VAT for a private customer (exactly the totals the shop showed), final and paid at once. One invoice
 * per order (unique index); running twice changes nothing.
 *
 * Reads the order through the models of the domain Webshop, read-only, until that domain offers a directory for it.
 *
 * @phpstan-import-type Draft from InvoiceBook
 */
final class WebOrderInvoicer
{
    public function __construct(
        private readonly InvoiceBook $book,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceSettings $settings,
        private readonly CustomerDirectory $customers,
    ) {}

    /** The invoice of the order, made when it does not exist yet; null when invoicing webshop orders is off or the order is neither paid nor shipped. */
    public function invoice(string $orderId): ?Invoice
    {
        $settings = $this->settings->get();
        if (! $settings['web_orders']) {
            return null;
        }
        $existing = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->value('id');
        if (is_string($existing)) {
            return $this->book->fresh($existing);
        }
        $order = WebOrder::query()->select(WebOrder::COLUMNS)->whereKey($orderId)->first();
        // Paid online: invoiced at once. On account: invoiced when the order is shipped (the old shop did the same).
        if ($order === null || ($order->paid_at === null && $order->status !== WebOrder::SHIPPED)) {
            return null;
        }

        try {
            return DB::transaction(function () use ($order, $settings): Invoice {
                $invoice = $this->book->create($this->draft($order), ['source' => 'webshop', 'web_order_id' => $order->id]);
                if (! $settings['web_orders_finalize']) {
                    return $invoice;
                }
                $final = $this->lifecycle->finalize($invoice, null);

                return $order->paid_at === null ? $final : $this->lifecycle->setPaid($final, true, $order->paid_at, null, via: 'webshop');
            });
        } catch (UniqueConstraintViolationException) {
            // Another worker made it at the same moment.
            $id = Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->value('id');

            return is_string($id) ? $this->book->fresh($id) : null;
        }
    }

    /**
     * @return Draft
     */
    private function draft(WebOrder $order): array
    {
        $pricesIncl = ! $order->prices_excl;
        $lines = [];
        $orderLines = WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $order->id)->orderBy('position')->get();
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
        if ($order->shipping_excl_cents > 0) {
            $lines[] = [
                'description' => InvoiceText::get('web_order_line', ['method' => strtoupper($order->shipping_method)]),
                'quantity_hundredths' => 100,
                'unit_price_cents' => $pricesIncl ? $order->shipping_excl_cents + $order->shipping_vat_cents : $order->shipping_excl_cents,
                'vat_rate' => WebOrder::SHIPPING_VAT_RATE,
                'revenue_group' => 'overig',
            ];
        }
        $address = $order->billing_address ?? $order->address;
        $company = self::field($address, 'company');
        $name = self::field($address, 'name') !== '' ? self::field($address, 'name') : $order->name;
        $profile = $order->customer_id === null ? null : $this->customers->invoiceProfile($order->customer_id);

        $draft = [
            'customer_id' => $profile === null ? null : $order->customer_id,
            'invoice_date' => ($order->paid_at ?? now())->setTimezone('Europe/Amsterdam')->toDateString(),
            'language' => 'nl',
            'reference' => 'Webshopbestelling '.$order->number,
            'customer' => [
                'name' => $company !== '' ? $company : $name,
                'contact' => $company !== '' ? $name : null,
                'address' => self::addressText($address),
                'email' => $order->email,
                'phone' => $order->phone,
                'vat_number' => $profile['vat_number'] ?? null,
            ],
            'prices_incl' => $pricesIncl,
            // VAT shifted to the buyer on the order (ADR 0092): 0% and the note on the invoice; the book checks the number.
            'vat_reverse_charge' => $order->vat_shifted,
            'lines' => $lines,
        ];

        $totals = InvoiceMath::totals(array_map(static fn (array $line): array => [
            'quantity_hundredths' => $line['quantity_hundredths'], 'unit_price_cents' => $line['unit_price_cents'],
            'vat_rate' => $line['vat_rate'], 'revenue_group' => $line['revenue_group'],
        ], $lines), $pricesIncl, reverseCharge: $order->vat_shifted);
        if ($totals['total_cents'] !== $order->total_incl_cents) {
            Log::warning('Factuur van webshopbestelling wijkt af van het besteltotaal', ['order' => $order->number, 'invoice' => $totals['total_cents'], 'order_total' => $order->total_incl_cents]);
        }

        return $draft;
    }

    /**
     * @param  array<string, string>  $address
     */
    private static function addressText(array $address): string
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
