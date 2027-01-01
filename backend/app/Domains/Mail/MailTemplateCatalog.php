<?php

namespace App\Domains\Mail;

use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Quotes\FollowUp\QuoteFollowUps;
use App\Domains\Quotes\Instalments\InstalmentTexts;
use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Webshop\Accounts\AccountMailText;
use App\Domains\Webshop\Accounts\BusinessDecisionMail;
use App\Domains\Webshop\Orders\OrderCancelledText;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderConfirmationText;
use App\Domains\Webshop\Orders\OrderPaymentReminderText;
use App\Domains\Webshop\Orders\ShipmentText;
use App\Domains\Webshop\Returns\ReturnText;
use App\Domains\Webshop\StockAlerts\StockAlertText;
use App\Domains\WorkOrders\AppointmentMailer;

/**
 * Every mail text that Beheer > Mail-opmaak lets an administrator edit: key, name, group, the built-in text, the
 * {fields} the text may use (with a sample value for the preview) and the fields that must stay in it. The built-in
 * texts are read from the text classes themselves, so there is one truth. Mails whose text is built in code (late
 * payment, notices to the company) or edited elsewhere (quote and invoice mail) are not here.
 *
 * A mail with several versions (Handel and Installatie, or a language each) has one template per version with the same
 * `base`; the screen shows them as one mail with a switch (ADR 0175).
 *
 * @phpstan-type Template array{key: string, base: string, variant: string|null, kind: string|null, group: string, name: string, subject: string, body: string, fields: list<string>, required: list<string>}
 */
