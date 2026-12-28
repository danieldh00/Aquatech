<?php

namespace App\Domains\Stock;

use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use Carbon\CarbonImmutable;

/**
 * The Excel file of a stock count (the export of the voorraadlijst with the columns Geteld aantal, Inkoopprijs,
 * Inkoopdatum and Opmerking telling filled in) as the rows of `CountImport`. Columns are found by their heading,
 * in any order; other columns are ignored.
 *
 * @phpstan-import-type ImportRow from CountImport
 */
final class CountSheet
{
    /** Heading (letters and digits only, lower case) => field. */
    private const array HEADINGS = [
        'artikelcode' => 'code', 'code' => 'code',
        'geteldaantal' => 'counted', 'geteld' => 'counted',
        'voorraadnu' => 'expected', 'opvoorraad' => 'expected',
        'inkoopprijs' => 'cost_price', 'inkoopprijspereenheid' => 'cost_price', 'inkoopprijspereenheidexclbtw' => 'cost_price',
        'inkoopdatum' => 'date',
        'opmerkingtelling' => 'note', 'opmerking' => 'note',
    ];

    public function __construct(private readonly XlsxReader $reader) {}

    /**
     * @return list<ImportRow>
     *
     * @throws SpreadsheetException when the file cannot be read or has no code or count column
     */
    public function rows(string $bytes, ?User $viewer = null): array
    {
        $table = $this->reader->read($bytes, CountImport::MAX_ROWS);
        SensitiveData::refuseMoneyColumns($table['headers'], $viewer);
        $columns = [];
        foreach ($table['headers'] as $index => $heading) {
            $field = self::HEADINGS[self::key($heading)] ?? null;
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $index;
            }
        }
        $missing = array_filter(['code' => 'Artikelcode', 'counted' => 'Geteld aantal'], static fn (string $label, string $field): bool => ! isset($columns[$field]), ARRAY_FILTER_USE_BOTH);
        if ($missing !== []) {
            throw new SpreadsheetException(StockText::get('import_missing_columns', ['columns' => implode(', ', $missing)]));
        }
        if (count($table['rows']) > CountImport::MAX_ROWS) {
            throw new SpreadsheetException(StockText::get('import_too_many', ['max' => CountImport::MAX_ROWS]));
        }
        $rows = [];
        foreach ($table['rows'] as $row) {
            $cell = static fn (string $field): string => isset($columns[$field]) ? trim($row['cells'][$columns[$field]] ?? '') : '';
            $rows[] = ['code' => $cell('code'), 'counted' => self::plain($cell('counted')), 'expected' => $cell('expected'), 'cost_price' => self::plain($cell('cost_price')), 'date' => self::dateText($cell('date')), 'note' => $cell('note')];
        }

        return $rows;
    }

    /** An Excel date cell comes out as a serial number (days since 30-12-1899); turn it into jjjj-mm-dd. */
    private static function dateText(string $text): string
    {
        if (preg_match('/^(\d{5})(?:\.\d+)?$/', $text, $match) !== 1 || (int) $match[1] < 20000) {
            return $text;
        }

        return CarbonImmutable::parse('1899-12-30')->addDays((int) $match[1])->toDateString();
    }

    /** The outcome of a formula ("3.33333333333333") is rounded to the four decimals a count keeps; other text stays. */
    public static function plain(string $text): string
    {
        if (preg_match('/^-?\d+\.\d{5,}$/', $text) !== 1) {
            return $text;
        }

        return rtrim(rtrim(number_format((float) $text, 4, '.', ''), '0'), '.');
    }

    public static function key(string $heading): string
    {
        $plain = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $heading);

        return (string) preg_replace('/[^a-z0-9]/', '', is_string($plain) ? $plain : mb_strtolower($heading));
    }
}
