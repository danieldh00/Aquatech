<?php

namespace Tests\Support;

/**
 * Reads a workbook built by XlsxWriter in tests: the sheet names and the inline-string cells of a row.
 */
final class WorkbookText
{
    /**
     * @return list<string> sheet names in workbook order
     */
    public static function sheetNames(string $bytes): array
    {
        preg_match_all('/<sheet name="([^"]*)"/', self::part($bytes, 'xl/workbook.xml'), $found);

        return array_map(static fn (string $name): string => html_entity_decode($name, ENT_QUOTES | ENT_XML1), $found[1]);
    }

    /**
     * The text cells of the first row (the header) of sheet number $sheet (1-based).
     *
     * @return list<string>
     */
    public static function header(string $bytes, int $sheet = 1): array
    {
        $xml = self::part($bytes, 'xl/worksheets/sheet'.$sheet.'.xml');
        preg_match('/<row[^>]*>(.*?)<\/row>/s', $xml, $row);
        preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $row[1] ?? '', $cells);

        return array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_XML1), $cells[1]);
    }

    /**
     * Every text cell of sheet number $sheet (1-based), header included.
     *
     * @return list<string>
     */
    public static function texts(string $bytes, int $sheet = 1): array
    {
        preg_match_all('/<t[^>]*>(.*?)<\/t>/s', self::part($bytes, 'xl/worksheets/sheet'.$sheet.'.xml'), $cells);

        return array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_XML1), $cells[1]);
    }

    private static function part(string $bytes, string $name): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents((string) $file, $bytes);
        $zip = new \ZipArchive;
        $zip->open((string) $file);
        $content = (string) $zip->getFromName($name);
        $zip->close();
        unlink((string) $file);

        return $content;
    }
}
