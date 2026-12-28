<?php

namespace App\Domains\StockCounts;

use App\Domains\Stock\Quantity;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * The count report: the lines with difference and value, the totals and the log of every input of the counters.
 * Served as JSON and as an Excel file (sheets Samenvatting, Regels and Ingaven).
 *
 * @phpstan-import-type Line from StockCounts
 *
 * @phpstan-type Entry array{line_id: string, code: string, location: string, quantity: string, counted_at: string, counted_by: string}
 */
final class CountReport
{
    public function __construct(private readonly StockCounts $counts, private readonly XlsxWriter $writer) {}

    /**
     * @return array{lines: list<Line>, totals: array<string, int>, entries: list<Entry>}
     */
    public function build(StockCount $count): array
    {
        $lines = $this->counts->compute($count, $count->lines()->orderBy('location')->orderBy('code')->get());
        $byId = [];
        foreach ($lines as $line) {
            $byId[$line['id']] = $line;
        }
        $entries = [];
        foreach (StockCountEntry::query()->where('count_id', $count->id)->orderBy('counted_at')->orderBy('id')->get() as $entry) {
            $line = $byId[$entry->line_id] ?? null;
            $entries[] = [
                'line_id' => $entry->line_id,
                'code' => $line['code'] ?? '',
                'location' => $line['location'] ?? '',
                'quantity' => Quantity::format(Quantity::parse($entry->quantity)),
                'counted_at' => $entry->counted_at->toIso8601String(),
                'counted_by' => $entry->user_name,
            ];
        }

        return ['lines' => $lines, 'totals' => $this->counts->totals($lines), 'entries' => $entries];
    }

    /** The Excel file of a report. */
    public function workbook(StockCount $count, ?User $viewer = null): string
    {
        $report = $this->build($count);
        $totals = $report['totals'];
        $euro = static fn (int $cents): float => $cents / 100;
        $quantity = static fn (?int $units): ?float => $units === null ? null : $units / Quantity::SCALE;

        return $this->writer->build(SensitiveData::sheets([
            ['name' => 'Samenvatting', 'header' => ['Onderdeel', 'Waarde'], 'rows' => [
                ['Telling', $count->number],
                ['Soort', $count->kind === StockCount::YEAR ? 'Jaartelling' : 'Tussentijdse telling'],
                ['Status', $count->status],
                ['Peildatum', CountPdf::day($count->reference_date->toDateString())],
                ['Artikelregels', $totals['lines']],
                ['Geteld', $totals['counted']],
                ['Nog open', $totals['open']],
                ['Met verschil', $totals['with_difference']],
                ['Voorraadwaarde bij peildatum', $euro($totals['value_before_cents'])],
                ['Waarde van de verschillen', $euro($totals['difference_cents'])],
                ['Regels met voorraad zonder prijs', $totals['no_cost_lines']],
            ]],
            ['name' => 'Regels', 'header' => ['Locatie', 'Artikelcode', 'Omschrijving', 'Eenheid', 'Verwacht op telmoment', 'Geteld', 'Uit schap, nog niet geboekt', 'Verschil', 'Prijs per eenheid', 'Waarde verschil', 'Status', 'Geteld door', 'Uit schap bij'],
                'rows' => array_map(static fn (array $line): array => [
                    $line['location'], $line['code'], $line['name'], $line['unit'],
                    $quantity($line['expected_at_count'] ?? $line['expected_qty']), $quantity($line['counted_qty']), $quantity($line['off_shelf_qty']), $quantity($line['difference']),
                    $line['unit_cost_cents'] === null ? null : $line['unit_cost_cents'] / 100, $euro($line['difference_cents']), $line['status'], $line['counted_by'],
                    implode(', ', array_map(static fn (array $goods): string => ($goods['type'] === OffShelf::JOB ? 'werkorder ' : 'order ').$goods['number'].': '.CountPdf::quantity($goods['quantity']), $line['off_shelf'])),
                ], $report['lines'])],
            ['name' => 'Ingaven', 'header' => ['Locatie', 'Artikelcode', 'Aantal', 'Tijdstip', 'Teller'],
                'rows' => array_map(static fn (array $entry): array => [$entry['location'], $entry['code'], (float) $entry['quantity'], $entry['counted_at'], $entry['counted_by']], $report['entries'])],
        ], [
            SensitiveData::PURCHASE => ['Voorraadwaarde bij peildatum', 'Waarde van de verschillen', 'Prijs per eenheid', 'Waarde verschil'],
        ], $viewer));
    }
}
