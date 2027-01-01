<?php

namespace Tests\Unit\Support\Spreadsheet;

use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Spreadsheet\ZipReader;
use App\Support\Spreadsheet\ZipWriter;
use PHPUnit\Framework\TestCase;
use Tests\Support\ExcelSaved;

final class XlsxTest extends TestCase
{
    public function test_a_written_file_is_read_back_as_text(): void
    {
        $bytes = (new XlsxWriter)->build([[
            'name' => 'Klanten',
            'header' => ['Naam', 'E-mail', 'Aantal'],
            'rows' => [['Jan & <Piet>', 'jan@example.com', 5], ['=SUM(A1)', null, '7'], [], ['Zoë', "a\x01b", 2.5]],
        ]]);

        $table = (new XlsxReader)->read($bytes);

        $this->assertSame(['Naam', 'E-mail', 'Aantal'], $table['headers']);
        $this->assertSame([
            ['line' => 2, 'cells' => ['Jan & <Piet>', 'jan@example.com', '5']],
            ['line' => 3, 'cells' => ['=SUM(A1)', '', '7']],
            ['line' => 5, 'cells' => ['Zoë', 'ab', '2.5']],
        ], $table['rows']);
    }

    public function test_the_file_is_a_zip_with_the_expected_parts(): void
    {
        $bytes = (new XlsxWriter)->build([['name' => 'A:B/C', 'header' => ['x'], 'rows' => []]]);

        $this->assertStringStartsWith("PK\x03\x04", $bytes);
        $this->assertStringContainsString('xl/worksheets/sheet1.xml', $bytes);
        $this->assertStringContainsString('name="A B C"', (string) $this->inflated($bytes, 'xl/workbook.xml'));
    }

