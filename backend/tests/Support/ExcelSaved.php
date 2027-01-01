<?php

namespace Tests\Support;

use App\Support\Spreadsheet\ZipReader;
use App\Support\Spreadsheet\ZipWriter;

/**
 * A workbook as Excel itself saves it: every number cell of the first sheet with seventeen digits, so 14,95 becomes
 * "14.949999999999999" and 0,07 "7.0000000000000007E-2" (Melding: TAK-0522).
 */
final class ExcelSaved
{
    public static function again(string $bytes): string
    {
        $old = new ZipReader($bytes);
        $new = new ZipWriter;
        foreach (['xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/worksheets/sheet1.xml'] as $part) {
            $new->add($part, (string) preg_replace_callback('/<v>(-?[\d.]+)<\/v>/', static fn (array $match): string => '<v>'.self::stored((float) $match[1]).'</v>', (string) $old->read($part)));
        }

        return $new->build();
    }

    /** The same workbook with every number cell shown in a format, such as "d-mmm" for a typed 5-10. */
    public static function withFormat(string $bytes, string $format): string
    {
        $old = new ZipReader($bytes);
        $new = new ZipWriter;
        foreach (['xl/workbook.xml', 'xl/_rels/workbook.xml.rels'] as $part) {
            $new->add($part, (string) $old->read($part));
        }
        $new->add('xl/worksheets/sheet1.xml', (string) preg_replace('/<c r="([A-Z]+\d+)"(?: s="\d+")?><v>/', '<c r="$1" s="1"><v>', (string) $old->read('xl/worksheets/sheet1.xml')));
        $new->add('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="'.htmlspecialchars($format, ENT_XML1 | ENT_QUOTES).'"/></numFmts>'
            .'<cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>');

        return $new->build();
    }

    /** The text Excel stores for a number. */
    public static function stored(float $number): string
    {
        if (abs($number) >= 0.1 || $number === 0.0) {
            return sprintf('%.17G', $number);
        }
        [$mantissa, $exponent] = explode('E', sprintf('%.16E', $number));

        return rtrim(rtrim($mantissa, '0'), '.').'E'.(int) $exponent;
    }
}
