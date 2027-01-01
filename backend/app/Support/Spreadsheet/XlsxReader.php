<?php

namespace App\Support\Spreadsheet;

use SimpleXMLElement;

/**
 * Reads the first sheet of an .xlsx file into a table of plain text, with PHP's own XML and zlib support (no
 * library). The file comes from an upload, so it is read strictly: no DOCTYPE or entities, limits on size, rows and
 * columns, formulas are never evaluated (the cached value is read), and everything comes out as text.
 */
final class XlsxReader
{
    public const int MAX_ROWS = 1000;

    /** Wide enough for the specification sheet: a category can have 150 attributes. */
    public const int MAX_COLUMNS = 200;

    /** What Excel itself allows in one cell; the importers check the length per field. */
    private const int MAX_CELL_LENGTH = 32767;

    /** Excel calculates with fifteen digits; what it stores after that is noise. */
    private const int NUMBER_DIGITS = 15;

    private const string NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * The header row and the following non-empty rows; `line` is the Excel row number. `numbers` lists per line the columns
     * that Excel stored as a number: their text always has a decimal point ("1.125"), unlike a number typed as text.
     * `dates` lists the ones of those that show as a date or time: the text is then the day number of Excel.
     *
     * @param  int  $maxRows  rows after the header; more is refused
     * @return array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>, numbers: array<int, list<int>>, dates: array<int, list<int>>}
     */
    public function read(string $bytes, int $maxRows = self::MAX_ROWS): array
    {
        if (! str_starts_with($bytes, "PK\x03\x04")) {
            throw new SpreadsheetException('Dit is geen Excel-bestand (.xlsx). Sla het bestand op als Excel-werkmap.');
        }
        $zip = new ZipReader($bytes);

        $sheetXml = $zip->read($this->firstSheetPath($zip));
        if ($sheetXml === null) {
            throw new SpreadsheetException('Het werkblad kon niet worden gevonden in het bestand.');
        }
        $sharedXml = $zip->read('xl/sharedStrings.xml');
        $shared = $sharedXml === null ? [] : $this->sharedStrings($sharedXml);

        $dateStyles = $this->dateStyles($zip->read('xl/styles.xml'));

        $table = [];
        $numbers = [];
        $dates = [];
        $sheet = $this->xml($sheetXml);
        $sheet->registerXPathNamespace('m', self::NS);
        $rows = $sheet->xpath('//m:sheetData/m:row') ?: [];
        $line = 0;
        foreach ($rows as $row) {
            $line = (int) ($row['r'] ?? $line + 1);
            if (count($table) > $maxRows) {
                throw new SpreadsheetException('Hoogstens '.$maxRows.' regels per keer; splits het bestand.');
            }
            $table[] = ['line' => $line, 'cells' => $this->cells($row, $shared, $table === [])];
            $numbers[$line] = $this->numberColumns($row);
            $dates[$line] = array_values(array_intersect($numbers[$line], $this->columnsWithStyle($row, $dateStyles)));
        }

        $header = array_shift($table);
        if ($header === null || array_filter($header['cells'], static fn (string $cell): bool => trim($cell) !== '') === []) {
            throw new SpreadsheetException('De eerste regel van het bestand moet de kolomkoppen bevatten.');
        }
        $columns = count($header['cells']);

        $rowsOut = [];
        foreach ($table as $row) {
            $cells = array_slice(array_pad($row['cells'], $columns, ''), 0, $columns);
            if (array_filter($cells, static fn (string $cell): bool => trim($cell) !== '') !== []) {
                $rowsOut[] = ['line' => $row['line'], 'cells' => $cells];
            }
        }

        return ['headers' => $header['cells'], 'rows' => $rowsOut, 'numbers' => $numbers, 'dates' => $dates];
    }

    /** The path of the first sheet in the workbook (not always sheet1.xml). */
    private function firstSheetPath(ZipReader $zip): string
    {
        $workbook = $zip->read('xl/workbook.xml');
        $relations = $zip->read('xl/_rels/workbook.xml.rels');
        if ($workbook === null || $relations === null) {
            throw new SpreadsheetException('Dit is geen Excel-bestand (.xlsx).');
        }

        $book = $this->xml($workbook);
        $book->registerXPathNamespace('m', self::NS);
        $first = ($book->xpath('//m:sheets/m:sheet') ?: [])[0] ?? null;
        $relationId = $first === null ? '' : (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')?->id;

        foreach ($this->xml($relations)->children() as $relation) {
            if ((string) $relation['Id'] === $relationId && $relationId !== '') {
                $target = (string) $relation['Target'];

                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(string $xml): array
    {
        $strings = [];
        $document = $this->xml($xml);
        $document->registerXPathNamespace('m', self::NS);
        foreach ($document->xpath('//m:si') ?: [] as $item) {
            $item->registerXPathNamespace('m', self::NS);
            // A string is one <t> or several rich-text runs <r><t>; phonetic hints (<rPh>) are not part of the text.
            $text = '';
            foreach ($item->xpath('m:t | m:r/m:t') ?: [] as $part) {
                $text .= (string) $part;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * The cells of one row. Cells past the last allowed column are left out, but a heading there is refused: the column
     * would otherwise be missing without anyone noticing.
     *
     * @param  list<string>  $shared
     * @return list<string>
     */
    private function cells(SimpleXMLElement $row, array $shared, bool $isHeader): array
    {
        $cells = [];
        foreach ($this->cellsByColumn($row) as $index => $cell) {
            if ($index >= self::MAX_COLUMNS) {
                if ($isHeader && $this->cellText($cell, $shared) !== '') {
                    throw new SpreadsheetException('Het bestand mag hoogstens '.self::MAX_COLUMNS.' kolommen hebben. Verwijder kolommen die niet nodig zijn.');
                }

                continue;
            }
            $cells = array_pad($cells, $index, '');
            $cells[$index] = $this->cellText($cell, $shared);
        }

        return array_values($cells);
    }

    /**
     * The columns of a row whose cell is a number (no type, or type "n").
     *
     * @return list<int>
     */
    private function numberColumns(SimpleXMLElement $row): array
    {
        return array_keys(array_filter($this->cellsByColumn($row), static fn (SimpleXMLElement $cell): bool => in_array((string) ($cell['t'] ?? 'n'), ['', 'n'], true)));
    }

    /**
     * The cell styles that show a number as a date or time: a built-in format or one of the file itself ("d-mmm").
     *
     * @return list<int>
     */
    private function dateStyles(?string $xml): array
    {
        if ($xml === null) {
            return [];
        }
        $document = $this->xml($xml);
        $document->registerXPathNamespace('m', self::NS);
        $own = [];
        foreach ($document->xpath('//m:numFmts/m:numFmt') ?: [] as $format) {
            // What stands between quotes or brackets or after a backslash is fixed text or a colour, such as "m3" or [Red].
            $own[(int) $format['numFmtId']] = preg_match('/[dmyhs]/i', preg_replace('/"[^"]*"|\\[[^\\]]*\\]|[\\\\_*]./u', '', (string) $format['formatCode']) ?? '') === 1;
        }
        $styles = [];
        foreach ($document->xpath('//m:cellXfs/m:xf') ?: [] as $index => $style) {
            $id = (int) $style['numFmtId'];
            if ($own[$id] ?? (($id >= 14 && $id <= 22) || ($id >= 27 && $id <= 36) || ($id >= 45 && $id <= 47) || ($id >= 50 && $id <= 58))) {
                $styles[] = $index;
            }
        }

        return $styles;
    }

    /**
     * @param  list<int>  $styles
     * @return list<int>
     */
    private function columnsWithStyle(SimpleXMLElement $row, array $styles): array
    {
        return $styles === [] ? [] : array_keys(array_filter($this->cellsByColumn($row), static fn (SimpleXMLElement $cell): bool => in_array((int) ($cell['s'] ?? 0), $styles, true)));
    }

    /**
     * The cells of a row by zero-based column, also past the column limit.
     *
     * @return array<int, SimpleXMLElement>
     */
    private function cellsByColumn(SimpleXMLElement $row): array
    {
        $cells = [];
        $position = 0;
        $row->registerXPathNamespace('m', self::NS);
        foreach ($row->xpath('m:c') ?: [] as $cell) {
            $reference = (string) ($cell['r'] ?? '');
            $index = $reference !== '' ? $this->columnIndex($reference) : $position;
            $cells[$index] = $cell;
            $position = $index + 1;
        }

        return $cells;
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellText(SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) ($cell['t'] ?? '');
        $text = match ($type) {
            's' => $shared[(int) $this->valueOf($cell)] ?? '',
            'inlineStr' => $this->inlineText($cell),
            'b' => $this->valueOf($cell) === '1' ? 'ja' : 'nee',
            'e' => '',
            '', 'n' => self::plainNumber($this->valueOf($cell)),
            default => $this->valueOf($cell),
        };
        $text = trim(str_replace("\r", '', $text));
        if (mb_strlen($text) > self::MAX_CELL_LENGTH) {
            throw new SpreadsheetException('Cel '.($cell['r'] ?? '').' bevat meer dan '.self::MAX_CELL_LENGTH.' tekens. Maak de tekst korter.');
        }

        return $text;
    }

    /**
     * A number as Excel shows it. Excel stores 14,95 as "14.949999999999999" and 0,07 as "7.0000000000000007E-2"; both
     * come out as a plain decimal of at most fifteen digits. A number without that noise stays as it is.
     */
    private static function plainNumber(string $text): string
    {
        if (preg_match('/^-?(\d+(?:\.\d+)?)(E[+-]?\d+)?$/i', trim($text), $match) !== 1) {
            return $text;
        }
        if (! isset($match[2]) && strlen(ltrim(str_replace('.', '', $match[1]), '0')) <= self::NUMBER_DIGITS) {
            return $text;
        }
        // "1.49500000000000e+1": one digit, the point, fourteen digits and the exponent.
        [$mantissa, $exponent] = explode('e', sprintf('%.'.(self::NUMBER_DIGITS - 1).'e', abs((float) $text)));
        $digits = str_replace('.', '', $mantissa);
        $point = (int) $exponent + 1;
        if (abs($point) > 30) {
            return $text;
        }
        $digits = $point <= 0 ? str_repeat('0', 1 - $point).$digits : str_pad($digits, $point, '0');
        $point = max(1, $point);
        $plain = rtrim(rtrim(substr($digits, 0, $point).'.'.substr($digits, $point), '0'), '.');

        return ($plain !== '0' && (float) $text < 0 ? '-' : '').$plain;
    }

    /** The stored value of a cell (its <v> element). */
    private function valueOf(SimpleXMLElement $cell): string
    {
        $cell->registerXPathNamespace('m', self::NS);

        return (string) (($cell->xpath('m:v') ?: [])[0] ?? '');
    }

    private function inlineText(SimpleXMLElement $cell): string
    {
        $text = '';
        $cell->registerXPathNamespace('m', self::NS);
        foreach ($cell->xpath('m:is/m:t | m:is/m:r/m:t') ?: [] as $part) {
            $text .= (string) $part;
        }

        return $text;
    }

    /** Zero-based column of a reference such as "C7" (0 = A). */
    private function columnIndex(string $reference): int
    {
        preg_match('/^[A-Za-z]+/', $reference, $letters);
        $index = 0;
        foreach (str_split(strtoupper($letters[0] ?? 'A')) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private function xml(string $content): SimpleXMLElement
    {
        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            throw new SpreadsheetException('Dit bestand bevat onveilige onderdelen en wordt niet gelezen.');
        }
        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($document === false) {
            throw new SpreadsheetException('Het bestand is beschadigd en kon niet worden gelezen.');
        }

        return $document;
    }
}
