<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Support\Facades\DB;

/**
 * What a change by staff would do to an order, without doing it (Melding: TAK-0544). The change runs for real in a
 * transaction that is always rolled back, so the shown prices and total can never differ from what saving gives. Everything
 * the editor starts outside the database (mails, invoices) waits for the commit, which never comes.
 *
 * @phpstan-import-type Op from OrderEditor
 * @phpstan-import-type Actor from OrderEditor
 *
 * @phpstan-type PreviewLine array{id: string, new: bool, code: string, name: string, qty: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int}
 */
final class OrderChangePreview
{
    public function __construct(private readonly OrderEditor $editor) {}

    /**
     * @param  list<Op>  $ops
     * @param  Actor  $actor
     * @return array{prices_excl: bool, total_before_cents: int, total_after_cents: int, shipping_excl_cents: int, lines: list<PreviewLine>}
     *
     * @throws OrderRefused
     */
    public function of(string $orderId, array $ops, array $actor): array
    {
        DB::beginTransaction();
        try {
            $before = WebOrder::query()->select(['id', 'total_incl_cents'])->find($orderId)->total_incl_cents ?? 0;
            $known = WebOrderLine::query()->where('web_order_id', $orderId)->pluck('id')->all();
            $order = $this->editor->change($orderId, $ops, $actor);
            $lines = [];
            foreach (WebOrderLine::query()->select(WebOrderLine::COLUMNS)->where('web_order_id', $orderId)->orderBy('position')->get() as $line) {
                $lines[] = [
                    'id' => $line->id, 'new' => ! in_array($line->id, $known, true), 'code' => $line->code, 'name' => $line->name, 'qty' => $line->qty,
                    'unit_excl_cents' => $line->unit_excl_cents, 'unit_incl_cents' => $line->unit_incl_cents,
                    'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents,
                ];
            }

            return [
                'prices_excl' => $order->prices_excl, 'total_before_cents' => $before, 'total_after_cents' => $order->total_incl_cents,
                'shipping_excl_cents' => $order->shipping_excl_cents, 'lines' => $lines,
            ];
        } finally {
            DB::rollBack();
        }
    }
}
