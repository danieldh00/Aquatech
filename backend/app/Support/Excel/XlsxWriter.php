<?php

namespace App\Support\Excel;

/**
 * Writes a plain .xlsx file without any library or PHP extension: a handful of XML parts in a zip container.
 * Meant for exports and import templates: a bold header row that stays in view, an auto filter, column widths and
 * numbers with two decimals where asked. Text is stored as text, so a cell that starts with "=" is never a formula.
 */
final class XlsxWriter
{
    private const string NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Style index of the header row. */
    private const int STYLE_HEADER = 1;

    /** Style index of a number with two decimals. */
    private const int STYLE_MONEY = 2;

    /**
     * Writes the workbook to a file. Row 0 of every sheet is the header row.
     *
     * @param  list<array{name: string, rows: list<list<scalar|null>>, widths?: list<int>, money?: list<int>}>  $sheets  money = 0-based columns shown with two decimals
     */
    public static function write(string $path, array $sheets): void
    {
        if ($sheets === []) {
            throw new XlsxException('Een Excel-bestand heeft minstens één blad nodig.');
        }

        $parts = [
            '[Content_Types].xml' => self::contentTypes(count($sheets)),
            '_rels/.rels' => self::xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.self::NS_REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>'),
            'xl/workbook.xml' => self::workbook($sheets),
            'xl/_rels/workbook.xml.rels' => self::workbookRels(count($sheets)),
            'xl/styles.xml' => self::styles(),
        ];
        foreach (array_values($sheets) as $index => $sheet) {
            $parts['xl/worksheets/sheet'.($index + 1).'.xml'] = self::sheet($sheet);
        }

        if (file_put_contents($path, self::zip($parts)) === false) {
            throw new XlsxException('Het Excel-bestand kon niet worden geschreven.');
        }
    }

    /** @param  array<string, string>  $parts */
    private static function zip(array $parts): string
    {
        $body = '';
        $directory = '';
        $count = 0;
        foreach ($parts as $name => $content) {
            $crc = (int) hexdec(hash('crc32b', $content));
            $deflated = gzdeflate($content, 6);
            $compressed = $deflated === false ? $content : $deflated;
            $method = $deflated === false ? 0 : 8;
            // Fixed time (1980-01-01 00:00) keeps the output reproducible.
            $fields = pack('vvvvvVVVvv', 20, 0x0800, $method, 0, 0x0021, $crc, strlen($compressed), strlen($content), strlen($name), 0);
            $directory .= "PK\x01\x02".pack('v', 20).$fields.pack('vvvVV', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$fields.$name.$compressed;
            $count++;
        }

        return $body.$directory."PK\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, strlen($directory), strlen($body), 0);
    }

    private static function xml(string $document): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$document;
    }

    private static function contentTypes(int $sheets): string
    {
        $overrides = '';
        for ($number = 1; $number <= $sheets; $number++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$number.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return self::xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides.'</Types>');
    }

    /** @param  list<array{name: string, rows: list<list<scalar|null>>, widths?: list<int>, money?: list<int>}>  $sheets */
    private static function workbook(array $sheets): string
    {
        $entries = '';
        foreach (array_values($sheets) as $index => $sheet) {
            $entries .= '<sheet name="'.self::escape(self::sheetName($sheet['name'])).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return self::xml('<workbook xmlns="'.self::NS_MAIN.'" xmlns:r="'.self::NS_REL.'"><sheets>'.$entries.'</sheets></workbook>');
    }

    private static function workbookRels(int $sheets): string
    {
        $entries = '';
        for ($number = 1; $number <= $sheets; $number++) {
            $entries .= '<Relationship Id="rId'.$number.'" Type="'.self::NS_REL.'/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
        }
        $entries .= '<Relationship Id="rId'.($sheets + 1).'" Type="'.self::NS_REL.'/styles" Target="styles.xml"/>';

        return self::xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$entries.'</Relationships>');
    }

    private static function styles(): string
    {
        return self::xml('<styleSheet xmlns="'.self::NS_MAIN.'">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8EEF7"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
    }

    /** @param  array{name: string, rows: list<list<scalar|null>>, widths?: list<int>, money?: list<int>}  $sheet */
    private static function sheet(array $sheet): string
    {
        $rows = $sheet['rows'];
        $money = $sheet['money'] ?? [];
        $width = 1;
        foreach ($rows as $row) {
            $width = max($width, count($row));
        }
        $last = self::column($width - 1).max(1, count($rows));

        $columns = '';
        foreach (array_values($sheet['widths'] ?? []) as $index => $chars) {
            $columns .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.max(4, min(80, $chars)).'" customWidth="1"/>';
        }

        $data = '';
        foreach (array_values($rows) as $rowIndex => $row) {
            $cells = '';
            foreach (array_values($row) as $columnIndex => $value) {
                $style = $rowIndex === 0 ? self::STYLE_HEADER : (in_array($columnIndex, $money, true) ? self::STYLE_MONEY : 0);
                $cells .= self::cell(self::column($columnIndex).($rowIndex + 1), $value, $style);
            }
            $data .= '<row r="'.($rowIndex + 1).'">'.$cells.'</row>';
        }

        return self::xml('<worksheet xmlns="'.self::NS_MAIN.'">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .($columns === '' ? '' : '<cols>'.$columns.'</cols>')
            .'<sheetData>'.$data.'</sheetData>'
            .'<autoFilter ref="A1:'.$last.'"/>'
            .'</worksheet>');
    }

    private static function cell(string $reference, mixed $value, int $style): string
    {
        $attribute = $style === 0 ? '' : ' s="'.$style.'"';
        if ($value === null || $value === '') {
            return $style === self::STYLE_HEADER ? '<c r="'.$reference.'"'.$attribute.'/>' : '';
        }
        if (is_bool($value)) {
            return '<c r="'.$reference.'"'.$attribute.' t="b"><v>'.($value ? '1' : '0').'</v></c>';
        }
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return '<c r="'.$reference.'"'.$attribute.'><v>'.(is_int($value) ? (string) $value : rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.')).'</v></c>';
        }

        return '<c r="'.$reference.'"'.$attribute.' t="inlineStr"><is><t xml:space="preserve">'.self::escape((string) $value).'</t></is></c>';
    }

    /** Column letters of a 0-based index: 0 = A, 25 = Z, 26 = AA. */
    private static function column(int $index): string
    {
        $letters = '';
        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $letters = chr(65 + ($number - 1) % 26).$letters;
        }

        return $letters;
    }

    /** A sheet name Excel accepts: at most 31 characters and none of []:*?/\ . */
    private static function sheetName(string $name): string
    {
        $clean = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name));

        return mb_substr($clean === '' ? 'Blad' : $clean, 0, 31);
    }

    /** XML-safe text: control characters XML 1.0 does not allow are dropped. */
    private static function escape(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($clean, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