final class MailTemplateCatalog
{
    /** Field => [explanation, sample value for the preview]. */
    public const array FIELDS = [
        'klant' => ['De naam van de klant, bijvoorbeeld "Jan Jansen".', 'Jan Jansen'],
        'name' => ['De naam van de klant, bijvoorbeeld "Jan Jansen".', 'Jan Jansen'],
        'bedrijf' => ['De bedrijfsnaam van de afzender.', 'AquaTech Service'],
        'nummer' => ['Het nummer waar de mail over gaat: de bestelling, retour, offerte, werkorder of inkooporder.', 'B-2026-0042'],
        'bedrag' => ['Het totaalbedrag van de bestelling, of van de termijn waar de mail over gaat, inclusief btw.', '€ 123,45'],
        'betaalwijze' => ['Hoe de klant betaalt: het rekeningnummer uit de factuurinstellingen of, als online betalen aan staat, de link om te betalen.', 'Maak € 123,45 over naar NL00 BANK 0123 4567 89 ten name van AquaTech Service, onder vermelding van B-2026-0042.'],
        'termijn' => ['Welke termijn het is, met de omschrijving die bij de offerte is ingevuld.', 'termijn 1 van 3'],
        'factuur' => ['Het nummer van de factuur die bij de termijn hoort.', 'F2026-0042'],
        'vervaldatum' => ['De datum waarop de factuur uiterlijk betaald moet zijn.', '31-12-2026'],
        'link' => ['De persoonlijke link waarop de klant moet klikken. Verplicht in deze mail: zonder werkt de mail niet.', 'voorbeeld.nl/link'],
        'bestelling' => ['De bestelde artikelen: aantal, naam, artikelnummer en prijs per regel (zakelijk excl. btw). Bij een deellevering alleen wat in dit pakket zit.', "Bestelling B-2026-0042\n\n2 × Sproeikop (SPR.1): € 24,00"],
        'levertijd' => ['Een zin met de verwachte levertijd, bijvoorbeeld "Leverbaar in 1-2 werkdagen".', 'Leverbaar in 1-2 werkdagen.'],
        'statuslink' => ['Een zin met de persoonlijke link naar de bestelling, om de status te volgen.', 'Bekijk de status van je bestelling via: voorbeeld.nl/bestelling'],
        'bestellink' => ['Een zin met de link om de bestelling in de webshop te bekijken. Blijft leeg als er geen webadres is ingesteld.', 'Je bestelling bekijken: voorbeeld.nl/bestelling'],
        'reservering' => ['Een zin met de datum waarop de reservering van de artikelen vervalt.', 'We houden de artikelen voor je gereserveerd tot 17 december 2026 om 10:00. '],
        'volgcode' => ['De track & trace-code van het pakket. Leeg bij ophalen en bij een carrier zonder code.', '01234567890123'],
        'volglink' => ['De link waarmee de klant het pakket volgt. Leeg als de carrier geen openbare link heeft.', 'tracking.voorbeeld.nl/01234567890123'],
        'ophaaladres' => ['Het adres waar de bestelling klaarstaat om op te halen.', "AquaTech Service\nVoorbeeldstraat 1\n8071 AB Nunspeet"],
        'backorder' => ['Wat nog niet is meegestuurd: de artikelen die nog nageleverd worden, met de verwachte datum of de levertijd als die bekend is, plus de zin dat de klant bericht krijgt bij de nalevering. Leeg als alles is geleverd; een alinea met alleen dit veld valt dan weg.', "Nog niet geleverd (backorder):\n1 × Magneetventiel (MV.1)"],
        'artikel' => ['De naam van het artikel dat weer op voorraad is.', 'Sproeikop'],
        'code' => ['Het artikelnummer van het artikel.', 'SPR.1'],
        'artikellink' => ['Een zin met de link naar het artikel in de webshop. Leeg als er geen webadres is ingesteld.', "\n\nBekijk het artikel: voorbeeld.nl/artikel"],
        'specificatie' => ['De regels van de retour: retournummer, bestelnummer en per artikel het aantal en de naam.', "Retour R-2026-0007 bij bestelling B-2026-0042\n1 × Sproeikop (SPR.1)"],
        'instructie' => ['Hoe de klant de artikelen terugstuurt (retouradres en vermelden van het retournummer).', 'Stuur de artikelen terug naar het retouradres en vermeld het retournummer in het pakket.'],
        'reden' => ['De reden van afwijzing, zoals de medewerker die bij de retour heeft genoteerd.', 'De artikelen zijn gebruikt.'],
        'over' => ['De titel van de offerte achter het nummer. Leeg als de offerte geen titel heeft.', ' (Beregening achtertuin)'],
        'moment' => ['De datum en tijd, bijvoorbeeld "dinsdag 22 december 2026, 08:00-12:00".', 'dinsdag 22 december 2026, 08:00-12:00'],
        'geldig_tot' => ['De datum tot wanneer de offerte geldig is.', '31-12-2026'],
        'order' => ['Het nummer van de verkooporder die uit de offerte is gemaakt.', 'VO-2026-0042'],
        'titel' => ['De omschrijving van de werkorder.', 'Beregening achtertuin'],
        'aanhef' => ['De aanhef met de contactpersoon van de leverancier, in de taal van de mail.', 'Beste Jan Jansen,'],
        'referentie' => ['De referentie van de leverancier tussen haakjes. Leeg als er geen is.', ' (uw referentie 12345)'],
        'afleveradres' => ['De zin met het afleveradres als de leverancier rechtstreeks levert. Leeg als er geen bezorglocatie is.', "Graag afleveren op dit adres:\nVoorbeeldstraat 1\n8071 AB Nunspeet"],
        'invullink' => ['De zin met de persoonlijke link waarmee de leverancier track & trace invult. Alleen bij een inkooporder voor een klantorder.', "Is de bestelling onderweg? Vul dan hier de track & trace-link van elk pakket in:\nhttps://voorbeeld.nl/app/track"],
        'afhandeling' => ['Wat er met de retour is gebeurd: ontvangen, en als er een creditnota is, het nummer daarvan.', 'We hebben de artikelen van je retour ontvangen.'],
    ];

