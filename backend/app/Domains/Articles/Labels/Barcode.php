<?php

namespace App\Domains\Articles\Labels;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Codes for labels (ADR 0111): a QR code (the default, Melding: TAK-0341: a phone camera reads it where a creased 1D
 * sticker fails, error correction H), or a 1D barcode as before: EAN-13 and EAN-8 for the number of the manufacturer,
 * Code 128 for the own article code (same rules as hub/frontend/shared/barcode.js). A 1D code is a string of modules
 * ("1" = black, "0" = white); `bars` turns it into black bars. A QR code is a matrix of dark squares.
 */
final class Barcode
{
    /** Longest text in a Code 128 on a label (longer gets too narrow to read). */
    public const int CODE128_MAX = 40;

    /** Longest text in a QR code on a label (a longer one gets a denser code that a small label cannot print readable). */
    public const int QR_MAX = 60;

    private const array EAN_LEFT_ODD = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

    /** Parity of the six left digits of an EAN-13 per first digit (O = odd, E = even). */
    private const array EAN13_PARITY = ['OOOOOO', 'OOEOEE', 'OOEEOE', 'OOEEEO', 'OEOOEE', 'OEEOOE', 'OEEEOO', 'OEOEOE', 'OEOEEO', 'OEEOEO'];

    /** Code 128: per value (0-106) the widths of bar, space, bar, space, bar, space (stop: seven widths). */
    private const array CODE128 = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const int START_B = 104;

    private const int START_C = 105;

    private const int CODE_B = 100;

    private const int CODE_C = 99;

    private const int STOP = 106;

