<?php

namespace App\Support\Pdf;

/**
 * The standard fonts every PDF reader has (Helvetica = `sans`, Times = `serif`; regular and bold), so nothing is
 * embedded. Holds the character widths (from the AFM files, per 1000 units, characters 32..126) and turns text into
 * WinAnsi codes, so é, ë and € work. Taken over from hub/backend/src/verkoop/pdf.js.
 */
final class PdfFont
{
    private const array SANS_REGULAR = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556,
        556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722,
        667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833,
        556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const array SANS_BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556,
        556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722,
        667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889,
        611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    private const array SERIF_REGULAR = [250, 333, 408, 500, 500, 833, 778, 180, 333, 333, 500, 564, 250, 333, 250, 278, 500, 500, 500, 500, 500, 500, 500, 500,
        500, 500, 278, 278, 564, 564, 564, 444, 921, 722, 667, 667, 722, 611, 556, 722, 722, 333, 389, 722, 611, 889, 722, 722, 556, 722, 667,
        556, 611, 722, 722, 944, 722, 722, 611, 333, 278, 333, 469, 500, 333, 444, 500, 444, 500, 444, 333, 500, 500, 278, 278, 500, 278, 778,
        500, 500, 500, 500, 333, 389, 278, 500, 500, 722, 500, 500, 444, 480, 200, 480, 541];

    private const array SERIF_BOLD = [250, 333, 555, 500, 500, 1000, 833, 278, 333, 333, 500, 570, 250, 333, 250, 278, 500, 500, 500, 500, 500, 500, 500, 500,
        500, 500, 333, 333, 570, 570, 570, 500, 930, 722, 667, 722, 722, 667, 611, 778, 778, 389, 500, 778, 667, 944, 722, 778, 611, 778, 722,
        556, 667, 722, 722, 1000, 722, 722, 667, 333, 278, 333, 581, 500, 333, 500, 556, 444, 556, 444, 333, 500, 556, 278, 333, 556, 278, 833,
        556, 500, 556, 556, 444, 389, 333, 556, 500, 722, 500, 500, 444, 394, 220, 394, 520];

    /** Unicode => WinAnsi for 0x80..0x9F; 0xA0..0xFF is the same as Latin-1. */
    private const array WIN_ANSI = [0x20AC => 0x80, 0x201A => 0x82, 0x201E => 0x84, 0x2026 => 0x85, 0x2018 => 0x91, 0x2019 => 0x92,
        0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97, 0x2122 => 0x99];

    /** Characters without a WinAnsi code that look like a plain one. */
    private const array SUBSTITUTES = [0x2212 => 0x2D, 0x00A0 => 0x20, 0x202F => 0x20, 0x2009 => 0x20, 0x2010 => 0x2D, 0x2011 => 0x2D, 0x09 => 0x20];

    /** Accented letter (WinAnsi 0xC0..0xFF) => the plain letter whose width it has. */
    private const array ACCENT_BASE = [
        0xC0 => 65, 0xC1 => 65, 0xC2 => 65, 0xC3 => 65, 0xC4 => 65, 0xC5 => 65, 0xC7 => 67, 0xC8 => 69, 0xC9 => 69, 0xCA => 69, 0xCB => 69,
        0xCC => 73, 0xCD => 73, 0xCE => 73, 0xCF => 73, 0xD1 => 78, 0xD2 => 79, 0xD3 => 79, 0xD4 => 79, 0xD5 => 79, 0xD6 => 79, 0xD9 => 85,
        0xDA => 85, 0xDB => 85, 0xDC => 85, 0xDD => 89, 0xE0 => 97, 0xE1 => 97, 0xE2 => 97, 0xE3 => 97, 0xE4 => 97, 0xE5 => 97, 0xE7 => 99,
        0xE8 => 101, 0xE9 => 101, 0xEA => 101, 0xEB => 101, 0xEC => 105, 0xED => 105, 0xEE => 105, 0xEF => 105, 0xF1 => 110, 0xF2 => 111,
        0xF3 => 111, 0xF4 => 111, 0xF5 => 111, 0xF6 => 111, 0xF9 => 117, 0xFA => 117, 0xFB => 117, 0xFC => 117, 0xFD => 121, 0xFF => 121,
    ];

    public function __construct(public readonly bool $serif = false) {}

    /** The name of the base font in the PDF. */
    public function baseName(bool $bold): string
    {
        return $this->serif ? ($bold ? 'Times-Bold' : 'Times-Roman') : ($bold ? 'Helvetica-Bold' : 'Helvetica');
    }

    /**
     * Text as WinAnsi codes; what is not in the set becomes a question mark.
     *
     * @return list<int>
     */
    public static function encode(string $text): array
    {
        $codes = [];
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($characters === false ? [] : $characters as $character) {
            $point = mb_ord($character, 'UTF-8');
            $point = self::SUBSTITUTES[$point] ?? $point;
            if ($point >= 32 && $point <= 126 || $point >= 0xA0 && $point <= 0xFF) {
                $codes[] = $point;
            } elseif (isset(self::WIN_ANSI[$point])) {
                $codes[] = self::WIN_ANSI[$point];
            } elseif ($point >= 32) {
                $codes[] = 63;
            }
        }

        return $codes;
    }

    /** The width of a text in points. */
    public function width(string $text, float $size, bool $bold = false): float
    {
        $total = 0;
        foreach (self::encode($text) as $code) {
            $total += $this->charWidth($code, $bold);
        }

        return $total * $size / 1000;
    }

    /**
     * Breaks text into lines that fit the width (also at hard line breaks); a word that is too long is cut.
     *
     * @return list<string>
     */
    public function wrap(string $text, float $width, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $text) ?: [] as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $next = $line === '' ? $word : $line.' '.$word;
                if ($this->width($next, $size, $bold) <= $width) {
                    $line = $next;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                $pieces = $this->width($word, $size, $bold) > $width ? $this->breakWord($word, $width, $size, $bold) : [$word];
                $line = (string) array_pop($pieces);
                array_push($lines, ...$pieces);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Cuts a word that is too wide into pieces that fit (one character is measured once).
     *
     * @return non-empty-list<string>
     */
    private function breakWord(string $word, float $width, float $size, bool $bold): array
    {
        $pieces = [];
        $piece = '';
        $pieceWidth = 0.0;
        foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $characterWidth = $this->width($character, $size, $bold);
            if ($piece !== '' && $pieceWidth + $characterWidth > $width) {
                $pieces[] = $piece;
                $piece = '';
                $pieceWidth = 0.0;
            }
            $piece .= $character;
            $pieceWidth += $characterWidth;
        }
        $pieces[] = $piece;

        return $pieces;
    }

    private function charWidth(int $code, bool $bold): int
    {
        $widths = $this->serif ? ($bold ? self::SERIF_BOLD : self::SERIF_REGULAR) : ($bold ? self::SANS_BOLD : self::SANS_REGULAR);
        if ($code >= 32 && $code <= 126) {
            return $widths[$code - 32];
        }
        if (isset(self::ACCENT_BASE[$code])) {
            return $widths[self::ACCENT_BASE[$code] - 32];
        }

        return match (true) {
            $code === 0x97 => 1000,
            $code === 0x95, $code === 0xB7 => $bold ? 350 : 278,
            default => 556,
        };
    }
}
