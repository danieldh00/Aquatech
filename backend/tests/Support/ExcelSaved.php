<?php

namespace Tests\Support;

use App\Support\Spreadsheet\ZipReader;
use App\Support\Spreadsheet\ZipWriter;

/**
 * A workbook as Excel itself saves it: every number cell with seventeen digits, so 14,95 becomes
 * "14.949999999999999" and 0,07 "7.0000000000000007E-2" (Melding: TAK-0522).
 */
final class ExcelSaved
{
    public static function again(string $bytes): string
    {
        $old = new ZipReader($bytes);
        $new = new ZipWriter;
        $parts = ['xl/workbook.xml', 'xl/_rels/workbook.xml.rels'];
        for ($sheet = 1; $old->has('xl/worksheets/sheet'.$sheet.'.xml'); $sheet++) {
            $parts[] = 'xl/worksheets/sheet'.$sheet.'.xml';
        }
        foreach ($parts as $part) {
            $new->add($part, (string) preg_replace_callback('/<v>(-?[\d.]+)<\/v>/', static fn (array $match): string => '<v>'.self::stored((float) $match[1]).'</v>', (string) $old->read($part)));
        }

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