    /** Sample values that differ for some mails: start of the key => values. */
    private const array SAMPLES = [
        'quote_' => ['nummer' => 'OF-2026-0042', 'link' => 'voorbeeld.nl/offerte'],
        'instalment_' => ['nummer' => 'OF-2026-0042', 'betaalwijze' => 'Maak € 123,45 over naar NL00 BANK 0123 4567 89 ten name van AquaTech Service, onder vermelding van F2026-0042.'],
        'appointment_nl' => ['nummer' => 'WO-2026-0042'],
        'appointment_en' => ['nummer' => 'WO-2026-0042', 'moment' => 'Tuesday 22 December 2026, 08:00-12:00'],
        'purchase_order_nl' => ['nummer' => 'IO-2026-0042'],
        'purchase_order_en' => ['nummer' => 'IO-2026-0042', 'aanhef' => 'Dear Jan Jansen,', 'referentie' => ' (your reference 12345)', 'afleveradres' => "Please deliver to this address:\nVoorbeeldstraat 1\n8071 AB Nunspeet"],
        'purchase_order_de' => ['nummer' => 'IO-2026-0042', 'aanhef' => 'Guten Tag Jan Jansen,', 'referentie' => ' (Ihre Referenz 12345)', 'afleveradres' => "Bitte liefern Sie an diese Adresse:\nVoorbeeldstraat 1\n8071 AB Nunspeet"],
    ];

    /** Mails with a version for Handel and one for Installatie. */
    private const array PER_KIND = ['quote_followup', 'quote_accepted', 'quote_accepted_order', InstalmentTexts::REQUEST, InstalmentTexts::REMINDER];

    /** Mails with a version per language. */
    private const array PER_LANGUAGE = ['appointment' => ['nl', 'en'], 'purchase_order' => ['nl', 'en', 'de']];

    private const array LANGUAGES = ['nl' => 'Nederlands', 'en' => 'Engels', 'de' => 'Duits'];

    private const array NAMES = [
        'quote_followup' => ['Offertes', 'Opvolging van een offerte zonder reactie'],
        'quote_accepted' => ['Offertes', 'Bevestiging na akkoord'],
        'quote_accepted_order' => ['Offertes', 'Bevestiging na akkoord met verkooporder (tekst boven de orderbevestiging)'],
        InstalmentTexts::REQUEST => ['Offertes', 'Betaalverzoek per termijn'],
        InstalmentTexts::REMINDER => ['Offertes', 'Herinnering voor een termijn'],
        'appointment' => ['Planning', 'Afspraak (naar klant)'],
        'purchase_order' => ['Inkoop', 'Inkooporder (naar leverancier)'],
        'account_verify' => ['Webshop: account', 'E-mailadres bevestigen'],
        'account_reset' => ['Webshop: account', 'Nieuw wachtwoord kiezen'],
        'account_invite' => ['Webshop: account', 'Klantaccount uitnodiging'],
        'account_email_change' => ['Webshop: account', 'Nieuw e-mailadres bevestigen'],
        'account_email_change_notice' => ['Webshop: account', 'Melding e-mailadres gewijzigd (oude adres)'],
        'confirmation_paid' => ['Webshop: bestelling', 'Orderbevestiging (online betaald)'],
        'confirmation_account' => ['Webshop: bestelling', 'Orderbevestiging (op rekening)'],
        'confirmation_prepaid' => ['Webshop: bestelling', 'Orderbevestiging (vooraf betalen)'],
        'confirmation_covered' => ['Webshop: bestelling', 'Orderbevestiging (gedekt door de aanbetaling)'],
        'confirmation_received' => ['Webshop: bestelling', 'Betaling ontvangen (vooraf betaald)'],
        'reminder_open' => ['Webshop: bestelling', 'Betalingsherinnering (nog niet betaald)'],
        'reminder_failed' => ['Webshop: bestelling', 'Betalingsherinnering (betaling mislukt)'],
        'reminder_prepaid' => ['Webshop: bestelling', 'Betalingsherinnering (vooraf betalen, na een week)'],
        OrderCancelledText::CANCELLED => ['Webshop: bestelling', 'Bestelling geannuleerd'],
        OrderCancelledText::LAPSED => ['Webshop: bestelling', 'Bestelling vervallen (niet betaald)'],
        'shipment_verzonden_volgcode' => ['Webshop: verzending', 'Verzonden met volgcode'],
        'shipment_verzonden' => ['Webshop: verzending', 'Verzonden zonder volgcode'],
        'shipment_klaar_ophalen' => ['Webshop: verzending', 'Klaar om op te halen'],
        'shipment_deel_verzonden_volgcode' => ['Webshop: verzending', 'Deellevering met volgcode'],
        'shipment_deel_verzonden' => ['Webshop: verzending', 'Deellevering zonder volgcode'],
        'shipment_deel_klaar_ophalen' => ['Webshop: verzending', 'Deellevering klaar om op te halen'],
        'return_aangevraagd' => ['Webshop: retour', 'Retour ontvangen'],
        'return_goedgekeurd' => ['Webshop: retour', 'Retour goedgekeurd'],
        'return_afgewezen' => ['Webshop: retour', 'Retour afgewezen'],
        'return_afgerond' => ['Webshop: retour', 'Retour afgehandeld'],
        'stock_alert' => ['Webshop: overig', 'Artikel weer op voorraad'],
        'business_approved' => ['Webshop: zakelijk account', 'Zakelijk account goedgekeurd'],
        'business_rejected' => ['Webshop: zakelijk account', 'Zakelijk account afgewezen'],
    ];