    public function test_a_column_can_stay_narrow_by_its_heading(): void
    {
        $long = str_repeat('x', 40);
        $bytes = (new XlsxWriter)->build([['name' => 'A', 'header' => ['Naam', 'Groep'], 'rows' => [[$long, $long]]]], ['Groep' => 20]);

        $sheet = (string) $this->inflated($bytes, 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<col min="1" max="1" width="42"', $sheet);
        $this->assertStringContainsString('<col min="2" max="2" width="20"', $sheet);
    }

    public function test_shared_strings_and_a_sheet_that_is_not_sheet1_are_read(): void
    {
        $zip = new ZipWriter;
        $zip->add('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId7"/></sheets></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="x" Target="worksheets/data.xml"/></Relationships>');
        $zip->add('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Naam</t></si><si><r><t>Jan </t></r><r><t>de Vries</t></r></si></sst>');
        $zip->add('xl/worksheets/data.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="inlineStr"><is><t>Tel</t></is></c></row><row r="3"><c r="A3" t="s"><v>1</v></c><c r="C3"><v>612345678</v></c></row></sheetData></worksheet>');

        $table = (new XlsxReader)->read($zip->build());

        $this->assertSame(['Naam', '', 'Tel'], $table['headers']);
        $this->assertSame([['line' => 3, 'cells' => ['Jan de Vries', '', '612345678']]], $table['rows']);
    }

    public function test_a_number_that_shows_as_a_date_is_reported(): void
    {
        $bytes = (new XlsxWriter)->build([['name' => 'A', 'header' => ['Code', 'Debiet'], 'rows' => [['5', 46300], ['x', null]]]]);

        $this->assertSame([1 => [], 2 => [], 3 => []], (new XlsxReader)->read($bytes)['dates']);
        $this->assertSame([1 => [], 2 => [1], 3 => []], (new XlsxReader)->read(ExcelSaved::withFormat($bytes, 'd\\-mmm'))['dates']);
        foreach (['General', '0.00', '[Red]#,##0 "dagen"', '#,##0\\ \\d'] as $format) {
            $this->assertSame([1 => [], 2 => [], 3 => []], (new XlsxReader)->read(ExcelSaved::withFormat($bytes, $format))['dates'], $format);
        }
    }

    public function test_something_that_is_not_an_xlsx_is_refused(): void
    {
        $this->expectException(SpreadsheetException::class);

        (new XlsxReader)->read('naam;email');
    }

    public function test_a_zip_without_a_workbook_is_refused(): void
    {
        $zip = new ZipWriter;
        $zip->add('readme.txt', 'hallo');

        $this->expectException(SpreadsheetException::class);

        (new XlsxReader)->read($zip->build());
    }

    public function test_xml_with_a_doctype_is_refused(): void
    {
        $zip = new ZipWriter;
        $zip->add('xl/workbook.xml', '<!DOCTYPE x [<!ENTITY a "b">]><workbook/>');
        $zip->add('xl/_rels/workbook.xml.rels', '<Relationships/>');

        $this->expectException(SpreadsheetException::class);

        (new XlsxReader)->read($zip->build());
    }

    public function test_a_file_that_inflates_far_too_big_is_refused(): void
    {
        $zip = new ZipWriter;
        $zip->add('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"/>');
        $zip->add('xl/_rels/workbook.xml.rels', '<Relationships/>');
        $zip->add('xl/worksheets/sheet1.xml', str_repeat('0', 17_000_000));

        $this->expectException(SpreadsheetException::class);

        (new XlsxReader)->read($zip->build());
    }

    public function test_a_header_only_file_has_no_rows(): void
    {
        $table = (new XlsxReader)->read((new XlsxWriter)->build([['name' => 'A', 'header' => ['Naam'], 'rows' => []]]));

        $this->assertSame([], $table['rows']);
    }

    private function inflated(string $zipBytes, string $name): ?string
    {
        return (new ZipReader($zipBytes))->read($name);
    }

    public function test_a_wide_sheet_is_read_whole_and_a_too_wide_one_is_refused(): void
    {
        $wide = array_map(static fn (int $number): string => 'Kenmerk '.$number, range(1, 153));
        $table = (new XlsxReader)->read((new XlsxWriter)->build([['name' => 'A', 'header' => $wide, 'rows' => [$wide]]]));
        $this->assertSame($wide, $table['headers']);
        $this->assertSame($wide, $table['rows'][0]['cells']);

        $this->expectException(SpreadsheetException::class);
        $this->expectExceptionMessage('200 kolommen');
        $tooWide = array_map(static fn (int $number): string => 'Kenmerk '.$number, range(1, 201));
        (new XlsxReader)->read((new XlsxWriter)->build([['name' => 'A', 'header' => $tooWide, 'rows' => []]]));
    }

    public function test_a_file_with_broken_compressed_data_is_refused_as_damaged(): void
    {
        $zip = new ZipWriter;
        $zip->add('a.xml', str_repeat('<a>tekst</a>', 100));
        // The compressed data starts after the local header (30 bytes and the name); the directory stays right.
        $bytes = substr_replace($zip->build(), str_repeat("\xFF", 10), 30 + strlen('a.xml'), 10);

        $this->expectException(SpreadsheetException::class);
        $this->expectExceptionMessage('beschadigd');

        (new ZipReader($bytes))->read('a.xml');
    }

    public function test_a_number_saved_by_excel_is_read_as_excel_shows_it(): void
    {
        $prices = array_map(static fn (int $cents): float => $cents / 100, range(1, 3000));
        $bytes = ExcelSaved::again((new XlsxWriter)->build([['name' => 'A', 'header' => ['Prijs'], 'rows' => array_map(static fn (float $price): array => [$price], $prices)]]));

        $this->assertSame('14.949999999999999', ExcelSaved::stored(14.95));
        $this->assertSame(array_map(strval(...), $prices), array_map(static fn (array $row): string => $row['cells'][0], (new XlsxReader)->read($bytes, 3000)['rows']));
    }

    public function test_number_notations_and_typed_text(): void
    {
        $cells = ['7.0000000000000007E-2', '-2.2999999999999998', '1.2345E+3', '8712345678906', '0.1', '-1E-20', '1E+300'];
        $xml = '';
        foreach ($cells as $index => $cell) {
            $xml .= '<c r="'.chr(65 + $index).'2"><v>'.$cell.'</v></c>';
        }
        $zip = new ZipWriter;
        $zip->add('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"/>');
        $zip->add('xl/_rels/workbook.xml.rels', '<Relationships/>');
        $header = implode('', array_map(static fn (string $letter): string => '<c r="'.$letter.'1" t="inlineStr"><is><t>K</t></is></c>', range('A', 'H')));
        $zip->add('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">'.$header.'</row><row r="2">'.$xml.'<c r="H2" t="inlineStr"><is><t>14.949999999999999</t></is></c></row></sheetData></worksheet>');

        $this->assertSame(['0.07', '-2.3', '1234.5', '8712345678906', '0.1', '-0.00000000000000000001', '1E+300', '14.949999999999999'], (new XlsxReader)->read($zip->build())['rows'][0]['cells']);
    }

    public function test_a_long_text_is_read_whole_and_more_than_excel_allows_is_refused(): void
    {
        $long = str_repeat('Lange tekst ', 1600).'einde';
        $this->assertSame($long, (new XlsxReader)->read((new XlsxWriter)->build([['name' => 'A', 'header' => ['Tekst'], 'rows' => [[$long]]]]))['rows'][0]['cells'][0]);

        $this->expectException(SpreadsheetException::class);
        $this->expectExceptionMessage('Cel A2 bevat meer dan 32767 tekens');
        (new XlsxReader)->read((new XlsxWriter)->build([['name' => 'A', 'header' => ['Tekst'], 'rows' => [[str_repeat('x', 32768)]]]]));
    }
}
