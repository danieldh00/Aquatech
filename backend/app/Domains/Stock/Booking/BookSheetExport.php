<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Stock\Quantity;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * The Excel file of "Voorraad boeken" (Melding: TAK-0322): exactly the listed articles, with Aantal empty to fill in
 * and the columns that `BookSheet` reads back. The same file is the import. Waarde = stock on hand at the purchase price.
 * Omschrijving is the article's own name; the name of its article group is in the last column (Melding: TAK-0369).
 *
 * @phpstan-import-type BookLine from BookArticles
 */
final class BookSheetExport
{
    /** Behind the heading of a figure that the import does not read (Melding: TAK-0679). */
    private const string INFO = ' (alleen info)';

    public const array HEADER = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Op voorraad'.self::INFO, 'Aantal', 'Inkoopprijs', 'Transportkosten per eenheid', 'Kostprijs'.self::INFO, 'Waarde'.self::INFO, 'Fabrikantcode', 'Minimum voorraad', 'Maximum voorraad', 'Bestellen per', 'Leverancier', 'Hoofdproduct'];

    /** Hoofdproduct is only there to filter on, so a long name does not widen the sheet. */
    private const int GROUP_WIDTH = 20;

    public function __construct(private readonly XlsxWriter $writer) {}

    /**
     * @param  list<BookLine>  $lines
     */
    public function build(array $lines, ?User $viewer = null): string
    {
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [
                $line['code'],
                $line['name'],
                $line['unit'],
                (float) Quantity::format($line['on_hand']),
                null,
                self::euro($line['cost_price_cents']),
                $line['freight_unit'] === null ? self::euro($line['transport_cost_cents']) : round($line['freight_unit'] / 10000, 4),
                self::euro($line['landed_cents']),
                $line['cost_price_cents'] === null ? null : round(intdiv($line['on_hand'] * $line['cost_price_cents'], Quantity::SCALE) / 100, 2),
                $line['manufacturer_code'] === '' ? null : $line['manufacturer_code'],
                $line['min_qty'] === 0 ? null : (float) Quantity::format($line['min_qty']),
                $line['max_qty'] === null ? null : (float) Quantity::format($line['max_qty']),
                $line['order_qty'],
                $line['supplier'] === '' ? null : $line['supplier'],
                $line['group_name'] === '' ? null : $line['group_name'],
            ];
        }

        return $this->writer->build(SensitiveData::sheets([['name' => 'Voorraad boeken', 'header' => self::HEADER, 'rows' => $rows]], [
            SensitiveData::PURCHASE => ['Inkoopprijs', 'Transportkosten per eenheid', 'Kostprijs'.self::INFO, 'Waarde'.self::INFO],
        ], $viewer), ['Hoofdproduct' => self::GROUP_WIDTH]);
    }

    private static function euro(?int $cents): ?float
    {
        return $cents === null ? null : round($cents / 100, 2);
    }
}