    /** Fields a mail can fill in that its built-in text does not use. */
    private const array EXTRA_FIELDS = ['quote_accepted' => ['bedrijf'], 'quote_accepted_order' => ['klant', 'bedrijf'], 'appointment' => ['nummer']];

    /** The fields that must stay in the text, or the mail is useless. */
    private const array REQUIRED = [
        'account_verify' => ['link'], 'account_reset' => ['link'], 'account_invite' => ['link'], 'account_email_change' => ['link'],
        'reminder_open' => ['link'], 'reminder_failed' => ['link'], 'reminder_prepaid' => ['betaalwijze'], OrderCancelledText::LAPSED => ['link'], 'quote_followup' => ['link'],
    ];

    /**
     * Every template with its built-in text.
     *
     * @return list<Template>
     */
    public static function all(): array
    {
        /** @var array<string, array{subject: string, body: string}> $defaults */
        $defaults = [];
        foreach (AccountMailText::TEMPLATES as $kind => $text) {
            $defaults['account_'.$kind] = $text;
        }
        $defaults['confirmation_paid'] = ['subject' => OrderConfirmationText::SUBJECT, 'body' => OrderConfirmationText::BODY_PAID];
        $defaults['confirmation_account'] = ['subject' => OrderConfirmationText::SUBJECT, 'body' => OrderConfirmationText::BODY_ON_ACCOUNT];
        $defaults['confirmation_prepaid'] = ['subject' => OrderConfirmationText::SUBJECT, 'body' => OrderConfirmationText::BODY_PREPAID];
        $defaults['confirmation_covered'] = ['subject' => OrderConfirmationText::SUBJECT, 'body' => OrderConfirmationText::BODY_COVERED];
        $defaults['confirmation_received'] = ['subject' => OrderConfirmationText::SUBJECT, 'body' => OrderConfirmationText::BODY_RECEIVED];
        $defaults['reminder_open'] = ['subject' => OrderPaymentReminderText::SUBJECT, 'body' => OrderPaymentReminderText::BODY_OPEN];
        $defaults['reminder_failed'] = ['subject' => OrderPaymentReminderText::SUBJECT, 'body' => OrderPaymentReminderText::BODY_FAILED];
        $defaults['reminder_prepaid'] = ['subject' => OrderPaymentReminderText::SUBJECT, 'body' => OrderPaymentReminderText::BODY_PREPAID];
        foreach (OrderCancelledText::TEXTS as $kind => $text) {
            $defaults[$kind] = $text;
        }
        foreach (ShipmentText::TYPES as $type => $text) {
            $defaults['shipment_'.$type] = $text;
        }
        foreach (ReturnText::TYPES as $type => $text) {
            $defaults['return_'.$type] = $text;
        }
        $defaults['stock_alert'] = ['subject' => StockAlertText::SUBJECT, 'body' => StockAlertText::BODY];
        foreach (['approved', 'rejected'] as $decision) {
            $defaults['business_'.$decision] = BusinessDecisionMail::builtIn($decision === 'approved');
        }

        $defaults['quote_followup'] = QuoteFollowUps::TEXTS['nl'];
        $defaults['quote_accepted'] = QuoteDecisionNotifier::TEXTS['nl'];
        $defaults['quote_accepted_order'] = ['subject' => OrderConfirmations::QUOTE_SUBJECT, 'body' => OrderConfirmations::QUOTE_BODY];
        foreach (InstalmentTexts::TEXTS as $key => $texts) {
            $defaults[$key] = $texts['nl'];
        }
        foreach (self::PER_LANGUAGE['appointment'] as $language) {
            $defaults['appointment_'.$language] = ['subject' => AppointmentMailer::TEXTS[$language]['subject'], 'body' => AppointmentMailer::TEXTS[$language]['body']];
        }
        foreach (self::PER_LANGUAGE['purchase_order'] as $language) {
            $defaults['purchase_order_'.$language] = PurchaseOrderMailer::builtIn($language);
        }

        $templates = [];
        foreach (self::NAMES as $base => [$group, $name]) {
            foreach (self::versions($base) as $key => [$variant, $kind]) {
                // Without an own text Installatie uses the text of Handel, so that is its default.
                $text = $kind === DocumentLayout::INSTALLATION ? MailTexts::resolve($base, $defaults[$base]) : $defaults[$key];
                $fields = self::fields($defaults[$kind === null ? $key : $base]);
                $templates[] = [
                    'key' => $key, 'base' => $base, 'variant' => $variant, 'kind' => $kind, 'group' => $group, 'name' => $name,
                    'subject' => $text['subject'], 'body' => $text['body'], 'fields' => array_values(array_unique([...$fields, ...self::EXTRA_FIELDS[$base] ?? []])), 'required' => self::REQUIRED[$base] ?? [],
                ];
            }
        }

        return $templates;
    }

