<?php

namespace App\Domains\Webshop\Orders;

use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes a webshop order from an accepted quote (ADR 0129, as "Offerte omzetten naar bestelling" in the old app). The
 * domain Quotes builds the order (QuoteOrderConverter): lines, amounts and totals come from the quote and are never
 * priced again, so the customer pays what was accepted. The order is on account and is delivered with own transport;
 * the stock that is free is reserved, the rest waits (never a refusal for stock). One order per quote.
 *
 * @phpstan-type QuoteOrderAddress array{name: string, company: string|null, street: string, house_number: string, postcode: string, city: string, country: string}
 * @phpstan-type QuoteOrderLine array{article_id: string|null, code: string, name: string, unit: string, qty: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int}
 * @phpstan-type QuoteOrderSpec array{quote_id: string, quote_number: string, customer_id: string|null, business: bool, name: string, email: string, phone: string|null, address: QuoteOrderAddress, billing_address: QuoteOrderAddress|null, vat_shifted: bool, vat_number: string|null, note?: string|null, excl_cents: int, vat_cents: int, total_incl_cents: int, lines: list<QuoteOrderLine>}
 */
final class QuoteOrderPlacer
{
    public function __construct(
        private readonly OrderPlacer $placer,
        private readonly OrderStock $stock,
        private readonly Tenancy $tenancy,
    ) {}

    /** The order made from this quote, if any. */
    public function orderOf(string $quoteId): ?WebOrder
    {
        return WebOrder::query()->select(['id', 'number', 'status'])->where('quote_id', $quoteId)->first();
    }

    /**
     * Makes the order. Runs inside the transaction of the caller (that locks the quote); WebOrderPlaced follows after
     * the commit, so a supplier order is only prepared for an order that really exists.
     *
     * @param  QuoteOrderSpec  $spec
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}
     */
    public function create(array $spec): array
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => $this->placer->nextNumberOf(OrderPlacer::SALES_PREFIX, CarbonImmutable::now('Europe/Amsterdam')->year),
            'customer_id' => $spec['customer_id'],
            'customer_group' => $spec['business'] ? 'zakelijk' : 'particulier',
            'wholesale' => false,
            'status' => WebOrder::NEW,
            'payment_method' => WebOrder::ON_ACCOUNT,
            'pay_status' => null,
            'name' => mb_substr($spec['name'], 0, 160),
            'email' => mb_substr($spec['email'], 0, 254),
            'phone' => $spec['phone'] === null ? null : mb_substr($spec['phone'], 0, 40),
            'address' => $spec['address'],
            'billing_address' => $spec['billing_address'],
            'shipping_method' => 'eigen',
            'shipping_excl_cents' => 0,
            'shipping_vat_cents' => 0,
            'prices_excl' => $spec['business'],
            'excl_cents' => $spec['excl_cents'],
            'vat_cents' => $spec['vat_cents'],
            'total_incl_cents' => $spec['total_incl_cents'],
            'note' => mb_substr('Uit offerte '.$spec['quote_number'].(($spec['note'] ?? null) !== null ? "\nProject: ".$spec['note'] : ''), 0, 1000),
            'vat_shifted' => $spec['vat_shifted'],
            'vat_number' => $spec['vat_shifted'] ? $spec['vat_number'] : null,
            'quote_id' => $spec['quote_id'],
            'source' => WebOrder::SOURCE_QUOTE,
        ])->save();

        $now = now();
        $rows = [];
        $stockLines = [];
        foreach ($spec['lines'] as $position => $line) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'tenant_id' => $this->tenancy->id(),
                'web_order_id' => $order->id,
                'position' => $position + 1,
                'article_id' => $line['article_id'],
                'code' => mb_substr($line['code'], 0, 60),
                'base_code' => mb_substr($line['code'], 0, 60),
                'name' => mb_substr($line['name'], 0, 200),
                'unit' => mb_substr($line['unit'], 0, 20),
                'qty' => $line['qty'],
                'stock_per' => 1,
                'vat_rate' => $line['vat_rate'],
                'unit_excl_cents' => $line['unit_excl_cents'],
                'unit_incl_cents' => $line['unit_incl_cents'],
                'line_excl_cents' => $line['line_excl_cents'],
                'line_incl_cents' => $line['line_incl_cents'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($line['article_id'] !== null) {
                $stockLines[] = ['article_id' => $line['article_id'], 'qty' => $line['qty']];
            }
        }
        WebOrderLine::query()->insert($rows);
        $shortages = $this->stock->reserveAvailable($order, $stockLines);
        $orderId = $order->id;
        DB::afterCommit(static fn () => WebOrderPlaced::dispatch($orderId));

        return ['order' => $order, 'shortages' => $shortages];
    }
}
