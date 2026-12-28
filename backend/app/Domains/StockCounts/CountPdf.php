<?php

namespace App\Domains\StockCounts;

use App\Domains\Settings\FramedDocument;
use App\Domains\Stock\Quantity;

/**
 * A count as PDF (Dutch, internal documents): the statement (summary and per line the expected quantity at the
 * moment of counting, the counted quantity, what was off the shelf for a job or order, the difference and its value) and the blank count form (per location a
 * sheet with article, unit and an empty box; never an expected quantity or a price, so it also works for blind
 * counting on paper). Header and footer come from the layout of the organisation.
 *
 * @phpstan-import-type Line from StockCounts
 */
final class CountPdf
{
    private const array STATUS_NAMES = [StockCount::COUNTING => 'Loopt', StockCount::CLOSED => 'Afgesloten', StockCount::CANCELLED => 'Geannuleerd'];

    /**
     * The statement.
     *
     * @param  list<Line>  $lines
     * @param  array<string, int>  $totals  from StockCounts::totals
     * @param  bool  $withPrices  false leaves out the values, for a user who may not see cost prices
     */
    public static function statement(FramedDocument $document, StockCount $count, array $lines, array $totals, bool $onlyDifferences, bool $withPrices = true): string
    {
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();

        $pdf->text('Telstaat '.$count->number, $left, $top, 18, true, $palette['navy']);
        $top += 28;
        $info = [
            ['Soort', $count->kind === StockCount::YEAR ? 'Jaartelling' : 'Tussentijdse telling'],
            ['Peildatum', self::day($count->reference_date->toDateString())],
            ['Status', self::STATUS_NAMES[$count->status] ?? $count->status],
        ];
        if ($count->status === StockCount::CLOSED && $count->closed_at !== null) {
            $info[] = ['Afgesloten', self::day($count->closed_at->setTimezone('Europe/Amsterdam')->toDateString()).($count->closed_by_name !== '' ? ' door '.$count->closed_by_name : '')];
        }
        $figures = [
            ['Artikelregels', (string) $totals['lines']],
            ['Geteld', (string) $totals['counted']],
            ['Met verschil', (string) $totals['with_difference']],
        ];
        if ($withPrices) {
            $figures[] = ['Voorraadwaarde bij peildatum', self::money($totals['value_before_cents'])];
            $figures[] = ['Waarde van de verschillen', self::money($totals['difference_cents'])];
        }
        if ($totals['no_cost_lines'] > 0) {
            $figures[] = ['Regels met voorraad zonder prijs', (string) $totals['no_cost_lines']];
        }
        $infoY = $top;
        foreach ($info as [$label, $value]) {
            $pdf->text($label, $left, $infoY, 9, false, $palette['muted']);
            $pdf->text($value, $left + 90, $infoY, 9.5, true);
            $infoY += 13;
        }
        $figureY = $top;
        foreach ($figures as [$label, $value]) {
            $pdf->text($label, 300, $figureY, 9, false, $palette['muted']);
            $pdf->text($value, $right, $figureY, 9.5, true, '#1d2733', 'right');
            $figureY += 13;
        }
        $top = max($infoY, $figureY) + 8;
        foreach ($count->note !== '' ? $pdf->wrap($count->note, $right - $left, 9) : [] as $noteLine) {
            $pdf->text($noteLine, $left, $top, 9, false, $palette['muted']);
            $top += 12;
        }
        if ($onlyDifferences) {
            $pdf->text('Alleen regels met een verschil.', $left, $top, 9, false, $palette['muted']);
            $top += 12;
        }
        if (array_filter($lines, static fn (array $line): bool => $line['off_shelf_qty'] !== 0) !== []) {
            $pdf->text('Uit schap: ligt bij een werkorder of order en is nog niet afgeboekt. Dit telt mee als aanwezig.', $left, $top, 9, false, $palette['muted']);
            $top += 12;
        }
        $top += 8;

        $columns = ['name' => $left + 4, 'expected' => 345.0, 'counted' => 390.0, 'off_shelf' => 440.0, 'difference' => 485.0, 'value' => $right - 4];
        $nameWidth = 295 - $columns['name'];
        $labels = ['expected' => 'Verwacht', 'counted' => 'Geteld', 'off_shelf' => 'Uit schap', 'difference' => 'Verschil', ...($withPrices ? ['value' => 'Waarde'] : [])];
        $tableHead = static function () use ($pdf, $palette, $left, $right, $columns, $labels, &$top): void {
            $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
            $pdf->text('Artikel', $columns['name'], $top + 5, 8.5, true, $palette['navy']);
            foreach ($labels as $column => $label) {
                $pdf->text($label, $columns[$column], $top + 5, 8.5, true, $palette['navy'], 'right');
            }
            $top += 22;
        };
        $tableHead();
        $location = null;
        $drawn = 0;
        foreach ($lines as $line) {
            if ($onlyDifferences && ($line['difference'] === null || $line['difference'] === 0)) {
                continue;
            }
            $description = $pdf->wrap($line['name'].' ('.$line['code'].')', $nameWidth, 9);
            $rowHeight = count($description) * 11.5 + 5;
            $newLocation = $line['location'] !== $location;
            if ($top + $rowHeight + ($newLocation ? 20 : 0) > $document->bottom()) {
                $top = $document->newPage();
                $tableHead();
            }
            if ($newLocation) {
                $location = $line['location'];
                $pdf->text($location !== '' ? $location : 'Geen locatie', $columns['name'], $top, 9, true, $palette['navy']);
                $top += 16;
            }
            $expected = $line['expected_at_count'] ?? $line['expected_qty'];
            foreach ($description as $index => $entry) {
                $pdf->text($entry, $columns['name'], $top + $index * 11.5, 9);
            }
            $pdf->text(self::quantity($expected).($line['unit'] !== '' ? ' '.$line['unit'] : ''), $columns['expected'], $top, 9, false, '#1d2733', 'right');
            $counted = $line['counted_qty'] !== null ? self::quantity($line['counted_qty']) : ($line['status'] === StockCountLine::RECOUNT ? 'hertellen' : '—');
            $pdf->text($counted, $columns['counted'], $top, 9, false, '#1d2733', 'right');
            $pdf->text($line['off_shelf_qty'] === 0 ? '' : self::quantity($line['off_shelf_qty']), $columns['off_shelf'], $top, 9, false, '#1d2733', 'right');
            $hasDifference = $line['difference'] !== null && $line['difference'] !== 0;
            $pdf->text($line['difference'] === null ? '' : self::signed($line['difference']), $columns['difference'], $top, 9, $hasDifference, '#1d2733', 'right');
            $pdf->text($hasDifference && $withPrices ? self::money($line['difference_cents']) : '', $columns['value'], $top, 9, false, '#1d2733', 'right');
            $top += $rowHeight;
            $pdf->line($left, $top - 3, $right, $top - 3, $palette['line'], 0.4);
            $drawn++;
        }
        if ($drawn === 0) {
            $pdf->text('Geen regels om te tonen.', $left, $top, 9.5, false, $palette['muted']);
        }

        return $document->output();
    }