    /**
     * The versions of a mail: key => [label, kind of sale].
     *
     * @return array<string, array{string|null, string|null}>
     */
    private static function versions(string $base): array
    {
        if (in_array($base, self::PER_KIND, true)) {
            return [$base => ['Handel', DocumentLayout::TRADE], $base.MailTexts::INSTALLATION_SUFFIX => ['Installatie', DocumentLayout::INSTALLATION]];
        }
        $versions = [];
        foreach (self::PER_LANGUAGE[$base] ?? [] as $language) {
            $versions[$base.'_'.$language] = [self::LANGUAGES[$language], null];
        }

        return $versions !== [] ? $versions : [$base => [null, null]];
    }

    /**
     * @param  array{subject: string, body: string}  $text
     * @return list<string>
     */
    private static function fields(array $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text['subject']."\n".$text['body'], $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * One template, or null for an unknown key.
     *
     * @return Template|null
     */
    public static function find(string $key): ?array
    {
        foreach (self::all() as $template) {
            if ($template['key'] === $key) {
                return $template;
            }
        }

        return null;
    }

    /**
     * The sample values for the preview of a template.
     *
     * @return array<string, string>
     */
    public static function samples(string $key = ''): array
    {
        $samples = array_map(static fn (array $field): string => $field[1], self::FIELDS);
        foreach (self::SAMPLES as $start => $values) {
            $samples = str_starts_with($key, $start) ? [...$samples, ...$values] : $samples;
        }

        return $samples;
    }
}
