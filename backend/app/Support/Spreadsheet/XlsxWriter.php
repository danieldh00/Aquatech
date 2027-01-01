<?php

namespace App\Support\Spreadsheet;

/**
 * Writes a plain, tidy .xlsx file: one or more sheets, a bold header row with a fill, a frozen header, filters and
 * column widths that follow the content. No formulas and no other styling (exports are Excel, never CSV).
 * Text is stored as inline strings, so a cell that starts with "=" is shown as text and never evaluated.
 * A sheet may carry `lists`: a dropdown per column whose choices are a range on another sheet (e.g. "Keuzes!$A$2:$A$9").
 * `texts` are columns in the format Text, so Excel leaves what someone types in them as it is ("5-10" is no date).
 */
final class XlsxWriter
{
    private const int MAX_WIDTH = 60;

    /**
     * @param  list<array{name: string, header: list<string>, rows: list<list<scalar|null>>, lists?: array<int, string>, texts?: list<int>}>  $sheets
     * @param  array<string, int>  $maxWidths  column heading => width it never exceeds, for a column that may stay narrow
     */
    public function build(array $sheets, array $maxWidths = []): string
    {
        $zip = new ZipWriter;
        $zip->add('[Content_Types].xml', $this->contentTypes(count($sheets)));
        $zip->add('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->add('xl/workbook.xml', $this->workbook($sheets));
        $zip->add('xl/_rels/workbook.xml.rels', $this->workbookRelations(count($sheets)));
        $zip->add('xl/styles.xml', $this->styles());

        foreach ($sheets as $index => $sheet) {
            $zip->add('xl/worksheets/sheet'.($index + 1).'.xml', $this->sheet($sheet['header'], $sheet['rows'], $sheet['lists'] ?? [], $maxWidths, $sheet['texts'] ?? []));
        }

        return $zip->build();
    }

    private function contentTypes(int $sheetCount): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($number = 1; $number <= $sheetCount; $number++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet'.$number.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml.'</Types>';
    }

    /**
     * @param  list<array{name: string, header: list<string>, rows: list<list<scalar|null>>}>  $sheets
     */
    private function workbook(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        foreach ($sheets as $index => $sheet) {
            $xml .= '<sheet name="'.$this->escape($this->sheetName($sheet['name'])).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return $xml.'</sheets></workbook>';
    }

    private function workbookRelations(int $sheetCount): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($number = 1; $number <= $sheetCount; $number++) {
            $xml .= '<Relationship Id="rId'.$number.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
        }

        return $xml.'<Relationship Id="rId'.($sheetCount + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    /** Style 0 = normal, style 1 = bold header with a light fill, style 2 = text. */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFDCE6F2"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<scalar|null>>  $rows
     * @param  array<int, string>  $lists  column index => range with the choices
     * @param  array<string, int>  $maxWidths  column heading => maximum width
     * @param  list<int>  $texts  columns in the format Text
     */
    private function sheet(array $header, array $rows, array $lists = [], array $maxWidths = [], array $texts = []): string
    {
        $columns = max(1, count($header));
        $widths = array_map(static fn (string $title): int => mb_strlen($title), $header);
        foreach ($rows as $row) {
            foreach ($row as $index => $value) {
                $widths[$index] = max($widths[$index] ?? 0, min(self::MAX_WIDTH, mb_strlen($this->text($value))));
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>';
        for ($index = 0; $index < $columns; $index++) {
            $xml .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.min($maxWidths[$header[$index] ?? ''] ?? self::MAX_WIDTH, max(10, ($widths[$index] ?? 10) + 2)).'" customWidth="1"'.(in_array($index, $texts, true) ? ' style="2"' : '').'/>';
        }
        $xml .= '</cols><sheetData>'.$this->row(1, $header, 1);
        foreach ($rows as $index => $row) {
            $xml .= $this->row($index + 2, $row, 0, $texts);
        }

        $xml .= '</sheetData><autoFilter ref="A1:'.$this->letters($columns - 1).max(1, count($rows) + 1).'"/>';
        if ($lists !== []) {
            $xml .= '<dataValidations count="'.count($lists).'">';
            foreach ($lists as $column => $range) {
                $letter = $this->letters($column);
                $xml .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'.$letter.'2:'.$letter.'10000"><formula1>'.$this->escape($range).'</formula1></dataValidation>';
            }
            $xml .= '</dataValidations>';
        }

        return $xml.'</worksheet>';
    }

    /**
     * @param  list<scalar|null>  $cells
     * @param  list<int>  $texts
     */
    private function row(int $number, array $cells, int $style, array $texts = []): string
    {
        $xml = '<row r="'.$number.'">';
        foreach ($cells as $index => $value) {
            $reference = $this->letters($index).$number;
            $cellStyle = in_array($index, $texts, true) ? 2 : $style;
            $styleAttribute = $cellStyle === 0 ? '' : ' s="'.$cellStyle.'"';
            if ((is_int($value) || is_float($value)) && is_finite((float) $value)) {
                $xml .= '<c r="'.$reference.'"'.$styleAttribute.'><v>'.$value.'</v></c>';
            } elseif ($this->text($value) !== '') {
                $xml .= '<c r="'.$reference.'"'.$styleAttribute.' t="inlineStr"><is><t xml:space="preserve">'.$this->escape($this->text($value)).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    private function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'ja' : 'nee',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** Column letters of a zero-based index: 0 = A, 25 = Z, 26 = AA. */
    private function letters(int $index): string
    {
        $letters = '';
        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $letters = chr(65 + ($number - 1) % 26).$letters;
        }

        return $letters;
    }

    /** Excel allows 31 characters and no : \ / ? * [ ] in a sheet name. */
    private function sheetName(string $name): string
    {
        $clean = trim((string) preg_replace('/[:\\\\\/?*\[\]]/u', ' ', $name));

        return mb_substr($clean === '' ? 'Blad' : $clean, 0, 31);
    }

    /** XML-safe text: control characters that XML 1.0 forbids are dropped. */
    private function escape(string $text): string
    {
        $clean = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
