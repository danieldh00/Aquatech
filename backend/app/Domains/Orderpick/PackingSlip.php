<?php

namespace App\Domains\Orderpick;

use App\Domains\Settings\FramedDocument;
use App\Support\LocalDay;

/**
 * The packing slip of one shipment (Dutch, goes in the parcel): delivery address, order number, and per line ordered,
 * shipped earlier, in this parcel and still to come. Never prices. The second and later shipments are called
 * "Vervolglevering": the customer reads no "nalevering" (Melding: TAK-0633). Header and footer come from the layout of the organisation.
 */
final class PackingSlip
{
    /**
     * @param  array<string, mixed>  $shipment  from Shipments::data
     * @param  array<string, int>  $before  pieces per order line shipped before this shipment
     */
    public static function make(FramedDocument $document, PickOrder $order, array $shipment, array $before): string
    {
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();
        $number = is_int($shipment['number']) ? $shipment['number'] : 1;

        $pdf->text($number > 1 ? 'Vervolglevering bij bestelling '.$order->number : 'Pakbon '.$order->number, $left, $top, 18, true, $palette['navy']);
        $top += 30;
        $address = $order->address;
        $addressLines = array_values(array_filter([
            (string) ($address['company'] ?? ''),
            (string) ($address['name'] ?? $order->name),
            trim(($address['street'] ?? '').' '.($address['house_number'] ?? '')),
            trim(($address['postcode'] ?? '').'  '.($address['city'] ?? '')),
            isset($address['country']) && $address['country'] !== 'NL' ? $address['country'] : '',
        ], static fn (string $line): bool => $line !== ''));
        $pdf->text($order->pickup() ? 'Afhalen' : 'Afleveradres', $left, $top, 9, false, $palette['muted']);
        $infoTop = $top;
        $top += 14;
        foreach ($addressLines as $line) {
            $pdf->text($line, $left, $top, 10);
            $top += 13;
        }
        $shippedAt = LocalDay::of(is_string($shipment['shipped_at'] ?? null) ? $shipment['shipped_at'] : null);
        foreach ([['Bestelling', $order->number], ['Besteld op', self::day($order->createdAt->setTimezone('Europe/Amsterdam')->toDateString())], ['Zending', (string) $number], ['Verzonden', self::day($shippedAt)]] as $index => [$label, $value]) {
            $pdf->text($label, 330, $infoTop + $index * 13, 9, false, $palette['muted']);
            $pdf->text($value, $right, $infoTop + $index * 13, 9.5, true, '#1d2733', 'right');
        }
        $top = max($top, $infoTop + 56) + 16;

        $now = [];
        foreach (is_array($shipment['lines'] ?? null) ? $shipment['lines'] : [] as $line) {
            if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                $now[$line['line_id']] = $line['qty'];
            }
        }
        $columns = ['code' => $left + 4, 'name' => $left + 110, 'ordered' => 400.0, 'earlier' => 445.0, 'now' => 490.0, 'later' => $right - 4];
        $nameWidth = 385 - $columns['name'];
        $head = static function () use ($pdf, $palette, $left, $right, $columns, &$top): void {
            $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
            $pdf->text('Code', $columns['code'], $top + 5, 8.5, true, $palette['navy']);
            $pdf->text('Omschrijving', $columns['name'], $top + 5, 8.5, true, $palette['navy']);
            foreach (['ordered' => 'Besteld', 'earlier' => 'Eerder', 'now' => 'Nu', 'later' => 'Volgt'] as $column => $label) {
                $pdf->text($label, $columns[$column], $top + 5, 8.5, true, $palette['navy'], 'right');
            }
            $top += 22;
        };
        $head();
        foreach ($order->lines as $line) {
            $earlier = $before[$line->id] ?? 0;
            $inParcel = $now[$line->id] ?? 0;
            if ($inParcel === 0 && $number > 1) {
                continue;
            }
            $description = $pdf->wrap($line->name.($line->unit !== '' ? ' ('.$line->unit.')' : ''), $nameWidth, 9);
            $rowHeight = count($description) * 11.5 + 5;
            if ($top + $rowHeight > $document->bottom()) {
                $top = $document->newPage();
                $head();
            }
            $pdf->text($line->code, $columns['code'], $top, 9);
            foreach ($description as $index => $entry) {
                $pdf->text($entry, $columns['name'], $top + $index * 11.5, 9);
            }
            $later = max(0, $line->qty - $earlier - $inParcel);
            foreach (['ordered' => $line->qty, 'earlier' => $earlier, 'now' => $inParcel, 'later' => $later] as $column => $value) {
                $pdf->text((string) $value, $columns[$column], $top, 9, $column === 'now', '#1d2733', 'right');
            }
            $top += $rowHeight;
            $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
        }

        return $document->output();
    }

    private static function day(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) === 1 ? (int) $match[3].'-'.(int) $match[2].'-'.$match[1] : '';
    }
}
