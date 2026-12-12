<?php

namespace App\Support\Pdf;

/**
 * A small PDF writer without dependencies, ported from the old app (hub/backend/src/verkoop/pdf.js): A4 pages with
 * text in the standard fonts Helvetica (sans) or Times (serif), regular and bold (WinAnsi, so also é, ë and €),
 * filled rectangles, lines and a PNG image (the logo). Enough for invoices and other business documents; no PDF
 * library needed. Coordinates in points, (0,0) top left.
 */
final class PdfDocument
{
    public const float A4_WIDTH = 595.28;

    public const float A4_HEIGHT = 841.89;

    /** Character widths (per 1000 units) of characters 32..126 from the AFM files. */
    private const array HELVETICA = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556,
        556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722,
        667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833,
        556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const array HELVETICA_BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556,
        556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722,
        667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889,
        611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    private const array TIMES = [250, 333, 408, 500, 500, 833, 778, 180, 333, 333, 500, 564, 250, 333, 250, 278, 500, 500, 500, 500, 500, 500, 500, 500,
        500, 500, 278, 278, 564, 564, 564, 444, 921, 722, 667, 667, 722, 611, 556, 722, 722, 333, 389, 722, 611, 889, 722, 722, 556, 722, 667,
        556, 611, 722, 722, 944, 722, 722, 611, 333, 278, 333, 469, 500, 333, 444, 500, 444, 500, 444, 333, 500, 500, 278, 278, 500, 278, 778,
        500, 500, 500, 500, 333, 389, 278, 500, 500, 722, 500, 500, 444, 480, 200, 480, 541];

    private const array TIMES_BOLD = [250, 333, 555, 500, 500, 1000, 833, 278, 333, 333, 500, 570, 250, 333, 250, 278, 500, 500, 500, 500, 500, 500, 500, 500,
        500, 500, 333, 333, 570, 570, 570, 500, 930, 722, 667, 722, 722, 667, 611, 778, 778, 389, 500, 778, 667, 944, 722, 778, 611, 778, 722,
        556, 667, 722, 722, 1000, 722, 722, 667, 333, 278, 333, 581, 500, 333, 500, 556, 444, 556, 444, 333, 500, 556, 278, 333, 556, 278, 833,
        556, 500, 556, 556, 444, 389, 333, 556, 500, 722, 500, 500, 444, 394, 220, 394, 520];

    /** Unicode to WinAnsi for 0x80..0x9F; 0xA0..0xFF is the same as Latin-1. */
    private const array WIN_ANSI = [0x20AC => 0x80, 0x201A => 0x82, 0x201E => 0x84, 0x2026 => 0x85, 0x2018 => 0x91, 0x2019 => 0x92,
        0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97, 0x2122 => 0x99];

    /** Characters drawn as a plain look-alike. */
    private const array SUBSTITUTE = [0x2212 => 0x2D, 0x00A0 => 0x20, 0x202F => 0x20, 0x2009 => 0x20, 0x2010 => 0x2D, 0x2011 => 0x2D, 0x09 => 0x20];

    /** @var list<list<string>> */
    private array $pages = [];

    private int $current = -1;

    /** @var list<array{source: string, name: string, image: PngImage}> */
    private array $images = [];

    private readonly bool $serif;

    public function __construct(private readonly string $title = '', private readonly string $author = '', string $font = 'sans')
    {
        $this->serif = $font === 'serif';
    }

    public function addPage(): void
    {
        $this->pages[] = [];
        $this->current = count($this->pages) - 1;
    }

