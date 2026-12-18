<?php

namespace App\Domains\Invoices\Pdf;

/**
 * The texts on the invoice PDF in Dutch and English (the document language of the customer).
 */
final class InvoicePdfText
{
    private const array TEXTS = [
        'nl' => [
            'invoice' => 'Factuur', 'credit' => 'Creditfactuur', 'draft' => 'concept', 'to' => 'Factuur aan', 'attn' => 't.a.v.',
            'number' => 'Factuurnummer', 'credit_number' => 'Creditnummer', 'date' => 'Datum', 'due' => 'Vervaldatum',
            'credit_of' => 'Crediteert factuur', 'about' => 'Betreft', 'customer_vat' => 'Uw btw-nummer', 'debtor' => 'Debiteurnummer', 'work_order' => 'Werkorder', 'your_quote' => 'Uw offerte',
            'col_description' => 'Omschrijving', 'col_qty' => 'Aantal', 'col_unit' => 'Eenheid', 'col_price' => 'Prijs',
            'col_vat' => 'Btw', 'col_amount' => 'Bedrag', 'subtotal' => 'Subtotaal', 'excl' => 'excl. btw', 'incl' => 'incl. btw',
            'discount' => 'Korting', 'total_excl' => 'Totaal excl. btw', 'vat_over' => 'Btw :rate% over :base', 'total' => 'Totaal',
            'paid' => 'Deze factuur is betaald', 'paid_on' => 'op', 'our_account' => 'onze rekening', 'scan_to_pay' => 'Betaal met uw bankapp', 'scan_to_pay_hint' => 'Scan de QR-code: bedrag en omschrijving staan al ingevuld.', 'continued' => 'vervolg',
            'page' => 'Pagina :page van :count',
        ],
        'en' => [
            'invoice' => 'Invoice', 'credit' => 'Credit note', 'draft' => 'draft', 'to' => 'Invoice to', 'attn' => 'attn.',
            'number' => 'Invoice number', 'credit_number' => 'Credit note number', 'date' => 'Date', 'due' => 'Due date',
            'credit_of' => 'Credits invoice', 'about' => 'Regarding', 'customer_vat' => 'Your VAT number', 'debtor' => 'Customer number', 'work_order' => 'Work order', 'your_quote' => 'Your quote',
            'col_description' => 'Description', 'col_qty' => 'Qty', 'col_unit' => 'Unit', 'col_price' => 'Price',
            'col_vat' => 'VAT', 'col_amount' => 'Amount', 'subtotal' => 'Subtotal', 'excl' => 'excl. VAT', 'incl' => 'incl. VAT',
            'discount' => 'Discount', 'total_excl' => 'Total excl. VAT', 'vat_over' => 'VAT :rate% on :base', 'total' => 'Total',
            'paid' => 'This invoice has been paid', 'paid_on' => 'on', 'our_account' => 'our account', 'scan_to_pay' => 'Pay with your banking app', 'scan_to_pay_hint' => 'Scan the QR code: amount and reference are already filled in.', 'continued' => 'continued',
            'page' => 'Page :page of :count',
        ],
    ];

    public static function get(string $language, string $key): string
    {
        return self::TEXTS[$language][$key] ?? self::TEXTS['nl'][$key] ?? $key;
    }
}
