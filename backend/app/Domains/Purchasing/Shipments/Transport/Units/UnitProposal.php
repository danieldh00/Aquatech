<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

use App\Domains\Articles\Article;
use App\Domains\Articles\ShippingSpecs;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\Shipments\ShipmentOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\SalesShipments\SalesShipment;

/**
 * A proposal of shipment units from the lines behind a transport order (Melding: TAK-0035): the sales order of a
 * sales shipment, or what is still to come of the purchase orders of a purchase shipment. Every piece with known
 * measures becomes a collo; a smaller roll goes inside a bigger roll when it fits through the hole; pieces without
 * measures are added up in one collo with only a weight. The user adjusts the result; nothing is saved here.
 *
 * @phpstan-import-type Unit from ShipmentUnits
 */
final class UnitProposal
{
    /** Pieces at most that are laid out one by one (more pieces of the same article stay one row). */
    private const int MAX_PIECES = 200;

    /**
     * @param  array<string, int>|null  $quantities  sales order only: the pieces per order line id that go in this shipment (TAK-0042); a line that is left out or 0 is skipped. Null = every line, as ordered.
     * @return array{units: list<Unit>, missing: list<string>}
     */
    public function for(TransportOrder $order, ?array $quantities = null): array
    {
        $lines = $this->lines($order, $quantities);
        $articles = Article::query()->with(['packagings', 'articleGroup'])->whereIn('id', array_unique(array_column($lines, 'article_id')))->get()->keyBy('id');

        $pieces = [];
        $missing = [];
        $looseWeight = 0;
        $looseNames = [];
        foreach ($lines as $line) {
            $article = $articles->get($line['article_id']);
            if (! $article instanceof Article) {
                continue;
            }
            $spec = ShippingSpecs::resolve($article, $line['packaging_code']);
            $box = $spec === null ? null : ShippingSpecs::box($spec);
            if ($spec === null || $box === null) {
                if ($spec !== null && $spec['weight_grams'] !== null) {
                    $looseWeight += $spec['weight_grams'] * $line['quantity'];
                    $looseNames[] = $line['quantity'].' x '.$article->name;
                } else {
                    $missing[] = $article->code.' '.$article->name;
                }

                continue;
            }
            $pieces[] = [
                'name' => $article->name,
                'quantity' => $line['quantity'],
                'roll' => $spec['shape'] === ShippingSpecs::ROLL,
                'outer' => $spec['outer_diameter_mm'],
                'inner' => $spec['inner_diameter_mm'],
                'box' => $box,
                'weight' => $spec['weight_grams'],
            ];
        }

        // Keep room for the loose-weight collo, so its weight is never cut off by the maximum.
        $units = array_slice($this->nestRolls($pieces), 0, ShipmentUnits::MAX_UNITS - ($looseWeight > 0 ? 1 : 0));
        if ($looseWeight > 0) {
            $units[] = ['kind' => ShipmentUnits::COLLO, 'quantity' => 1, 'length_mm' => null, 'width_mm' => null, 'height_mm' => null,
                'weight_grams' => min($looseWeight, ShipmentUnits::MAX_GRAMS), 'contents' => mb_substr(implode(', ', $looseNames).' (maten onbekend)', 0, 200), 'parts' => []];
        }

        return ['units' => $units, 'missing' => array_values(array_unique($missing))];
    }