    public function setPage(int $index): void
    {
        $this->current = $index;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Draws one line of text; `top` is the top of the text box.
     *
     * @param  'left'|'right'|'center'  $align
     */
    public function text(string $content, float $x, float $top, float $size = 10, bool $bold = false, string $color = '#1d2733', string $align = 'left'): void
    {
        $codes = self::encode($content);
        if ($codes === []) {
            return;
        }
        $width = $this->textWidth($content, $size, $bold);
        $start = match ($align) {
            'right' => $x - $width,
            'center' => $x - $width / 2,
            default => $x,
        };
        $this->op(sprintf('BT /%s %s Tf %s rg %s %s Td (%s) Tj ET', $bold ? 'F2' : 'F1', self::number($size), self::rgb($color),
            self::number($start), self::number(self::A4_HEIGHT - ($top + $size * 0.8)), self::escape($codes)));
    }

    public function rect(float $x, float $top, float $width, float $height, ?string $fill = null, ?string $stroke = null, float $lineWidth = 0.6): void
    {
        $ops = [];
        if ($fill !== null) {
            $ops[] = self::rgb($fill).' rg';
        }
        if ($stroke !== null) {
            $ops[] = self::rgb($stroke).' RG '.self::number($lineWidth).' w';
        }
        $paint = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $ops[] = sprintf('%s %s %s %s re %s', self::number($x), self::number(self::A4_HEIGHT - ($top + $height)), self::number($width), self::number($height), $paint);
        $this->op('q '.implode(' ', $ops).' Q');
    }

    public function line(float $x1, float $top1, float $x2, float $top2, string $color = '#d0d6de', float $width = 0.6): void
    {
        $this->op(sprintf('q %s RG %s w %s %s m %s %s l S Q', self::rgb($color), self::number($width), self::number($x1),
            self::number(self::A4_HEIGHT - $top1), self::number($x2), self::number(self::A4_HEIGHT - $top2)));
    }

    /** Draws a PNG (8 bit RGB or RGBA); false when the bytes are not such a PNG. */
    public function image(string $png, float $x, float $top, float $width, float $height): bool
    {
        $entry = null;
        foreach ($this->images as $known) {
            if ($known['source'] === $png) {
                $entry = $known;
            }
        }
        if ($entry === null) {
            $image = PngImage::parse($png);
            if ($image === null) {
                return false;
            }
            $entry = ['source' => $png, 'name' => 'Im'.(count($this->images) + 1), 'image' => $image];
            $this->images[] = $entry;
        }
        $this->op(sprintf('q %s 0 0 %s %s %s cm /%s Do Q', self::number($width), self::number($height), self::number($x),
            self::number(self::A4_HEIGHT - ($top + $height)), $entry['name']));

        return true;
    }

    public function textWidth(string $content, float $size, bool $bold = false): float
    {
        $total = 0;
        foreach (self::encode($content) as $code) {
            $total += $this->charWidth($code, $bold);
        }

        return $total * $size / 1000;
    }

    /**
     * Breaks text into lines of at most this width; a newline starts a new line and a word that is too long is cut.
     *
     * @return list<string>
     */
    public function wrap(string $content, float $width, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $content) ?: [] as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $next = $line === '' ? $word : $line.' '.$word;
                if ($this->textWidth($next, $size, $bold) <= $width) {
                    $line = $next;

                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                }
                $pieces = $this->textWidth($word, $size, $bold) > $width ? $this->breakWord($word, $width, $size, $bold) : [$word];
                $line = (string) array_pop($pieces);
                array_push($lines, ...$pieces);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** The finished file. */
    public function output(): string
    {
        /** @var list<string> $objects */
        $objects = ['', ''];
        $add = static function (string $dict, ?string $stream = null) use (&$objects): int {
            $objects[] = $stream === null ? $dict : $dict.' /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";

            return count($objects);
        };
        $fonts = $this->serif ? ['Times-Roman', 'Times-Bold'] : ['Helvetica', 'Helvetica-Bold'];
        $regular = $add("<< /Type /Font /Subtype /Type1 /BaseFont /{$fonts[0]} /Encoding /WinAnsiEncoding >>");
        $bold = $add("<< /Type /Font /Subtype /Type1 /BaseFont /{$fonts[1]} /Encoding /WinAnsiEncoding >>");

        $imageRefs = [];
        foreach ($this->images as $entry) {
            $image = $entry['image'];
            $mask = '';
            if ($image->alpha !== null) {
                $maskId = $add("<< /Type /XObject /Subtype /Image /Width {$image->width} /Height {$image->height} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode", $image->alpha);
                $mask = " /SMask {$maskId} 0 R";
            }
            $id = $add("<< /Type /XObject /Subtype /Image /Width {$image->width} /Height {$image->height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode{$mask}", $image->color);
            $imageRefs[] = "/{$entry['name']} {$id} 0 R";
        }
        $resources = "/Font << /F1 {$regular} 0 R /F2 {$bold} 0 R >>".($imageRefs === [] ? '' : ' /XObject << '.implode(' ', $imageRefs).' >>');

        $kids = [];
        foreach ($this->pages as $operations) {
            $content = $add('<< /Filter /FlateDecode', (string) gzcompress(implode("\n", $operations)));
            $kids[] = $add(sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Contents %d 0 R /Resources << %s >> >>',
                self::number(self::A4_WIDTH), self::number(self::A4_HEIGHT), $content, $resources));
        }
        $objects[0] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $kid): string => "{$kid} 0 R", $kids)).'] /Count '.count($kids).' >>';
        $info = $add(sprintf('<< /Title (%s) /Author (%s) /Producer (AquaTech Hub) >>', self::escape(self::encode($this->title)), self::escape(self::encode($this->author))));

        $output = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($output);
            $number = $index + 1;
            $output .= "{$number} 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($output);
        $output .= 'xref'."\n".'0 '.(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $output .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        return $output.'trailer'."\n".'<< /Size '.(count($objects) + 1)." /Root 1 0 R /Info {$info} 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }

    /**
     * Text to WinAnsi codes; an unknown character becomes "?".
     *
     * @return list<int>
     */
    public static function encode(string $text): array
    {
        $normalized = class_exists(\Normalizer::class) ? \Normalizer::normalize($text) : $text;
        if (! is_string($normalized)) {
            $normalized = $text;
        }
        $codes = [];
        foreach (mb_str_split($normalized) as $character) {
            $code = mb_ord($character);
            $code = self::SUBSTITUTE[$code] ?? $code;
            if (($code >= 32 && $code <= 126) || ($code >= 0xA0 && $code <= 0xFF)) {
                $codes[] = $code;
            } elseif (isset(self::WIN_ANSI[$code])) {
                $codes[] = self::WIN_ANSI[$code];
            } elseif ($code >= 32) {
                $codes[] = 63;
            }
        }

        return $codes;
    }

    private function charWidth(int $code, bool $bold): int
    {
        $widths = $this->serif ? ($bold ? self::TIMES_BOLD : self::TIMES) : ($bold ? self::HELVETICA_BOLD : self::HELVETICA);
        if ($code >= 32 && $code <= 126) {
            return $widths[$code - 32];
        }
        if ($code >= 0xC0 && $code <= 0xFF) {
            // An accented letter is as wide as the letter without accent.
            $base = self::baseLetter($code);
            if ($base !== null) {
                return $widths[$base - 32];
            }
        }

        return match ($code) {
            0x97 => 1000,
            0x95, 0xB7 => $bold ? 350 : 278,
            default => 556,
        };
    }

    private static function baseLetter(int $code): ?int
    {
        $character = mb_chr($code);
        $decomposed = class_exists(\Normalizer::class) ? \Normalizer::normalize($character, \Normalizer::FORM_D) : false;
        if (! is_string($decomposed) || $decomposed === '') {
            return null;
        }
        $base = ord($decomposed[0]);

        return $base >= 32 && $base < 127 ? $base : null;
    }

    /**
     * @return list<string>
     */
    private function breakWord(string $word, float $width, float $size, bool $bold): array
    {
        $pieces = [];
        $piece = '';
        preg_match_all('/\P{M}\p{M}*|\p{M}+/u', $word, $clusters);
        foreach ($clusters[0] as $cluster) {
            if ($piece !== '' && $this->textWidth($piece.$cluster, $size, $bold) > $width) {
                $pieces[] = $piece;
                $piece = '';
            }
            $piece .= $cluster;
        }
        $pieces[] = $piece;

        return $pieces;
    }

    private function op(string $operation): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current][] = $operation;
    }

    /**
     * @param  list<int>  $codes
     */
    private static function escape(array $codes): string
    {
        $out = '';
        foreach ($codes as $code) {
            $out .= match (true) {
                $code === 40, $code === 41, $code === 92 => '\\'.chr($code),
                $code < 32 || $code > 126 => '\\'.str_pad(decoct($code), 3, '0', STR_PAD_LEFT),
                default => chr($code),
            };
        }

        return $out;
    }

    private static function number(float $value): string
    {
        $rounded = round($value, 2);

        return rtrim(rtrim(number_format($rounded, 2, '.', ''), '0'), '.') ?: '0';
    }

    private static function rgb(string $hex): string
    {
        $value = preg_match('/^#?([0-9a-f]{6})$/i', $hex, $match) === 1 ? (int) hexdec($match[1]) : 0;

        return implode(' ', array_map(static fn (int $channel): string => self::number($channel / 255), [($value >> 16) & 255, ($value >> 8) & 255, $value & 255]));
    }
}
