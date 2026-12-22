<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Stock\CountSheet;
use App\Domains\Stock\StockText;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;

/**
 * The filled-in Excel file of "Voorraad boeken" (Melding: TAK-0322) as the rows of `BulkBooking`. Columns are found by
 * their heading, in any order; other columns (Omschrijving, Op voorraad, Kostprijs, Waarde, ...) are ignored.
 *
 * @phpstan-import-type BookRow from BulkBooking
 */
final class BookSheet
{
    /** Heading (letters and digits only, lower case) => field. */
    private const array HEADINGS = [
        'artikelcode' => 'code', 'code' => 'code',
        'aantal' => 'quantity', 'aantaltebocken' => 'quantity',
        'inkoopprijs' => 'cost_price', 'inkoopprijspereenheid' => 'cost_price', 'inkoopprijspereenheidexclbtw' => 'cost_price',
        'fabrikantcode' => 'manufacturer_code',
        'minimumvoorraad' => 'min_qty', 'minimum' => 'min_qty',
        'maximumvoorraad' => 'max_qty', 'maximum' => 'max_qty', 'bestellentot' => 'max_qty',
        'bestellenper' => 'order_qty',
        'leverancier' => 'supplier',
    ];

    public function __construct(private readonly XlsxReader $reader) {}

    /**
     * @return list<BookRow>
     *
     * @throws SpreadsheetException when the file cannot be read or has no code column
     */
    public function rows(string $bytes, ?User $viewer = null): array
    {
        $table = $this->reader->read($bytes);
        SensitiveData::refuseMoneyColumns($table['headers'], $viewer);
        $columns = [];
        foreach ($table['headers'] as $index => $heading) {
            $field = self::HEADINGS[CountSheet::key($heading)] ?? null;
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $index;
            }
        }
        if (! isset($columns['code']) || count($columns) < 2) {
            throw new SpreadsheetException(StockText::get('import_missing_columns', ['columns' => 'Artikelcode, Aantal']));
        }
        if (count($table['rows']) > BulkBooking::MAX_ROWS) {
            throw new SpreadsheetException(StockText::get('import_too_many', ['max' => BulkBooking::MAX_ROWS]));
        }
        $rows = [];
        foreach ($table['rows'] as $row) {
            $cell = static fn (string $field): string => isset($columns[$field]) ? self::plain(trim($row['cells'][$columns[$field]] ?? '')) : '';
            $rows[] = [
                'code' => $cell('code'),
                'quantity' => $cell('quantity'),
                'cost_price' => $cell('cost_price'),
                'manufacturer_code' => isset($columns['manufacturer_code']) ? trim($row['cells'][$columns['manufacturer_code']] ?? '') : '',
                'min_qty' => $cell('min_qty'),
                'max_qty' => $cell('max_qty'),
                'order_qty' => $cell('order_qty'),
                'supplier' => isset($columns['supplier']) ? trim($row['cells'][$columns['supplier']] ?? '') : '',
            ];
        }

        return $rows;
    }

    /** A number Excel stored with float noise ("1.1200000000000001") is rounded to four decimals; other text stays. */
    private static function plain(string $text): string
    {
        if (preg_match('/^-?\d+\.\d{5,}$/', $text) !== 1) {
            return $text;
        }

        return rtrim(rtrim(number_format((float) $text, 4, '.', ''), '0'), '.');
    }
}
