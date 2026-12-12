<?php

namespace App\Support\Excel;

use XMLReader;

/**
 * Reads the first sheet of an .xlsx file without any library or PHP extension: the zip container is parsed by hand and
 * the XML parts with XMLReader. Built for user uploads, so every limit is checked: file size, number of parts,
 * unpacked size, rows and columns. XML with a DOCTYPE is refused and network access is off.
 * Numbers come back as int or float, text as string, empty cells as null; formulas return their last stored value.
 */
final class XlsxReader
{
    public const int MAX_FILE_BYTES = 5_000_000;

    private const int MAX_PARTS = 200;

    private const int MAX_PART_BYTES = 30_000_000;

    private const int MAX_COLUMNS = 100;

    private const string NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * The rows of the first sheet, row 1 first. A skipped row is an empty list, trailing empty rows are dropped.
     *
     * @return list<list<string|int|float|null>>
     */
    public static function rows(string $path, int $maxRows = 10_000): array
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size > self::MAX_FILE_BYTES) {
            throw new XlsxException('Het bestand is te groot (hoogstens 5 MB) of kon niet worden gelezen.');
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new XlsxException('Het bestand kon niet worden gelezen.');
        }

        $parts = self::index($contents);
        $sheetPath = self::firstSheetPath($contents, $parts);
        $strings = isset($parts['xl/sharedStrings.xml']) ? self::sharedStrings(self::part($contents, $parts, 'xl/sharedStrings.xml')) : [];

        return self::sheetRows(self::part($contents, $parts, $sheetPath), $strings, $maxRows);
    }

    /**
     * The central directory of the zip: name => [method, compressed size, size, offset of the local header].
     *
     * @return array<string, array{method: int, compressed: int, size: int, offset: int}>
     */
    private static function index(string $contents): array
    {
        $end = strrpos($contents, "PK\x05\x06");
        if ($end === false || $end + 22 > strlen($contents)) {
            throw self::invalid();
        }
        // The end record from byte 10: total entries (2), central directory size (4), offset (4).
        $unpacked = self::numbers('vcount/Vlength/Voffset', substr($contents, $end + 10, 10));
        if ($unpacked['count'] > self::MAX_PARTS) {
            throw self::invalid();
        }

        $parts = [];
        $position = $unpacked['offset'];
        for ($entry = 0; $entry < $unpacked['count']; $entry++) {
            if (substr($contents, $position, 4) !== "PK\x01\x02") {
                throw self::invalid();
            }
            $fixed = self::numbers('vmethod/x4/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/x8/Voffset', substr($contents, $position + 10, 36));
            $name = substr($contents, $position + 46, $fixed['nameLength']);
            $parts[$name] = ['method' => $fixed['method'], 'compressed' => $fixed['compressed'], 'size' => $fixed['size'], 'offset' => $fixed['offset']];
            $position += 46 + $fixed['nameLength'] + $fixed['extraLength'] + $fixed['commentLength'];
        }

        return $parts;
    }

    /**
     * The unpacked content of one part.
     *
     * @param  array<string, array{method: int, compressed: int, size: int, offset: int}>  $parts
     */
    private static function part(string $contents, array $parts, string $name): string
    {
        $entry = $parts[$name] ?? null;
        if ($entry === null) {
            throw self::invalid();
        }
        if ($entry['size'] > self::MAX_PART_BYTES || substr($contents, $entry['offset'], 4) !== "PK\x03\x04") {
            throw new XlsxException('Het Excel-bestand is te groot of beschadigd.');
        }
        $local = self::numbers('vnameLength/vextraLength', substr($contents, $entry['offset'] + 26, 4));
        $data = substr($contents, $entry['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $entry['compressed']);
        $content = match ($entry['method']) {
            0 => $data,
            8 => @gzinflate($data, self::MAX_PART_BYTES),
            default => throw new XlsxException('Dit Excel-bestand gebruikt een compressie die niet wordt ondersteund. Sla het opnieuw op als .xlsx.'),
        };
        if ($content === false || strlen($content) > self::MAX_PART_BYTES) {
            throw new XlsxException('Het Excel-bestand is te groot of beschadigd.');
        }

        return $content;
    }

    /**
     * The path of the first sheet, from the workbook and its relationships.
     *
     * @param  array<string, array{method: int, compressed: int, size: int, offset: int}>  $parts
     */
    private static function firstSheetPath(string $contents, array $parts): string
    {
        $reader = self::open(self::part($contents, $parts, 'xl/workbook.xml'));
        $relationId = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'sheet') {
                $relationId = $reader->getAttributeNs('id', self::NS_REL);
                break;
            }
        }
        $reader->close();
        if ($relationId === null) {
            throw self::invalid();
        }

        $reader = self::open(self::part($contents, $parts, 'xl/_rels/workbook.xml.rels'));
        $target = null;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Relationship' && $reader->getAttribute('Id') === $relationId) {
                $target = $reader->getAttribute('Target');
                break;
            }
        }
        $reader->close();
        if ($target === null || $target === '') {
            throw self::invalid();
        }

        return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
    }

    /**
     * The shared strings in order. The text of a string is all its <t> parts; phonetic hints are skipped.
     *
     * @return list<string>
     */
    private static function sharedStrings(string $xml): array
    {
        $reader = self::open($xml);
        $strings = [];
        $current = null;
        $phonetic = 0;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'si' && ! $reader->isEmptyElement) {
                    $current = '';
                } elseif ($reader->localName === 'si') {
                    $strings[] = '';
                } elseif ($reader->localName === 'rPh' && ! $reader->isEmptyElement) {
                    $phonetic++;
                } elseif ($reader->localName === 't' && $current !== null && $phonetic === 0 && ! $reader->isEmptyElement) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'rPh') {
                    $phonetic--;
                } elseif ($reader->localName === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                }
            }
        }
        $reader->close();

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     * @return list<list<string|int|float|null>>
     */
    private static function sheetRows(string $xml, array $strings, int $maxRows): array
    {
        $reader = self::open($xml);
        /** @var array<int, array<int, string|int|float|null>> $rows */
        $rows = [];
        $rowNumber = 0;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }
            $declared = $reader->getAttribute('r');
            $rowNumber = $declared !== null && ctype_digit($declared) ? (int) $declared : $rowNumber + 1;
            if ($rowNumber > $maxRows) {
                throw new XlsxException('Het bestand heeft te veel rijen (hoogstens '.$maxRows.').');
            }
            if ($reader->isEmptyElement) {
                continue;
            }
            $rows[$rowNumber] = self::rowCells($reader, $strings);
        }
        $reader->close();

        $list = [];
        $highest = $rows === [] ? 0 : max(array_keys($rows));
        for ($number = 1; $number <= $highest; $number++) {
            $list[] = self::trimmed($rows[$number] ?? []);
        }
        while ($list !== [] && $list[count($list) - 1] === []) {
            array_pop($list);
        }

        return $list;
    }

    /**
     * The cells of the row the reader stands on.
     *
     * @param  list<string>  $strings
     * @return array<int, string|int|float|null>
     */
    private static function rowCells(XMLReader $reader, array $strings): array
    {
        $cells = [];
        $depth = $reader->depth;
        $column = -1;
        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'c') {
                continue;
            }
            $reference = $reader->getAttribute('r');
            $column = $reference !== null && preg_match('/^([A-Z]{1,3})\d+$/', $reference, $match) === 1 ? self::columnIndex($match[1]) : $column + 1;
            $type = $reader->getAttribute('t');
            if ($reader->isEmptyElement) {
                continue;
            }
            if ($column >= self::MAX_COLUMNS) {
                throw new XlsxException('Het bestand heeft te veel kolommen (hoogstens '.self::MAX_COLUMNS.').');
            }
            $cells[$column] = self::cellValue($reader, $type, $strings);
        }

        return $cells;
    }

    /**
     * The value of the cell the reader stands on; leaves the reader at the end of the cell.
     *
     * @param  list<string>  $strings
     */
    private static function cellValue(XMLReader $reader, ?string $type, array $strings): string|int|float|null
    {
        $depth = $reader->depth;
        $value = null;
        $inline = null;
        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->isEmptyElement) {
                continue;
            }
            if ($reader->localName === 'v') {
                $value = $reader->readString();
            } elseif ($reader->localName === 'is') {
                $inline = self::inlineText($reader);
            }
        }
        if ($inline !== null) {
            return $inline === '' ? null : $inline;
        }
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            's' => $strings[(int) $value] ?? null,
            'b' => $value === '1' ? 1 : 0,
            'str', 'e' => $value,
            default => self::number($value),
        };
    }

    /** The text of an inline string (<is>), phonetic hints left out. */
    private static function inlineText(XMLReader $reader): string
    {
        $depth = $reader->depth;
        $text = '';
        $phonetic = 0;
        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($reader->localName === 'rPh' && ! $reader->isEmptyElement) {
                    $phonetic++;
                } elseif ($reader->localName === 't' && $phonetic === 0 && ! $reader->isEmptyElement) {
                    $text .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'rPh') {
                $phonetic--;
            }
        }

        return $text;
    }

    private static function number(string $value): string|int|float
    {
        if (preg_match('/^-?\d{1,15}$/', $value) === 1) {
            return (int) $value;
        }

        return is_numeric($value) ? (float) $value : $value;
    }

    /** 0-based column index of letters: A = 0, Z = 25, AA = 26. */
    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /**
     * A row as a list: gaps become null, trailing empty cells are dropped.
     *
     * @param  array<int, string|int|float|null>  $cells
     * @return list<string|int|float|null>
     */
    private static function trimmed(array $cells): array
    {
        $highest = -1;
        foreach ($cells as $column => $value) {
            if ($value !== null) {
                $highest = max($highest, $column);
            }
        }
        $row = [];
        for ($column = 0; $column <= $highest; $column++) {
            $row[] = $cells[$column] ?? null;
        }

        return $row;
    }

    /**
     * unpack() with whole numbers only; a short or damaged record is an invalid file.
     *
     * @return array<string, int>
     */
    private static function numbers(string $format, string $data): array
    {
        $values = @unpack($format, $data);
        if ($values === false) {
            throw self::invalid();
        }
        $numbers = [];
        foreach ($values as $name => $value) {
            if (! is_int($value)) {
                throw self::invalid();
            }
            $numbers[(string) $name] = $value;
        }

        return $numbers;
    }

    private static function open(string $xml): XMLReader
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw self::invalid();
        }
        $reader = new XMLReader;
        if (! $reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw self::invalid();
        }

        return $reader;
    }

    private static function invalid(): XlsxException
    {
        return new XlsxException('Dit is geen geldig Excel-bestand (.xlsx). Sla het op als Excel-werkmap en probeer opnieuw.');
    }
}
