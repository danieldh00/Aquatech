<?php

namespace App\Domains\Settings;

use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PngImage;

/**
 * A PDF document with the header and footer of the organisation (Beheer > Documentopmaak): logo, band or plain
 * header, colours, font, company details and page numbers. A document asks for a new page with `newPage()` (the
 * header is drawn, the content starts below it) and ends with `output()` (the footers with page numbers go on).
 */
final class FramedDocument
{
    public const float MARGIN = 42.0;

    public readonly PdfDocument $pdf;

    private bool $first = true;

    /**
     * @param  array<string, bool|int|string>  $layout
     * @param  array{navy: string, green: string, greenSoft: string, teal: string, text: string, muted: string, line: string}  $palette
     * @param  array{name: string, address: string, phone: string, email: string, website: string, kvk: string, vat_number: string}  $company
     */
    public function __construct(
        private readonly string $title,
        private readonly array $layout,
        public readonly array $palette,
        private readonly array $company,
    ) {
        $this->pdf = new PdfDocument($title, $company['name'], $layout['font'] === 'serif');
    }

    /** The right edge of the content. */
    public function rightEdge(): float
    {
        return $this->pdf->width() - self::MARGIN;
    }

    /** The lowest point of the content (above the footer). */
    public function bottom(): float
    {
        return $this->pdf->height() - 64;
    }

    /** Starts a page with the header; returns where the content begins. */
    public function newPage(): float
    {
        $this->pdf->addPage();
        $top = $this->drawHeader($this->first) + 24;
        $this->first = false;

        return $top;
    }

    /**
     * Puts the footer with page numbers on every page and returns the PDF file.
     *
     * @param  (\Closure(int, int): string)|null  $pageText  The page number in another language (page, pages); default Dutch.
     */
    public function output(?\Closure $pageText = null): string
    {
        $pages = $this->pdf->pageCount();
        $details = array_filter([
            $this->company['name'],
            $this->company['kvk'] !== '' ? 'KvK '.$this->company['kvk'] : '',
            $this->company['vat_number'] !== '' ? 'BTW '.$this->company['vat_number'] : '',
        ]);
        for ($index = 0; $index < $pages; $index++) {
            $this->pdf->setPage($index);
            $this->drawFooter(implode(' · ', $details), $pages > 1 ? ($pageText !== null ? $pageText($index + 1, $pages) : 'Pagina '.($index + 1).' van '.$pages) : '');
        }

        return $this->pdf->output();
    }

    /**
     * The logo for this layout: the own PNG, else the standard white logo on a band; a plain header without an own
     * logo has none (the company name is printed instead).
     *
     * @return array{bytes: string, ratio: float}|null
     */
    private function logo(): ?array
    {
        if ($this->layout['logoMode'] === 'none') {
            return null;
        }
        $bytes = '';
        if ($this->layout['logoMode'] === 'custom' && is_string($this->layout['logo']) && DocumentLayout::validLogo($this->layout['logo'])) {
            $bytes = (string) base64_decode(substr($this->layout['logo'], strlen('data:image/png;base64,')), true);
        }
        if ($bytes === '' && $this->layout['headerStyle'] === 'band') {
            $bytes = (string) file_get_contents(resource_path('pdf/logo-white.png'));
        }
        $size = PngImage::size($bytes);

        return $size === null ? null : ['bytes' => $bytes, 'ratio' => $size['width'] / $size['height']];
    }

    /** Draws the header; returns its height. */
    private function drawHeader(bool $first): float
    {
        $pdf = $this->pdf;
        $right = $this->rightEdge();
        $band = $this->layout['headerStyle'] === 'band';
        $logoHeight = (int) $this->layout['logoHeight'];
        $logoHeight = $first ? $logoHeight : max(16, (int) round($logoHeight * 0.65));
        $height = $logoHeight + ($first ? 52 : 26);
        $ink = $band ? '#ffffff' : $this->palette['text'];
        $softInk = $band ? '#ffffff' : $this->palette['muted'];
        $logoOnLeft = $this->layout['logoPosition'] === 'left';
        if ($band) {
            $pdf->rect(0, 0, $pdf->width(), $height, fill: $this->palette['navy']);
        } else {
            $pdf->line(self::MARGIN, $height, $right, $height, $this->palette['navy'], 1.6);
        }

        $logo = $this->logo();
        $logoDrawn = false;
        if ($logo !== null) {
            $width = min($logoHeight * $logo['ratio'], ($right - self::MARGIN) * 0.45);
            $drawnHeight = $width / $logo['ratio'];
            $logoDrawn = $pdf->image($logo['bytes'], $logoOnLeft ? self::MARGIN : $right - $width, ($height - $drawnHeight) / 2, $width, $drawnHeight);
        }
        if (! $logoDrawn) {
            $pdf->text($this->company['name'], $logoOnLeft ? self::MARGIN : $right, $height / 2 - 8, 16, true, $ink, $logoOnLeft ? 'left' : 'right');
        }

        $detailsX = $logoOnLeft ? $right : self::MARGIN;
        $align = $logoOnLeft ? 'right' : 'left';
        if ($first && $this->layout['showCompanyInHeader'] === true) {
            $lines = array_values(array_filter(array_map('trim', [
                ...(preg_split('/\r?\n/', $this->company['address']) ?: []),
                implode(' · ', array_filter([$this->company['phone'], $this->company['email']])),
                $this->company['website'],
            ]), static fn (string $line): bool => $line !== ''));
            $lineTop = 16.0;
            if ($logoDrawn) {
                $pdf->text($this->company['name'], $detailsX, $lineTop, 10, true, $ink, $align);
            } else {
                $lineTop = 4.0;
            }
            foreach (array_slice($lines, 0, 5) as $line) {
                $lineTop += 12.5;
                $pdf->text($line, $detailsX, $lineTop, 8.5, false, $softInk, $align);
            }
        } elseif (! $first) {
            $pdf->text($this->title.' (vervolg)', $detailsX, 20, 10, true, $ink, $align);
        }

        return $height;
    }

    /** Draws the footer on the current page: accent line, own text, company line and page number. */
    private function drawFooter(string $companyLine, string $pageLabel): void
    {
        $pdf = $this->pdf;
        $right = $this->rightEdge();
        $pageHeight = $pdf->height();
        $pdf->line(self::MARGIN, $pageHeight - 46, $right, $pageHeight - 46, $this->palette['teal'], 1.2);
        $footerText = is_string($this->layout['footerText']) ? $this->layout['footerText'] : '';
        $lines = [
            ...($footerText !== '' ? array_slice($pdf->wrap($footerText, $right - self::MARGIN - 70, 7.5), 0, 2) : []),
            ...($this->layout['footerCompanyInfo'] === true && $companyLine !== '' ? [$companyLine] : []),
        ];
        foreach ($lines as $index => $line) {
            $pdf->text($line, self::MARGIN, $pageHeight - 40 + $index * 9.5, 7.5, false, $this->palette['muted']);
        }
        if ($this->layout['pageNumbers'] === true && $pageLabel !== '') {
            $pdf->text($pageLabel, $right, $pageHeight - 40, 7.5, false, $this->palette['muted'], 'right');
        }
    }
}
