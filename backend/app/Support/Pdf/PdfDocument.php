<?php

namespace App\Support\Pdf;

/**
 * A small PDF writer without dependencies: A4 pages with text in the standard fonts (regular and bold), rectangles,
 * lines and PNG images (the logo). Enough for the documents of the app (count statements, later invoices); no PDF
 * library needed. Coordinates are in points with (0, 0) top left, as in hub/backend/src/verkoop/pdf.js.
 */
final class PdfDocument
{
    public const float A4_WIDTH = 595.28;

    public const float A4_HEIGHT = 841.89;

    private readonly PdfFont $font;

    /** @var list<list<string>> drawing operations per page */
    private array $pages = [];

    private int $current = -1;

    /** @var list<array{name: string, image: PngImage, source: string}> */
    private array $images = [];

    /** The page is A4 unless another size (in points) is given, for instance a label. */
    public function __construct(private readonly string $title = '', private readonly string $author = '', bool $serif = false, private readonly float $pageWidth = self::A4_WIDTH, private readonly float $pageHeight = self::A4_HEIGHT)
    {
        $this->font = new PdfFont($serif);
    }

    public function width(): float
    {
        return $this->pageWidth;
    }

    public function height(): float
    {
        return $this->pageHeight;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /** Starts a new page; drawing goes there from now on. */
    public function addPage(): void
    {
        $this->pages[] = [];
        $this->current = count($this->pages) - 1;
    }

    /** Goes back to an earlier page (0 = first), e.g. to add page numbers afterwards. */
    public function setPage(int $index): void
    {
        $this->current = $index;
    }

    public function textWidth(string $text, float $size, bool $bold = false): float
    {
        return $this->font->width($text, $size, $bold);
    }

    /**
     * @return list<string>
     */
    public function wrap(string $text, float $width, float $size, bool $bold = false): array
    {
        return $this->font->wrap($text, $width, $size, $bold);
    }

    /**
     * Writes a line of text. `$x` is the left edge, the right edge or the middle, depending on `$align`.
     *
     * @param  'left'|'right'|'center'  $align
     */
    public function text(string $text, float $x, float $top, float $size = 10, bool $bold = false, string $color = '#1d2733', string $align = 'left'): void
    {
        $codes = PdfFont::encode($text);
        if ($codes === []) {
            return;
        }
        $width = $this->textWidth($text, $size, $bold);
        $startX = match ($align) {
            'right' => $x - $width,
            'center' => $x - $width / 2,
            default => $x,
        };
        $this->draw(sprintf(
            'BT /%s %s Tf %s rg %s %s Td (%s) Tj ET',
            $bold ? 'F2' : 'F1',
            self::number($size),
            self::rgb($color),
            self::number($startX),
            self::number($this->pageHeight - ($top + $size * 0.8)),
            self::escape($codes),
        ));
    }

    /** Draws a rectangle, filled and/or with a border. */
    public function rect(float $x, float $top, float $width, float $height, ?string $fill = null, ?string $stroke = null, float $lineWidth = 0.6): void
    {
        $operations = [];
        if ($fill !== null) {
            $operations[] = self::rgb($fill).' rg';
        }
        if ($stroke !== null) {
            $operations[] = self::rgb($stroke).' RG '.self::number($lineWidth).' w';
        }
        $paint = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $operations[] = sprintf('%s %s %s %s re %s', self::number($x), self::number($this->pageHeight - ($top + $height)), self::number($width), self::number($height), $paint);
        $this->draw('q '.implode(' ', $operations).' Q');
    }

    /** Draws a line. */
    public function line(float $x1, float $top1, float $x2, float $top2, string $color = '#d0d6de', float $width = 0.6): void
    {
        $this->draw(sprintf(
            'q %s RG %s w %s %s m %s %s l S Q',
            self::rgb($color),
            self::number($width),
            self::number($x1),
            self::number($this->pageHeight - $top1),
            self::number($x2),
            self::number($this->pageHeight - $top2),
        ));
    }

    /** Places a PNG image; the same image is in the file once. False when the format is not supported. */
    public function image(string $png, float $x, float $top, float $width, float $height): bool
    {
        $found = null;
        foreach ($this->images as $entry) {
            if ($entry['source'] === $png) {
                $found = $entry;
            }
        }
        if ($found === null) {
            $parsed = PngImage::parse($png);
            if ($parsed === null) {
                return false;
            }
            $found = ['name' => 'Im'.(count($this->images) + 1), 'image' => $parsed, 'source' => $png];
            $this->images[] = $found;
        }
        $this->draw(sprintf(
            'q %s 0 0 %s %s %s cm /%s Do Q',
            self::number($width),
            self::number($height),
            self::number($x),
            self::number($this->pageHeight - ($top + $height)),
            $found['name'],
        ));

        return true;
    }

    /** The PDF file: objects, cross-reference table and trailer. */
    public function output(): string
    {
        /** @var list<string> $objects the finished objects, numbered from 1 */
        $objects = [];
        $add = static function (string $body) use (&$objects): int {
            $objects[] = $body;

            return count($objects);
        };
        $stream = static fn (string $dict, string $data): string => $dict.' /Length '.strlen($data)." >>\nstream\n".$data."\nendstream";

        // Objects 1 and 2 (catalog and page tree) are filled in at the end.
        $add('');
        $add('');
        $fontRegular = $add('<< /Type /Font /Subtype /Type1 /BaseFont /'.$this->font->baseName(false).' /Encoding /WinAnsiEncoding >>');
        $fontBold = $add('<< /Type /Font /Subtype /Type1 /BaseFont /'.$this->font->baseName(true).' /Encoding /WinAnsiEncoding >>');
        $imageRefs = [];
        foreach ($this->images as $entry) {
            $image = $entry['image'];
            $base = '<< /Type /XObject /Subtype /Image /Width '.$image->width.' /Height '.$image->height.' /BitsPerComponent 8 /Filter /FlateDecode';
            $mask = '';
            if ($image->alpha !== null) {
                $maskId = $add($stream($base.' /ColorSpace /DeviceGray', $image->alpha));
                $mask = ' /SMask '.$maskId.' 0 R';
            }
            $id = $add($stream($base.' /ColorSpace /DeviceRGB'.$mask, $image->color));
            $imageRefs[] = '/'.$entry['name'].' '.$id.' 0 R';
        }
        $kids = [];
        foreach ($this->pages as $operations) {
            $content = $add($stream('<< /Filter /FlateDecode', (string) gzcompress(implode("\n", $operations))));
            $kids[] = $add(sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Contents %d 0 R /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >>%s >> >>',
                self::number($this->pageWidth),
                self::number($this->pageHeight),
                $content,
                $fontRegular,
                $fontBold,
                $imageRefs === [] ? '' : ' /XObject << '.implode(' ', $imageRefs).' >>',
            ));
        }
        $objects[0] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $id): string => $id.' 0 R', $kids)).'] /Count '.count($kids).' >>';
        $info = $add('<< /Title ('.self::escape(PdfFont::encode($this->title)).') /Author ('.self::escape(PdfFont::encode($this->author)).') /Producer (Aquatech) >>');

        $file = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $index => $body) {
            $offsets[] = strlen($file);
            $file .= ($index + 1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($file);
        $file .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $file .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }

        return $file.'trailer'."\n<< /Size ".(count($objects) + 1).' /Root 1 0 R /Info '.$info." 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    private function draw(string $operation): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current][] = $operation;
    }

    /** A number with at most two decimals. */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }

    /** A colour as PDF values: `#rrggbb` becomes three numbers between 0 and 1 (black for an invalid colour). */
    private static function rgb(string $hex): string
    {
        $value = preg_match('/^#?([0-9a-f]{6})$/i', $hex, $match) === 1 ? (int) hexdec($match[1]) : 0;

        return implode(' ', array_map(static fn (int $channel): string => self::number($channel / 255), [($value >> 16) & 255, ($value >> 8) & 255, $value & 255]));
    }

    /**
     * The content of a PDF text string: brackets and backslash escaped, other special characters octal.
     *
     * @param  list<int>  $codes
     */
    private static function escape(array $codes): string
    {
        $text = '';
        foreach ($codes as $code) {
            $text .= match (true) {
                $code === 40, $code === 41, $code === 92 => '\\'.chr($code),
                $code < 32, $code > 126 => '\\'.str_pad(decoct($code), 3, '0', STR_PAD_LEFT),
                default => chr($code),
            };
        }

        return $text;
    }
}