    /**
     * The blank form: one sheet (or more) per location. `$location` limits it to one location ('' = no location).
     *
     * @param  list<Line>  $lines
     */
    public static function form(FramedDocument $document, StockCount $count, array $lines, ?string $location): string
    {
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $columns = ['code' => $left + 4, 'name' => $left + 100, 'unit' => 400.0, 'box' => $right - 90];
        $nameWidth = 390 - $columns['name'];

        /** @var array<string, list<array{code: string, name: string, unit: string, ean: string}>> $groups */
        $groups = [];
        foreach ($lines as $line) {
            if ($location !== null && $line['location'] !== $location) {
                continue;
            }
            $groups[$line['location']][] = ['code' => $line['code'], 'name' => $line['name'], 'unit' => $line['unit'], 'ean' => $line['ean']];
        }
        if ($groups === []) {
            $top = $document->newPage();
            $pdf->text('Telformulier '.$count->number, $left, $top, 18, true, $palette['navy']);
            $pdf->text('Geen artikelen op deze locatie.', $left, $top + 30, 10, false, $palette['muted']);

            return $document->output();
        }
        foreach ($groups as $groupLocation => $groupLines) {
            $top = $document->newPage();
            $heading = static function () use ($pdf, $palette, $count, $left, $right, $columns, $groupLocation, &$top): void {
                $pdf->text('Telformulier '.$count->number, $left, $top, 11, true, $palette['navy']);
                $pdf->text('Peildatum '.self::day($count->reference_date->toDateString()), $right, $top + 2, 9, false, $palette['muted'], 'right');
                $top += 22;
                $pdf->text((string) $groupLocation !== '' ? (string) $groupLocation : 'Geen locatie', $left, $top, 20, true, $palette['navy']);
                $top += 32;
                $pdf->rect($left, $top, $right - $left, 18, fill: $palette['greenSoft']);
                foreach (['code' => 'Code', 'name' => 'Omschrijving', 'unit' => 'Eenheid', 'box' => 'Geteld'] as $column => $label) {
                    $pdf->text($label, $columns[$column], $top + 5, 8.5, true, $palette['navy']);
                }
                $top += 24;
            };
            $heading();
            foreach ($groupLines as $line) {
                $description = $pdf->wrap($line['name'].($line['ean'] !== '' ? '  ('.$line['ean'].')' : ''), $nameWidth, 9);
                $rowHeight = max(count($description) * 11.5, 14) + 12;
                if ($top + $rowHeight > $document->bottom()) {
                    $top = $document->newPage();
                    $heading();
                }
                $pdf->text($line['code'], $columns['code'], $top, 9);
                foreach ($description as $index => $entry) {
                    $pdf->text($entry, $columns['name'], $top + $index * 11.5, 9);
                }
                $pdf->text($line['unit'], $columns['unit'], $top, 9);
                $pdf->rect($columns['box'], $top - 3, $right - $columns['box'], $rowHeight - 8, stroke: $palette['navy'], lineWidth: 0.6);
                $top += $rowHeight;
                $pdf->line($left, $top - 4, $columns['box'] - 6, $top - 4, $palette['line'], 0.4);
            }
        }

        return $document->output();
    }

    /** A date as day-month-year ("5-3-2026"). */
    public static function day(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) === 1 ? (int) $match[3].'-'.(int) $match[2].'-'.$match[1] : '';
    }

    /** Cents as euros in Dutch notation ("€ 12,50", "-€ 3,00"). */
    public static function money(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'€ '.number_format(abs($cents) / 100, 2, ',', '.');
    }

    /** A quantity in Dutch notation with at most three decimals ("2,5"). */
    public static function quantity(int $units): string
    {
        $text = rtrim(rtrim(number_format($units / Quantity::SCALE, 3, ',', ''), '0'), ',');

        return $text === '' ? '0' : $text;
    }

    /** A difference with sign ("+3", "-2,5"). */
    public static function signed(int $units): string
    {
        return ($units > 0 ? '+' : '').self::quantity($units);
    }
}
