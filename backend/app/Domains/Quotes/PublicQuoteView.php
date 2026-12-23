<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Mail\MailLayout;
use App\Domains\Mail\MailLogo;
use App\Domains\Settings\Colors;
use App\Domains\Settings\DocumentLayout;

/**
 * The quote as the customer sees it online: by link, in the portal and in Mijn account of the shop. The company details,
 * the logo and the colours are those of the kind of quote (ADR 0175).
 */
final class PublicQuoteView
{
    public function __construct(private readonly InvoiceSettings $invoiceSettings, private readonly MailLayout $layout, private readonly DocumentLayout $documents) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Quote $quote): array
    {
        $profile = $this->invoiceSettings->profile($quote->kind);
        $company = [];
        foreach (['name' => 'company_name', 'address' => 'address', 'email' => 'email', 'phone' => 'phone', 'website' => 'website', 'kvk' => 'kvk', 'vat_number' => 'vat_number', 'iban' => 'iban'] as $key => $field) {
            $company[$key] = $profile[$field] !== '' ? $profile[$field] : null;
        }
        $logo = $this->layout->documentLogo($quote->kind);
        $document = $this->documents->get($quote->kind);

        return QuoteData::public($quote, [
            ...$company,
            'logo_url' => $logo === null ? null : MailLogo::path($logo['hash']),
            // A logo for a coloured band is often white: the page then shows it on a dark band as well.
            'logo_band' => $logo !== null && $logo['band'],
            // Null = no own colour: the page then keeps the colours of the app, as the PDF does.
            'header_color' => Colors::hex($document['headerColor']),
            'accent_color' => Colors::hex($document['accentColor']),
        ]);
    }
}
