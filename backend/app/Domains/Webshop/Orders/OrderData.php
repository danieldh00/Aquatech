<?php

namespace App\Domains\Webshop\Orders;

/**
 * The JSON shape of a webshop order. Never the guest token hash.
 */
final class OrderData
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(WebOrder $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'customer_id' => $order->customer_id,
            'customer_group' => $order->customer_group,
            'status' => $order->status,
            'payment_method' => $order->payment_method,
            'pay_status' => $order->pay_status,
            'name' => $order->name,
            'email' => $order->email,
            'shipping_method' => $order->shipping_method,
            'total_incl_cents' => $order->total_incl_cents,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'source' => $order->source,
            'bank_transfer' => $order->bank_transfer,
        ];
    }

    /**
     * @param  iterable<WebOrderLine>  $lines
     * @return array<string, mixed>
     */
    public static function full(WebOrder $order, iterable $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [
                'id' => $line->id,
                'position' => $line->position,
                'article_id' => $line->article_id,
                'code' => $line->code,
                'base_code' => $line->base_code,
                'name' => $line->name,
                'unit' => $line->unit,
                'qty' => $line->qty,
                'stock_per' => $line->stock_per,
                'vat_rate' => $line->vat_rate,
                'unit_excl_cents' => $line->unit_excl_cents,
                'unit_incl_cents' => $line->unit_incl_cents,
                'line_excl_cents' => $line->line_excl_cents,
                'line_incl_cents' => $line->line_incl_cents,
            ];
        }

        return [
            ...self::summary($order),
            'wholesale' => $order->wholesale,
            'guest' => $order->guest_token_hash !== null,
            'phone' => $order->phone,
            'address' => $order->address,
            'billing_address' => $order->billing_address,
            'shipping_excl_cents' => $order->shipping_excl_cents,
            'shipping_vat_cents' => $order->shipping_vat_cents,
            'prices_excl' => $order->prices_excl,
            'excl_cents' => $order->excl_cents,
            'vat_cents' => $order->vat_cents,
            'note' => $order->note,
            // The indicative delivery time shown at checkout (old data.shipping.eta), or null.
            'eta' => ($order->getAttributes()['eta'] ?? null) === null ? null : $order->eta,
            // VAT shifted to the buyer (ADR 0092): the approved number and the VIES evidence of the moment of ordering.
            'vat_shifted' => $order->vat_shifted,
            'vat_number' => $order->vat_number,
            'vat_check' => $order->vat_check,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'allow_partial' => $order->allow_partial,
            // How long the order holds its stock (online: 30 minutes while unpaid; on account: the days of the payment options).
            'reserved_until' => ($order->getAttributes()['reserved_until'] ?? null) === null ? null : $order->reserved_until?->toIso8601String(),
            'stock_hold_until' => ($order->getAttributes()['stock_hold_until'] ?? null) === null ? null : $order->stock_hold_until?->toIso8601String(),
            'reservation_released_at' => ($order->getAttributes()['reservation_released_at'] ?? null) === null ? null : $order->reservation_released_at?->toIso8601String(),
            'dropshipping' => self::dropshipping($order),
            // Made from an accepted quote (ADR 0129); read raw, so a reader that selected fewer columns still works.
            'quote_id' => $order->getAttributes()['quote_id'] ?? null,
            'lines' => $rows,
        ];
    }

    /**
     * Dropshipping (ADR 0093): the address for the proof of delivery and the customer's own packing slip (without the
     * PDF), or null for an ordinary order.
     *
     * @return array{proof_email: string|null, slip: array{name: string, pages: int, uploaded_at: string|null, printed_at: string|null}|null}|null
     */
    private static function dropshipping(WebOrder $order): ?array
    {
        if (! $order->dropshipping) {
            return null;
        }
        if (! $order->relationLoaded('slip')) {
            $order->setRelation('slip', WebOrderSlip::query()->select(WebOrderSlip::COLUMNS)->where('web_order_id', $order->id)->first());
        }
        $slip = $order->slip;

        return [
            'proof_email' => $order->dropship_proof_email,
            'slip' => $slip === null ? null : [
                'name' => $slip->name, 'pages' => $slip->pages,
                'uploaded_at' => $slip->created_at?->toIso8601String(), 'printed_at' => $slip->printed_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * An order with its lines, or null when unknown in this tenant.
     */
    public static function find(string $id): ?WebOrder
    {
        return WebOrder::query()
            ->select([...WebOrder::COLUMNS, 'tenant_id', 'guest_token_hash'])
            ->with(['lines' => fn ($query) => $query->select(WebOrderLine::COLUMNS)])
            ->find($id);
    }
}