    /** The check digit of an EAN: digits from the right alternately x3 and x1, topped up to a ten. */
    public static function checkDigit(string $digits): int
    {
        $sum = 0;
        $length = strlen($digits);
        for ($i = 0; $i < $length; $i++) {
            $sum += (int) $digits[$length - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    /** A valid EAN-13 or EAN-8 without spaces and dashes (a UPC-A of 12 digits becomes an EAN-13), or null. */
    public static function cleanEan(?string $value): ?string
    {
        $digits = str_replace([' ', '-'], '', trim((string) $value));
        if (preg_match('/^[0-9]+$/', $digits) !== 1) {
            return null;
        }
        if (strlen($digits) === 12) {
            $digits = '0'.$digits;
        }
        if (strlen($digits) !== 8 && strlen($digits) !== 13) {
            return null;
        }

        return self::checkDigit(substr($digits, 0, -1)) === (int) substr($digits, -1) ? $digits : null;
    }

    /** The modules of a valid EAN-13 or EAN-8 (95 or 67 modules, without white space around it). */
    public static function encodeEan(string $ean): string
    {
        $digits = array_map('intval', str_split($ean));
        $right = static fn (int $digit): string => strtr(self::EAN_LEFT_ODD[$digit], '01', '10');
        if (count($digits) === 8) {
            $left = implode('', array_map(static fn (int $digit): string => self::EAN_LEFT_ODD[$digit], array_slice($digits, 0, 4)));

            return '101'.$left.'01010'.implode('', array_map($right, array_slice($digits, 4))).'101';
        }
        $parity = self::EAN13_PARITY[$digits[0]];
        $left = '';
        foreach (array_slice($digits, 1, 6) as $index => $digit) {
            $left .= $parity[$index] === 'O' ? self::EAN_LEFT_ODD[$digit] : strrev($right($digit));
        }

        return '101'.$left.'01010'.implode('', array_map($right, array_slice($digits, 7))).'101';
    }

    /** Whether the text can be a Code 128 here (plain characters 32-126, not too long). */
    public static function code128Fits(string $text): bool
    {
        return $text !== '' && strlen($text) <= self::CODE128_MAX && preg_match('/^[\x20-\x7e]+$/', $text) === 1;
    }

    /**
     * The values (0-106) of a Code 128 with start, check and stop. Four or more digits in a row go in set C (two
     * digits per character), the rest in set B.
     *
     * @return list<int>
     */
    public static function code128Values(string $text): array
    {
        $values = [];
        $set = null;
        $index = 0;
        $length = strlen($text);
        while ($index < $length) {
            $run = 0;
            while ($index + $run < $length && ctype_digit($text[$index + $run])) {
                $run++;
            }
            if ($run >= 4 || ($set === 'C' && $run >= 2)) {
                if ($set !== 'C') {
                    $values[] = $set === null ? self::START_C : self::CODE_C;
                }
                $set = 'C';
                for ($pair = 0; $pair < intdiv($run, 2); $pair++) {
                    $values[] = (int) substr($text, $index, 2);
                    $index += 2;
                }
            } else {
                if ($set !== 'B') {
                    $values[] = $set === null ? self::START_B : self::CODE_B;
                }
                $set = 'B';
                $values[] = ord($text[$index]) - 32;
                $index++;
            }
        }
        $sum = 0;
        foreach ($values as $position => $value) {
            $sum += $value * ($position === 0 ? 1 : $position);
        }
        $values[] = $sum % 103;
        $values[] = self::STOP;

        return $values;
    }

    /** The modules of a Code 128 (text must fit, see `code128Fits`). */
    public static function encodeCode128(string $text): string
    {
        $modules = '';
        foreach (self::code128Values($text) as $value) {
            foreach (str_split(self::CODE128[$value]) as $position => $width) {
                $modules .= str_repeat($position % 2 === 0 ? '1' : '0', (int) $width);
            }
        }

        return $modules;
    }

    /**
     * The code of an article. `$prefer` is `auto` (a QR code of the EAN when valid, else of the own article code),
     * `ean` (a 1D EAN, only with a valid EAN) or `code128` (a 1D Code 128 of the article code). A scanner reads a QR
     * and a 1D code as the same text, so both kinds find the same article.
     *
     * @return array{type: string, text: string, modules: string, matrix: list<list<bool>>}|null
     */
    public static function forArticle(?string $ean, string $code, string $prefer = 'auto'): ?array
    {
        $clean = self::cleanEan($ean);
        $code = trim($code);
        if ($prefer === 'auto') {
            $text = $clean ?? ($code !== '' && strlen($code) <= self::QR_MAX && preg_match('/^[\x20-\x7e]+$/', $code) === 1 ? $code : null);

            return $text === null ? null : ['type' => 'qr', 'text' => $text, 'modules' => '', 'matrix' => self::qrMatrix($text)];
        }
        if ($prefer !== 'code128' && $clean !== null) {
            return ['type' => strlen($clean) === 8 ? 'ean8' : 'ean13', 'text' => $clean, 'modules' => self::encodeEan($clean), 'matrix' => []];
        }
        if ($prefer !== 'ean' && self::code128Fits($code)) {
            return ['type' => 'code128', 'text' => $code, 'modules' => self::encodeCode128($code), 'matrix' => []];
        }

        return null;
    }

    /**
     * The dark squares of a QR code, row by row (true = dark), without the white border. Error correction H: a label
     * that is creased or scratched still reads.
     *
     * @return list<list<bool>>
     */
    public static function qrMatrix(string $text): array
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::H(), 'ISO-8859-1')->getMatrix();
        $rows = [];
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The black bars of a code: start and width in modules.
     *
     * @return list<array{start: int, width: int}>
     */
    public static function bars(string $modules): array
    {
        $bars = [];
        $start = -1;
        $length = strlen($modules);
        for ($index = 0; $index <= $length; $index++) {
            if ($index < $length && $modules[$index] === '1') {
                $start = $start < 0 ? $index : $start;
            } elseif ($start >= 0) {
                $bars[] = ['start' => $start, 'width' => $index - $start];
                $start = -1;
            }
        }

        return $bars;
    }
}
