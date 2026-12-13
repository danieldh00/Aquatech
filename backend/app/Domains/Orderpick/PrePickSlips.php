<?php

namespace App\Domains\Orderpick;

use App\Domains\Settings\FramedDocument;

/**
 * The packing slips of several orders in one PDF, printed before picking (Te picken): per order the delivery address,
 * order number and the open lines in warehouse order with location, article and the pieces that can go now. Never
 * prices. Every order starts on a new page.
 */
final class PrePickSlips
{
    /**
     * @param  list<array{order: PickOrder, lines: list<array<mixed>>}>  $entries  the order and its open lines (from Picking::detail)
     */
    public static function make(FramedDocument $document, array $entries): string
    {
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();

        foreach ($entries as $entry) {
            $order = $entry['order'];
            $top = $document->newPage();
            $pdf->text('Pakbon '.$order->number, $left, $top, 18, true, $palette['navy']);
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
            $day = $order->createdAt->setTimezone('Europe/Amsterdam');
            foreach ([['Bestelling', $order->number], ['Besteld op', $day->format('j-n-Y')]] as $index => [$label, $value]) {
                $pdf->text($label, 330, $infoTop + $index * 13, 9, false, $palette['muted']);
                $pdf->text($value, $right, $infoTop + $index * 13, 9.5, true, '#1d2733', 'right');
            }
            $top = max($top, $infoTop + 30) + 16;

            $columns = ['location' => $left + 4, 'name' => $left + 80, 'ordered' => 430.0, 'now' => $right - 4];
            $nameWidth = 410 - $columns['name'];
            $head = static function () use ($pdf, $palette, $left, $right, $columns, &$top): void {
                $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
                $pdf->text('Locatie', $columns['location'], $top + 5, 8.5, true, $palette['navy']);
                $pdf->text('Artikel', $columns['name'], $top + 5, 8.5, true, $palette['navy']);
                $pdf->text('Besteld', $columns['ordered'], $top + 5, 8.5, true, $palette['navy'], 'right');
                $pdf->text('Nu', $columns['now'], $top + 5, 8.5, true, $palette['navy'], 'right');
                $top += 22;
            };
            $head();
            foreach ($entry['lines'] as $line) {
                $name = is_string($line['name'] ?? null) ? $line['name'] : '';
                $unit = is_string($line['unit'] ?? null) ? $line['unit'] : '';
                $code = is_string($line['code'] ?? null) ? $line['code'] : '';
                $location = is_string($line['location'] ?? null) ? $line['location'] : '';
                $description = $pdf->wrap($name.($unit !== '' ? ' ('.$unit.')' : '').' · '.$code, $nameWidth, 9);
                $rowHeight = count($description) * 11.5 + 5;
                if ($top + $rowHeight > $document->bottom()) {
                    $top = $document->newPage();
                    $head();
                }
                $pdf->text($location, $columns['location'], $top, 9, true);
                foreach ($description as $index => $text) {
                    $pdf->text($text, $columns['name'], $top + $index * 11.5, 9);
                }
                $ordered = is_int($line['ordered']) ? $line['ordered'] : 0;
                $ready = is_int($line['ready']) ? $line['ready'] : 0;
                $pdf->text((string) $ordered, $columns['ordered'], $top, 9, false, '#1d2733', 'right');
                $pdf->text((string) $ready, $columns['now'], $top, 9, true, '#1d2733', 'right');
                $top += $rowHeight;
                $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
            }
        }

        return $document->output();
    }
}
