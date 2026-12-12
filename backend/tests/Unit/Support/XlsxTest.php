<?php

namespace Tests\Unit\Support;

use App\Support\Excel\XlsxException;
use App\Support\Excel\XlsxReader;
use App\Support\Excel\XlsxWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The spreadsheet reader and writer without a library: a file we write reads back, a file made by another program
 * (shared strings, deflate, a skipped row) reads correctly, and broken or hostile files are refused.
 */
final class XlsxTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->assertIsString($path);
        $this->files[] = $path;

        return $path;
    }

    public function test_a_written_file_reads_back(): void
    {
        $path = $this->tempFile();
        XlsxWriter::write($path, [
            ['name' => 'Artikelen: [test]', 'rows' => [['Code', 'Prijs', 'Naam'], ['A.1', 12.5, 'Koppeling & <deel>'], [null, null, null], ['B.2', 3, '=1+1'], ['C', true, "tab\x01"]], 'widths' => [12, 10, 30], 'money' => [1]],
            ['name' => 'Uitleg', 'rows' => [['Kolom'], ['Toelichting']]],
        ]);

        $rows = XlsxReader::rows($path);

        $this->assertSame(['Code', 'Prijs', 'Naam'], $rows[0]);
        $this->assertSame(['A.1', 12.5, 'Koppeling & <deel>'], $rows[1]);
        $this->assertSame([], $rows[2]);
        $this->assertSame(['B.2', 3, '=1+1'], $rows[3]);
        $this->assertSame('C', $rows[4][0]);
        $this->assertSame(1, $rows[4][1]);
        $this->assertSame('tab', $rows[4][2]);
        $this->assertCount(5, $rows);
    }

    public function test_a_file_with_shared_strings_and_a_skipped_row_reads_correctly(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive is only needed to build the test file.');
        }
        $path = $this->tempFile();
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Eerste" sheetId="5" r:id="rId7"/><sheet name="Tweede" sheetId="6" r:id="rId8"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="x" Target="worksheets/sheet3.xml"/><Relationship Id="rId8" Type="x" Target="worksheets/sheet4.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Code</t></si><si><r><t>Rich </t></r><r><t>text</t></r><rPh><t>ignored</t></rPh></si><si><t/></si></sst>');
        $zip->addFromString('xl/worksheets/sheet3.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
            .'<row r="3"><c r="B3"><v>8712345678906</v></c><c r="C3"><v>1.5E2</v></c><c r="D3" t="inlineStr"><is><t>inline</t></is></c><c r="E3" t="str"><f>A1</f><v>Code</v></c></row>'
            .'<row r="4"/></sheetData></worksheet>');
        $zip->addFromString('xl/worksheets/sheet4.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1"><v>9</v></c></row></sheetData></worksheet>');
        $zip->close();

        $rows = XlsxReader::rows($path);

        $this->assertSame([['Code', null, 'Rich text'], [], [null, 8712345678906, 150.0, 'inline', 'Code']], $rows);
    }

    public function test_garbage_is_refused(): void
    {
        $path = $this->tempFile();
        file_put_contents($path, "Code;Naam\n1;x\n");

        $this->expectException(XlsxException::class);
        XlsxReader::rows($path);
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->expectException(XlsxException::class);
        XlsxReader::rows('/nonexistent/file.xlsx');
    }

    public function test_too_many_rows_are_refused(): void
    {
        $path = $this->tempFile();
        $rows = [['Code']];
        for ($number = 0; $number < 30; $number++) {
            $rows[] = ['A'.$number];
        }
        XlsxWriter::write($path, [['name' => 'Blad', 'rows' => $rows]]);

        $this->expectException(XlsxException::class);
        $this->expectExceptionMessage('te veel rijen');
        XlsxReader::rows($path, 10);
    }

    public function test_xml_with_a_doctype_is_refused(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive is only needed to build the test file.');
        }
        $path = $this->tempFile();
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><!DOCTYPE lolz [<!ENTITY a "aaaa">]><workbook/>');
        $zip->close();

        $this->expectException(XlsxException::class);
        XlsxReader::rows($path);
    }

    public function test_a_writer_without_sheets_is_refused(): void
    {
        $this->expectException(XlsxException::class);
        XlsxWriter::write($this->tempFile(), []);
    }

    public function test_a_truncated_file_gives_a_readable_error(): void
    {
        $path = $this->tempFile();
        XlsxWriter::write($path, [['name' => 'Blad', 'rows' => [['Code'], ['A1']]]]);
        $bytes = (string) file_get_contents($path);
        file_put_contents($path, substr($bytes, 0, (int) (strlen($bytes) * 0.6)));

        $this->expectException(XlsxException::class);
        XlsxReader::rows($path);
    }
}
