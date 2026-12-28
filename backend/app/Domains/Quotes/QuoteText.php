<?php

namespace App\Domains\Quotes;

/**
 * Dutch texts of the quotes for the screen and the messages of the API.
 */
final class QuoteText
{
    private const array TEXTS = [
        'locked' => 'Deze offerte is geaccordeerd en ligt vast. Maak een kopie om iets te wijzigen.',
        'status_refused' => 'Deze statuswijziging kan niet vanuit :status.',
        'confirm_required' => 'Deze offerte is geaccordeerd. Vul het offertenummer :number in om hem toch te verwijderen.',
        'has_invoice' => 'Er hangt een factuur aan deze offerte; verwijderen kan niet. Archiveer hem.',
        'has_work_order' => 'Er hangt een werkorder aan deze offerte; verwijderen kan niet. Archiveer hem of verwijder eerst de werkorder.',
        'too_large' => 'De uren of het bedrag van :what zijn te groot. Controleer de aantallen, tijden en prijzen.',
        'plan_not_visible' => 'Dit plan bestaat niet of is niet zichtbaar voor u.',
        'trade_articles_only' => 'Regel :line past niet op een offerte Handel: die heeft alleen artikelen. Kies een artikel of zet de soort offerte op Installatie.',
        'prices_concept_only' => 'Prijzen bijwerken kan alleen op een concept. Zet de offerte eerst terug naar concept.',
        'no_plan' => 'Deze offerte hangt niet aan een plan.',
        'plan_gone' => 'Het plan van deze offerte bestaat niet meer of is niet zichtbaar voor u.',
        'unknown_customer' => 'Deze klant bestaat niet (meer).',
        'reverse_needs_customer' => 'Btw verleggen kan alleen voor een gekozen klant met een btw-nummer uit een ander EU-land dat bij VIES als geldig is gecontroleerd.',
        'no_email' => 'Vul een e-mailadres in.',
        'no_lines' => 'Een offerte zonder regels kan niet worden verstuurd.',
        'no_customer' => 'Vul de naam van de klant in.',
        'not_accepted' => 'Alleen van een geaccordeerde offerte kan een factuur worden gemaakt.',
        'already_invoiced' => 'Van deze offerte is al een factuur gemaakt.',
        'deposit_draft' => 'Een aanbetalings- of termijnfactuur van deze offerte is nog een concept. Maak hem eerst definitief of verwijder hem.',
        'nothing_to_invoice' => 'Er is niets te factureren: er staan geen regels op deze offerte, of alles gaat al via de verkooporder.',
        'no_deposit' => 'Deze offerte heeft geen aanbetaling.',
        'no_instalments' => 'Deze offerte heeft geen betaalmomenten, of is nog niet geaccordeerd.',
        'instalments_total' => 'De termijnen moeten samen precies 100% zijn, en elke termijn meer dan 0%.',
        'unknown_moment' => 'Dit betaalmoment bestaat niet (meer). Kies een ander moment.',
        'instalment_invoiced' => 'Termijn :number is al gefactureerd: percentage en moment liggen vast.',
        'instalment_settled' => 'Er is niets meer te vragen voor deze termijn: het bedrag van de offerte is al gefactureerd.',
        'instalment_date' => 'Kies een datum voor deze termijn.',
        'instalment_date_missing' => 'Een termijn met "Op datum" heeft nog geen datum. Vul die in bij de betaalmomenten.',
        'extras_open' => 'Er is nog meerwerk waar niet over beslist is.',
        'deposit_exists' => 'De aanbetalingsfactuur van deze offerte bestaat al.',
        'answered' => 'Op deze offerte is al gereageerd.',
        'not_open' => 'Deze offerte staat niet open voor een reactie.',
        'expired' => 'Deze offerte is verlopen. Neem contact op voor een nieuwe offerte.',
        'changed' => 'De offerte is intussen gewijzigd. Bekijk de nieuwe versie en geef daarna opnieuw antwoord.',
        'changed_elsewhere' => 'Deze offerte is intussen gewijzigd, bijvoorbeeld door een collega of in een ander tabblad. Laad de offerte opnieuw en voer je laatste wijziging nog een keer in.',
        'name_required' => 'Vul uw naam in.',
        'terms_required' => 'Ga akkoord met de voorwaarden.',
        'signature_required' => 'Zet uw handtekening.',
        'mail_not_configured' => 'Er is geen mailserver ingesteld (Beheer > Koppelingen > Microsoft 365).',
        'no_public_url' => 'Er is geen openbaar adres van de app ingesteld (Beheer > Instellingen); zonder dat adres kan er geen link naar de klant.',
        'deposit_line' => 'Aanbetaling offerte :number (:rate% btw)',
        'deposit_line_en' => 'Deposit quote :number (:rate% VAT)',
        'instalment_line' => 'Termijn :position van :count, offerte :number (:rate% btw)',
        'instalment_line_en' => 'Instalment :position of :count, quote :number (:rate% VAT)',
        'instalment_minus' => 'Af: gefactureerde termijnen offerte :number (:rate% btw)',
        'instalment_minus_en' => 'Less: invoiced instalments quote :number (:rate% VAT)',
        'deposit_minus' => 'Af: aanbetaling offerte :number (:rate% btw)',
        'deposit_minus_en' => 'Less: deposit quote :number (:rate% VAT)',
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
