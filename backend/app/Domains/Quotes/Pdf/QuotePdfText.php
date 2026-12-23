<?php

namespace App\Domains\Quotes\Pdf;

/**
 * The texts on the quote PDF in Dutch and English (the document language of the customer).
 */
final class QuotePdfText
{
    private const array TEXTS = [
        'nl' => [
            'quote' => 'Offerte', 'to' => 'Offerte aan', 'attn' => 't.a.v.', 'number' => 'Offertenummer', 'date' => 'Datum',
            'valid' => 'Geldig tot', 'about' => 'Betreft', 'reference' => 'Uw referentie', 'customer_vat' => 'Uw btw-nummer',
            'delivery' => 'Afleveradres', 'work_address' => 'Werkadres', 'col_description' => 'Omschrijving', 'col_qty' => 'Aantal', 'col_unit' => 'Eenheid',
            'col_price' => 'Prijs', 'col_discount' => 'Korting', 'col_net' => 'Netto', 'col_vat' => 'Btw', 'col_amount' => 'Bedrag', 'optional' => 'Optie', 'chosen' => 'gekozen',
            'not_chosen' => 'niet gekozen', 'subtotal' => 'Subtotaal excl. btw', 'section_total' => 'Totaal :section',
            'discount' => 'Korting', 'total_excl' => 'Totaal excl. btw', 'vat_over' => 'Btw :rate% over :base', 'total' => 'Totaal incl. btw',
            'deposit' => 'Aanbetaling bij akkoord', 'payment' => 'Betaaltermijn: :days dagen na factuurdatum.', 'terms' => 'Voorwaarden',
            'reverse' => 'Btw verlegd naar de afnemer (btw-nummer :vat).', 'accepted' => 'Akkoord gegeven door :name op :date.',
            'rejected' => 'Afgewezen door :name op :date.', 'signature' => 'Handtekening',
        ],
        'en' => [
            'quote' => 'Quotation', 'to' => 'Quotation for', 'attn' => 'attn.', 'number' => 'Quotation number', 'date' => 'Date',
            'valid' => 'Valid until', 'about' => 'Regarding', 'reference' => 'Your reference', 'customer_vat' => 'Your VAT number',
            'delivery' => 'Delivery address', 'work_address' => 'Work address', 'col_description' => 'Description', 'col_qty' => 'Qty', 'col_unit' => 'Unit',
            'col_price' => 'Price', 'col_discount' => 'Discount', 'col_net' => 'Net', 'col_vat' => 'VAT', 'col_amount' => 'Amount', 'optional' => 'Option', 'chosen' => 'chosen',
            'not_chosen' => 'not chosen', 'subtotal' => 'Subtotal excl. VAT', 'section_total' => 'Total :section',
            'discount' => 'Discount', 'total_excl' => 'Total excl. VAT', 'vat_over' => 'VAT :rate% on :base', 'total' => 'Total incl. VAT',
            'deposit' => 'Deposit on acceptance', 'payment' => 'Payment term: :days days after the invoice date.', 'terms' => 'Terms',
            'reverse' => 'VAT reverse-charged to the customer (VAT number :vat).', 'accepted' => 'Accepted by :name on :date.',
            'rejected' => 'Declined by :name on :date.', 'signature' => 'Signature',
        ],
    ];

    public static function get(string $language, string $key): string
    {
        return self::TEXTS[$language][$key] ?? self::TEXTS['nl'][$key] ?? $key;
    }
}
