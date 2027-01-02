<?php

namespace App\Support\Spreadsheet;

use SimpleXMLElement;
use XMLReader;

/**
 * Reads a sheet of an .xlsx file (the first one, or one by its name) into a table of plain text, with PHP's own XML and
 * zlib support (no library). The file comes from an upload, so it is read strictly: no DOCTYPE or entities, limits on size, rows and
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
     *
     * @param  int  $maxRows  rows after the header; more is refused
     * @param  string|null  $sheetName  the sheet to read; null = the first one
     * @return array{headers: list<string>, rows: list<array{line: int, cells: list<string>}>, numbers: array<int, list<int>>}
     */
    public function read(string $bytes, int $maxRows = self::MAX_ROWS, ?string $sheetName = null): array
    {
        $zip = $this->open($bytes);
        $paths = $this->sheetPaths($zip);
        $sheetXml = $zip->read($sheetName === null ? (array_values($paths)[0] ?? 'xl/worksheets/sheet1.xml') : ($paths[$sheetName] ?? ''));
        if ($sheetXml === null) {
            throw new SpreadsheetException('Het werkblad kon niet worden gevonden in het bestand.');
        }
        $sharedXml = $zip->read('xl/sharedStrings.xml');
        $shared = $sharedXml === null ? [] : $this->sharedStrings($sharedXml);

        $table = [];
        $numbers = [];
        $line = 0;
        foreach ($this->rows($sheetXml) as $row) {
            $line = (int) ($row['r'] ?? $line + 1);
            if (count($table) > $maxRows) {
                throw new SpreadsheetException('Hoogstens '.$maxRows.' regels per keer; splits het bestand.');
            }
            $table[] = ['line' => $line, 'cells' => $this->cells($row, $shared, $table === [])];
            $numbers[$line] = $this->numberColumns($row);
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

        return ['headers' => $header['cells'], 'rows' => $rowsOut, 'numbers' => $numbers];
    }

    /**
     * The names of the sheets, in the order of the file.
     *
     * @return list<string>
     */
    public function sheetNames(string $bytes): array
    {
        return array_map(strval(...), array_keys($this->sheetPaths($this->open($bytes))));
    }

    private function open(string $bytes): ZipReader
    {
        if (! str_starts_with($bytes, "PK\x03\x04")) {
            throw new SpreadsheetException('Dit is geen Excel-bestand (.xlsx). Sla het bestand op als Excel-werkmap.');
        }

        return new ZipReader($bytes);
    }

    /**
     * The path of every sheet in the workbook by its name (the first one is not always sheet1.xml).
     *
     * @return array<array-key, string>
     */
    private function sheetPaths(ZipReader $zip): array
    {
        $workbook = $zip->read('xl/workbook.xml');
        $relations = $zip->read('xl/_rels/workbook.xml.rels');
        if ($workbook === null || $relations === null) {
            throw new SpreadsheetException('Dit is geen Excel-bestand (.xlsx).');
        }
        $targets = [];
        foreach ($this->xml($relations)->children() as $relation) {
            $target = (string) $relation['Target'];
            $targets[(string) $relation['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        }
        $book = $this->xml($workbook);
        $book->registerXPathNamespace('m', self::NS);
        $paths = [];
        foreach ($book->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')?->id;
            $paths[(string) $sheet['name']] = $targets[$id] ?? 'xl/worksheets/sheet1.xml';
        }

        return $paths;
    }

    /**
     * The rows of a sheet one by one, so a file of thousands of rows never is in memory as one tree.
     *
     * @return iterable<SimpleXMLElement>
     */
    private function rows(string $xml): iterable
    {
        $this->refuseUnsafe($xml);
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = XMLReader::XML($xml, null, LIBXML_NONET);
            if (! $reader instanceof XMLReader) {
                throw new SpreadsheetException('Het bestand is beschadigd en kon niet worden gelezen.');
            }
            $inRow = false;
            while ($inRow ? $reader->next() : $reader->read()) {
                $inRow = $reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'row' && $reader->namespaceURI === self::NS;
                if ($inRow) {
                    yield $this->xml($reader->readOuterXml());
                }
            }
            if (libxml_get_last_error() !== false) {
                throw new SpreadsheetException('Het bestand is beschadigd en kon niet worden gelezen.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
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

    private function refuseUnsafe(string $content): void
    {
        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            throw new SpreadsheetException('Dit bestand bevat onveilige onderdelen en wordt niet gelezen.');
        }
    }

    private function xml(string $content): SimpleXMLElement
    {
        $this->refuseUnsafe($content);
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
