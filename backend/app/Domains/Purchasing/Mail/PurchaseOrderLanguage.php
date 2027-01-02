<?php

namespace App\Domains\Purchasing\Mail;

/**
 * The fixed texts of the purchase order PDF and mail in Dutch, English and German (Melding: TAK-0022, ADR 0128, as the
 * old app had them). The language follows the field Taal of the supplier; a supplier outside the Netherlands with the
 * default Dutch gets English. Units and pack names are translated where known. Pure functions.
 */
final class PurchaseOrderLanguage
{
    public const array LANGUAGES = ['nl', 'en', 'de'];

    /** Country names (lower case) that mean the Netherlands. */
    private const array DUTCH_COUNTRIES = ['nl', 'nederland', 'netherlands', 'the netherlands', 'holland'];

    /** @var array<string, array<string, string>> */
    private const array TEXTS = [
        'nl' => [
            'purchase_order' => 'Inkooporder', 'to' => 'Aan', 'attn' => 't.a.v.', 'order_number' => 'Ordernummer', 'date' => 'Datum',
            'requested_delivery' => 'Gewenste levering', 'your_reference' => 'Uw referentie', 'our_customer_no' => 'Ons klantnummer',
            'delivery_address' => 'Afleveradres', 'your_item_no' => 'Leverancierscode', 'description' => 'Omschrijving', 'qty' => 'Aantal', 'product_name' => 'Productnaam', 'note' => 'Opmerking',
            'price' => 'Prijs', 'amount' => 'Bedrag', 'total' => 'Totaal excl. btw',
            'unpriced' => 'Regels zonder prijs: graag uw actuele prijs vermelden op de orderbevestiging.',
            'page' => 'Pagina :page van :pages',
            'subject' => 'Inkooporder :number van :company:reference', 'greeting' => 'Beste :name,', 'greeting_fallback' => 'Beste heer/mevrouw,',
            'body' => 'Bijgaand ontvangt u onze inkooporder :number:reference. Wilt u de order bevestigen en de verwachte levertijd doorgeven?',
            'reference' => ' (uw referentie :reference)', 'delivery' => 'Graag afleveren op dit adres:', 'tracking' => 'Is de bestelling onderweg? Vul dan hier de track & trace-link van elk pakket in:', 'closing' => 'Met vriendelijke groet,',
        ],
        'en' => [
            'purchase_order' => 'Purchase order', 'to' => 'To', 'attn' => 'Attn:', 'order_number' => 'Order number', 'date' => 'Date',
            'requested_delivery' => 'Requested delivery', 'your_reference' => 'Your reference', 'our_customer_no' => 'Our customer no.',
            'delivery_address' => 'Delivery address', 'your_item_no' => 'Your item no.', 'description' => 'Description', 'qty' => 'Qty', 'product_name' => 'Product name', 'note' => 'Note',
            'price' => 'Price', 'amount' => 'Amount', 'total' => 'Total excl. VAT',
            'unpriced' => 'Lines without a price: please state your current price on the order confirmation.',
            'page' => 'Page :page of :pages',
            'subject' => 'Purchase order :number from :company:reference', 'greeting' => 'Dear :name,', 'greeting_fallback' => 'Dear Sir or Madam,',
            'body' => 'Please find attached our purchase order :number:reference. Could you please confirm the order and let us know the expected delivery time?',
            'reference' => ' (your reference :reference)', 'delivery' => 'Please deliver to this address:', 'tracking' => 'Once the order has been shipped, please enter the tracking link of each parcel here:', 'closing' => 'Kind regards,',
        ],
        'de' => [
            'purchase_order' => 'Bestellung', 'to' => 'An', 'attn' => 'z. Hd.', 'order_number' => 'Bestellnummer', 'date' => 'Datum',
            'requested_delivery' => 'Gewünschte Lieferung', 'your_reference' => 'Ihre Referenz', 'our_customer_no' => 'Unsere Kundennummer',
            'delivery_address' => 'Lieferadresse', 'your_item_no' => 'Ihre Art.-Nr.', 'description' => 'Beschreibung', 'qty' => 'Menge', 'product_name' => 'Produktname', 'note' => 'Hinweis',
            'price' => 'Preis', 'amount' => 'Betrag', 'total' => 'Gesamt ohne MwSt.',
            'unpriced' => 'Positionen ohne Preis: bitte nennen Sie Ihren aktuellen Preis in der Auftragsbestätigung.',
            'page' => 'Seite :page von :pages',
            'subject' => 'Bestellung :number von :company:reference', 'greeting' => 'Guten Tag :name,', 'greeting_fallback' => 'Sehr geehrte Damen und Herren,',
            'body' => 'anbei erhalten Sie unsere Bestellung :number:reference. Bitte bestätigen Sie die Bestellung und nennen Sie uns die voraussichtliche Lieferzeit.',
            'reference' => ' (Ihre Referenz :reference)', 'delivery' => 'Bitte liefern Sie an diese Adresse:', 'tracking' => 'Sobald die Ware unterwegs ist, tragen Sie bitte hier den Tracking-Link jedes Pakets ein:', 'closing' => 'Mit freundlichen Grüßen',
        ],
    ];