    /**
     * Lays the pieces out as colli: a roll that fits through the hole of a bigger roll (and is not higher) goes inside
     * it and adds its weight (one roll per hole). Equal colli are counted together.
     *
     * @param  list<array{name: string, quantity: int, roll: bool, outer: int|null, inner: int|null, box: array{0: int, 1: int, 2: int}, weight: int|null}>  $pieces
     * @return list<Unit>
     */
    private function nestRolls(array $pieces): array
    {
        $single = [];
        foreach ($pieces as $piece) {
            $count = $piece['roll'] ? min($piece['quantity'], self::MAX_PIECES) : 1;
            for ($i = 0; $i < $count; $i++) {
                $single[] = [...$piece, 'quantity' => $piece['roll'] ? 1 : $piece['quantity']];
            }
        }
        // Biggest rolls first, so each smaller roll looks for a host among the bigger ones.
        usort($single, static fn (array $left, array $right): int => ($right['outer'] ?? 0) <=> ($left['outer'] ?? 0));
        $inside = [];
        $weights = array_column($single, 'weight');
        $nested = [];
        foreach ($single as $index => $piece) {
            if (! $piece['roll'] || $piece['outer'] === null) {
                continue;
            }
            foreach ($single as $hostIndex => $host) {
                if ($hostIndex >= $index || ! $host['roll'] || $host['inner'] === null || isset($inside[$hostIndex]) || isset($nested[$hostIndex])) {
                    continue;
                }
                if ($piece['outer'] < $host['inner'] && $piece['box'][2] <= $host['box'][2]) {
                    $inside[$hostIndex] = $piece['name'];
                    $weights[$hostIndex] = $weights[$hostIndex] === null || $piece['weight'] === null ? null : $weights[$hostIndex] + $piece['weight'];
                    $nested[$index] = true;
                    break;
                }
            }
        }

        $grouped = [];
        foreach ($single as $index => $piece) {
            if (isset($nested[$index])) {
                continue;
            }
            $weight = $weights[$index];
            $contents = $piece['name'].(isset($inside[$index]) ? ' met '.$inside[$index].' erin' : '');
            $key = $contents.'|'.implode('x', $piece['box']).'|'.($weight ?? '');
            if (isset($grouped[$key])) {
                $grouped[$key]['quantity'] = min(ShipmentUnits::MAX_QUANTITY, $grouped[$key]['quantity'] + $piece['quantity']);

                continue;
            }
            $grouped[$key] = ['kind' => ShipmentUnits::COLLO, 'quantity' => min(ShipmentUnits::MAX_QUANTITY, $piece['quantity']), 'length_mm' => $piece['box'][0], 'width_mm' => $piece['box'][1],
                'height_mm' => $piece['box'][2], 'weight_grams' => $weight, 'contents' => mb_substr($contents, 0, 200), 'parts' => []];
        }

        return array_values($grouped);
    }

    /**
     * The lines behind a transport order: article, packaging (cart code after `@`) and a whole number of pieces.
     *
     * @param  array<string, int>|null  $quantities
     * @return list<array{article_id: string, packaging_code: string|null, quantity: int}>
     */
    private function lines(TransportOrder $order, ?array $quantities = null): array
    {
        $lines = [];
        if ($order->sales_shipment_id !== null) {
            $webOrderId = SalesShipment::query()->whereKey($order->sales_shipment_id)->value('web_order_id');
            if (! is_string($webOrderId)) {
                return [];
            }
            foreach (WebOrderLine::query()->where('web_order_id', $webOrderId)->whereNotNull('article_id')->orderBy('position')->get(['id', 'article_id', 'code', 'qty']) as $line) {
                $quantity = $quantities === null ? max(1, $line->qty) : min($line->qty, $quantities[$line->id] ?? 0);
                if ($quantity < 1) {
                    continue;
                }
                $at = strpos($line->code, '@');
                $lines[] = ['article_id' => (string) $line->article_id, 'packaging_code' => $at === false ? null : substr($line->code, $at + 1), 'quantity' => $quantity];
            }

            return $lines;
        }
        if ($order->shipment_id === null) {
            return [];
        }
        $orderIds = ShipmentOrder::query()->where('shipment_id', $order->shipment_id)->pluck('order_id')->all();
        foreach (PurchaseOrderLine::query()->whereIn('order_id', $orderIds)->orderBy('position')->get(['article_id', 'quantity', 'received_quantity']) as $line) {
            $open = (int) ceil((float) $line->quantity - (float) $line->received_quantity);
            if ($open > 0) {
                $lines[] = ['article_id' => $line->article_id, 'packaging_code' => null, 'quantity' => $open];
            }
        }

        return $lines;
    }
}
