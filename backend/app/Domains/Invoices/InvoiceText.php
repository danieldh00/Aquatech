<?php

namespace App\Domains\Invoices;

/**
 * Dutch texts of the invoices for the screen and the messages of the API.
 */
final class InvoiceText
{
    private const array TEXTS = [
        'not_draft' => 'Deze factuur is al definitief en kan niet meer worden gewijzigd; maak een creditfactuur.',
        'already_final' => 'Deze factuur is al definitief.',
        'instalment_too_much' => 'De klant is voor deze offerte al volledig gefactureerd, bijvoorbeeld via de bestelling. Verwijder deze termijnfactuur.',
        'deposit_too_much' => 'De klant is voor deze offerte al volledig gefactureerd, bijvoorbeeld via de bestelling. Verwijder deze aanbetalingsfactuur.',
        'changed_elsewhere' => 'Deze factuur is intussen gewijzigd, bijvoorbeeld door een collega of door nieuw meerwerk. Laad de factuur opnieuw en voer je wijziging nog een keer in.',
        'no_customer' => 'Vul de naam van de klant in.',
        'no_lines' => 'Een factuur zonder regels kan niet definitief worden.',
        'mail_not_configured' => 'Er is geen mailserver ingesteld (Beheer > Koppelingen > Microsoft 365).',
        'draft_first' => 'Maak de factuur eerst definitief.',
        'nothing_to_remind' => 'Voor deze factuur gaan geen herinneringen uit: hij is al betaald of het is een creditfactuur.',
        'final_delete' => 'Een definitieve factuur kan niet weg (bewaarplicht); maak een creditfactuur.',
        'draft_credit' => 'Een concept kun je gewoon aanpassen of verwijderen.',
        'credit_credit' => 'Een creditfactuur kun je niet crediteren.',
        'fully_credited' => 'Factuur :number is al volledig gecrediteerd.',
        'credit_too_much' => 'Deze creditfactuur komt samen met de eerdere creditfacturen boven het bedrag van factuur :number.',
        'credit_qty_too_much' => 'Van :code wordt meer gecrediteerd dan op factuur :number stond.',
        'paid_online' => 'Deze factuur is online betaald. Zet je hem terug op openstaand, dan kan de klant hem opnieuw betalen en krijgt hij weer herinneringen.',
        'reverse_needs_customer' => 'Btw verleggen kan alleen voor een gekozen klant met een btw-nummer uit een ander EU-land dat bij VIES als geldig is gecontroleerd.',
        'reverse_note' => 'Btw verlegd naar afnemer (btw-nummer :vat); intracommunautaire levering of dienst.',
        'reverse_note_en' => 'VAT reverse charged to the customer (VAT number :vat); intra-Community supply.',
        'unknown_customer' => 'Deze klant bestaat niet (meer).',
        'unknown_article' => 'Een artikel op regel :line bestaat niet.',
        'no_email' => 'Vul een e-mailadres in.',
        'web_order_line' => 'Verzendkosten (:method)',
        'deposit_deducted' => 'Af: aanbetaling offerte :number (:rate% btw)',
        'erase_open_invoice' => 'Factuur :number: nog :amount open.',
        'shipping_pickup' => 'afhalen',
    ];

    /**
     * @param  array<string, string|int>  $values
     */
    public static function get(string $key, array $values = []): string
    {
        $text = self::TEXTS[$key] ?? $key;
        foreach ($values as $name => $value) {
            $text = str_replace(':'.$name, (string) $value, $text);
        }

        return $text;
    }
}