    /** @var array<string, array<string, string>> */
    private const array UNITS = [
        'en' => ['st' => 'pcs', 'stuk' => 'pcs', 'stuks' => 'pcs', 'doos' => 'box', 'zak' => 'bag', 'rol' => 'roll', 'pallet' => 'pallet', 'set' => 'set', 'koker' => 'tube', 'krat' => 'crate', 'emmer' => 'bucket', 'pak' => 'pack', 'blister' => 'blister', 'fles' => 'bottle', 'meter' => 'm', 'm' => 'm', 'kg' => 'kg', 'l' => 'l', 'liter' => 'l', 'pot' => 'jar', 'bos' => 'bundle', 'paar' => 'pair'],
        'de' => ['st' => 'Stk.', 'stuk' => 'Stk.', 'stuks' => 'Stk.', 'doos' => 'Karton', 'zak' => 'Beutel', 'rol' => 'Rolle', 'pallet' => 'Palette', 'set' => 'Set', 'koker' => 'Rohr', 'krat' => 'Kiste', 'emmer' => 'Eimer', 'pak' => 'Packung', 'blister' => 'Blister', 'fles' => 'Flasche', 'meter' => 'm', 'm' => 'm', 'kg' => 'kg', 'l' => 'l', 'liter' => 'l', 'pot' => 'Dose', 'bos' => 'Bund', 'paar' => 'Paar'],
    ];

    /**
     * The language of the order for a supplier: the language that is set; empty = automatic, Dutch for a supplier in
     * the Netherlands (or without a country), otherwise English.
     */
    public static function of(?string $language, ?string $country): string
    {
        $language = strtolower(trim((string) $language));
        if (in_array($language, self::LANGUAGES, true)) {
            return $language;
        }

        return self::isDutch($country) ? 'nl' : 'en';
    }

    /** Whether a country (free text) is the Netherlands; empty counts as the Netherlands. */
    public static function isDutch(?string $country): bool
    {
        $country = strtolower(trim((string) $country));

        return $country === '' || in_array($country, self::DUTCH_COUNTRIES, true);
    }

    /**
     * A fixed text in a language, with `:name` placeholders filled in.
     *
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $language, string $key, array $replace = []): string
    {
        $text = self::TEXTS[$language][$key] ?? self::TEXTS['nl'][$key] ?? $key;
        // Longest names first, so `:reference` is not cut by a shorter placeholder.
        uksort($replace, static fn (string $left, string $right): int => strlen($right) <=> strlen($left));
        foreach ($replace as $name => $value) {
            $text = str_replace(':'.$name, (string) $value, $text);
        }

        return $text;
    }

    /**
     * The keys of a language, for the test that every language has the same texts.
     *
     * @return list<string>
     */
    public static function keys(string $language): array
    {
        return array_keys(self::TEXTS[$language] ?? []);
    }

    /** A unit or pack name in the language; Dutch and unknown words stay as they are. */
    public static function unit(string $unit, string $language): string
    {
        $text = trim($unit);
        $key = rtrim(strtolower($text), '.');

        return self::UNITS[$language][$key] ?? $text;
    }

    /** Cents as euros in the notation of the language ("€ 1.234,50" or "€ 1,234.50"). */
    public static function money(int $cents, string $language): string
    {
        $sign = $cents < 0 ? '-' : '';
        $amount = $language === 'en'
            ? number_format(abs($cents) / 100, 2, '.', ',')
            : number_format(abs($cents) / 100, 2, ',', '.');

        return $sign.'€ '.$amount;
    }

    /** A date (yyyy-mm-dd) as day-month-year in the notation of the language ("5-3-2026", "05/03/2026", "5.3.2026"). */
    public static function day(string $iso, string $language): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) !== 1) {
            return '';
        }

        return match ($language) {
            'en' => $match[3].'/'.$match[2].'/'.$match[1],
            'de' => (int) $match[3].'.'.(int) $match[2].'.'.$match[1],
            default => (int) $match[3].'-'.(int) $match[2].'-'.$match[1],
        };
    }

    /** A quantity with at most three decimals in the notation of the language ("2,5" or "2.5"). */
    public static function quantity(float $value, string $language): string
    {
        $separator = $language === 'en' ? '.' : ',';
        $text = rtrim(rtrim(number_format($value, 3, $separator, ''), '0'), $separator);

        return $text === '' ? '0' : $text;
    }
}
