<?php

namespace App\Domains\Settings;

/**
 * Makes the PDF documents of the organisation: the layout (Documentopmaak), the colours of the theme and the company
 * details together. Another domain asks for a document here and draws its content on `FramedDocument::$pdf`.
 */
final class DocumentFrames
{
    private const string GREEN_SOFT = '#e6f4ec';

    public function __construct(
        private readonly DocumentLayout $layout,
        private readonly Theme $theme,
        private readonly CompanyProfile $company,
    ) {}

    /**
     * A new document with the title in the file properties and as the title of continuation pages.
     *
     * @param  string|null  $kind  handel or installatie: the look and company block of that kind; null = no kind of sale
     */
    public function make(string $title, ?string $kind = null): FramedDocument
    {
        return $this->makeWith($title, $this->layout->get($kind), $this->company->get($kind));
    }

    /**
     * A new document in a layout that is not saved yet (the preview in Beheer > Documentopmaak).
     *
     * @param  array<string, bool|int|string>  $layout
     * @param  array{name: string, address: string, phone: string, email: string, website: string, kvk: string, vat_number: string}  $company
     */
    public function makeWith(string $title, array $layout, array $company): FramedDocument
    {
        $colors = $this->theme->colors();
        $headerColor = is_string($layout['headerColor']) && $layout['headerColor'] !== '' ? $layout['headerColor'] : $colors['navy'];
        $accentColor = is_string($layout['accentColor']) && $layout['accentColor'] !== '' ? $layout['accentColor'] : $colors['teal'];

        return new FramedDocument($title, $layout, [
            'navy' => $headerColor,
            'green' => $colors['green'],
            'greenSoft' => self::GREEN_SOFT,
            'teal' => $accentColor,
            'text' => '#1d2733',
            'muted' => '#6b7785',
            'line' => '#d0d6de',
        ], $company);
    }
}
