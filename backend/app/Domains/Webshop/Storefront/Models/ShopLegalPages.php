<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The default texts of the shop's legal pages (legal-pages.js and cookie-notice.js of the old storefront): terms and
 * conditions, privacy statement, cookie statement and right of withdrawal (with the model form). The shop shows them
 * at /pagina/<slug>/ until Beheer publishes an own page with the same slug; that one goes first. The cookie statement
 * names only the services the shop really uses. Melding: TAK-0183.
 *
 * @phpstan-import-type Policy from ShopPolicyPage
 *
 * @phpstan-type Contact array<string, mixed>
 * @phpstan-type Services array{analytics: bool, clarity: bool, ads?: bool, tagManager?: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}
 */
final class ShopLegalPages
{
    /** Slugs of the legal pages, in the order of the footer. */
    public const SLUGS = ['algemene-voorwaarden', 'privacyverklaring', 'cookieverklaring', 'herroepingsrecht'];

    /** Title of each legal page (also for the links in the footer). */
    public const TITLES = ['algemene-voorwaarden' => 'Algemene voorwaarden', 'privacyverklaring' => 'Privacyverklaring', 'cookieverklaring' => 'Cookieverklaring', 'herroepingsrecht' => 'Herroepingsrecht'];

    /**
     * The default page for a slug, with the company facts filled in, as the storefront's legalDefaults gave it.
     *
     * @param  string  $slug  The slug from the address.
     * @param  Contact  $contact  The contact facts from Beheer (site.contact).
     * @param  Services  $services  What the shop uses (cookieServicesOf in storefront.js).
     * @param  Policy|null  $policy  Where the texts about returns and withdrawal are and the cooling-off days (null: as without own texts).
     * @return array{slug: string, title: string, description: string, body: string}|null Null for another slug.
     */
    public static function page(string $slug, array $contact, array $services, ?array $policy = null): ?array
    {
        $policy ??= ShopPolicyPage::of([], '');

        return match ($slug) {
            'algemene-voorwaarden' => ['slug' => $slug, 'title' => 'Algemene voorwaarden', 'description' => 'De algemene voorwaarden van Aquatechshop.nl.', 'body' => self::terms($contact, $policy)],
            'privacyverklaring' => ['slug' => $slug, 'title' => 'Privacyverklaring', 'description' => 'Hoe Aquatechshop.nl omgaat met je persoonsgegevens.', 'body' => self::privacy($contact, $services)],
            'cookieverklaring' => ['slug' => $slug, 'title' => 'Cookieverklaring', 'description' => 'Welke cookies en diensten Aquatechshop.nl gebruikt, waarvoor en hoe lang.', 'body' => ShopCookieNotice::body($contact, $services)],
            'herroepingsrecht' => ['slug' => $slug, 'title' => 'Herroepingsrecht', 'description' => 'Je bedenktijd en het modelformulier voor herroeping bij Aquatechshop.nl.', 'body' => self::withdrawal($contact, $policy['days'])],
            default => null,
        };
    }

    /**
     * The terms and conditions.
     *
     * @param  Contact  $contact  The contact facts from Beheer.
     * @param  Policy  $policy  Where the texts about returns and withdrawal are and the cooling-off days.
     */
    private static function terms(array $contact, array $policy): string
    {
        return '<p>Deze voorwaarden gelden voor elk aanbod van en elke overeenkomst met Aquatechshop.nl. Door te bestellen ga je akkoord met deze voorwaarden.</p>
<h2>1. Wie zijn wij</h2><p>'
            .self::companyLines($contact)
            .'</p>
<h2>2. Aanbod en prijzen</h2><p>Alle aanbiedingen zijn vrijblijvend zolang het artikel op voorraad is. Typefouten en kennelijke vergissingen binden ons niet. De prijzen op de webshop zijn voor consumenten inclusief btw. Zakelijke klanten zien en betalen de prijzen exclusief btw, waarna de btw bij het afrekenen wordt opgeteld of, voor een levering aan een btw-plichtige in een ander EU-land, wordt verlegd. De verzendkosten staan bij het afrekenen vermeld voordat je bestelt.</p>
<h2>3. Overeenkomst</h2><p>De overeenkomst komt tot stand op het moment dat je de bestelling plaatst. Je ontvangt direct een bevestiging per e-mail. Wij mogen een bestelling weigeren, bijvoorbeeld als een artikel niet leverbaar blijkt. Dan laten we het je zo snel mogelijk weten.</p>
<h2>4. Levering</h2><p>Wij leveren aan het adres dat je bij het afrekenen opgeeft, via DPD, of je haalt de bestelling zelf op bij ons afhaaladres. Genoemde levertijden zijn indicatief. Bij overschrijding heb je recht op ontbinding nadat je ons schriftelijk een redelijke termijn hebt gegeven om alsnog te leveren. Het risico op beschadiging of verlies gaat over op jou zodra je de artikelen hebt ontvangen.</p>
<h2>5. Betaling</h2><p>Je betaalt je bestelling vooraf, online bij het afrekenen of per bankoverschrijving. Na het bestellen zie je het bedrag, ons rekeningnummer en het bestelnummer dat je bij de overschrijving vermeldt; die gegevens staan ook in je bevestiging. We maken je bestelling klaar zodra je betaling binnen is. Met een zakelijke klant kunnen we afspreken dat die op rekening bestelt. Je ontvangt dan een factuur per e-mail en betaalt die binnen de termijn die op de factuur staat. Is een factuur over de vervaldatum, of is het afgesproken maximale openstaande bedrag bereikt, dan betaal je een nieuwe bestelling vooraf. Blijft betaling van een factuur uit, dan mogen wij na een herinnering wettelijke rente en incassokosten in rekening brengen.</p>
<h2>6. Herroepingsrecht</h2><p>Een consument mag een bestelling binnen '
            .$policy['days']
            .' dagen na ontvangst zonder opgave van reden herroepen. Alles hierover staat op de pagina <a href="'
            .self::escape(ShopPolicyPage::replacesWithdrawal($policy) ? '../../'.$policy['withdrawal'] : '../herroepingsrecht/')
            .'">'.(ShopPolicyPage::replacesWithdrawal($policy) ? 'Verzenden en retourneren' : 'Herroepingsrecht').'</a>, met het modelformulier. Zakelijke klanten hebben geen herroepingsrecht.</p>
<h2>7. Conformiteit en garantie</h2><p>Wij staan ervoor in dat de artikelen aan de overeenkomst beantwoorden en geschikt zijn voor normaal gebruik. Gelden er fabrieksgaranties, dan lopen die via de fabrikant. Constateer je een gebrek, meld het ons dan binnen een redelijke termijn nadat je het hebt ontdekt, bij voorkeur met foto\'s.</p>
<h2>8. Aansprakelijkheid</h2><p>Onze aansprakelijkheid is beperkt tot de directe schade en tot ten hoogste het factuurbedrag van de betreffende bestelling, behalve bij opzet of grove nalatigheid van onze kant. Voor consumenten blijven de dwingende wettelijke rechten onverminderd gelden.</p>
<h2>9. Klachten</h2><p>Heb je een klacht? Mail of bel ons, dan reageren wij binnen 14 dagen inhoudelijk.</p>
<h2>10. Toepasselijk recht</h2><p>Op deze voorwaarden en alle overeenkomsten is Nederlands recht van toepassing. Geschillen worden voorgelegd aan de bevoegde rechter in Nederland, tenzij de wet voor een consument anders bepaalt.</p>';
    }

    /**
     * The privacy statement; the measuring line follows the analytics services that are on.
     *
     * @param  Contact  $contact  The contact facts from Beheer.
     * @param  Services  $services  What the shop uses.
     */
    private static function privacy(array $contact, array $services): string
    {
        $tools = array_values(array_filter([$services['analytics'] ? 'Google Analytics' : '', $services['clarity'] ? 'Microsoft Clarity' : '']));
        $processors = $services['analytics'] && $services['clarity'] ? 'Google en Microsoft verwerken' : ($services['analytics'] ? 'Google verwerkt' : 'Microsoft verwerkt');
        $advertising = ShopCookieNotice::advertises($services);
        $measuring = $tools !== []
            ? '<li><strong>Analytisch</strong> (alleen met jouw toestemming): we meten anoniem hoe de webshop wordt gebruikt, met '.implode(' en ', $tools).'.'
                .($services['clarity'] ? ' Clarity maakt schermopnames en heatmaps; alles wat je in een invoerveld typt wordt gemaskeerd.' : '')
                .' Zonder toestemming laden we niets van '.(count($tools) > 1 ? 'deze partijen' : 'deze partij').' en worden er geen analytische cookies geplaatst. Intrekken van je toestemming verwijdert de cookies weer. '
                .$processors.' deze gegevens in onze opdracht; gegevens kunnen buiten de EU worden verwerkt.'.($advertising ? '' : ' Advertentiecookies gebruiken we niet.').'</li>'
            : '<li>We gebruiken op dit moment geen analytische diensten en plaatsen geen analytische '.($advertising ? 'cookies' : 'of advertentiecookies').'.</li>';
        if ($advertising) {
            $measuring .= '<li><strong>Marketing</strong> (alleen met jouw toestemming): we meten met Google Ads of onze advertenties werken en laten advertenties zien die bij je passen. '
                .'Van een bestelling geven we het bestelnummer, het bedrag en de artikelen door, nooit je naam, adres, e-mailadres of telefoonnummer. '
                .'Zonder toestemming laden we hiervoor niets en worden er geen advertentiecookies geplaatst. Google kan deze gegevens buiten de EU verwerken en ook voor eigen doelen gebruiken.</li>';
        }

        return '<p>Aquatechshop.nl gaat zorgvuldig om met je persoonsgegevens. In deze verklaring lees je welke gegevens we gebruiken en waarom.</p>
<h2>Verwerkingsverantwoordelijke</h2><p>'
            .self::companyLines($contact)
            .'</p>
<h2>Welke gegevens en waarvoor</h2>
<ul><li><strong>Account en bestelling</strong>: naam, bedrijfsnaam, e-mailadres, telefoonnummer, afleveradres, btw-nummer (zakelijk) en wat je bestelt. Dit gebruiken we om je bestelling te leveren, te factureren en je te informeren over de levering. Grondslag: uitvoering van de overeenkomst.</li>
<li><strong>Facturen en boekhouding</strong>: factuurgegevens bewaren we zeven jaar, omdat de belastingwet dat verplicht.</li>
<li><strong>Retouren en klantcontact</strong>: gegevens die je ons stuurt bij een retour of vraag, om die af te handelen.</li>
<li><strong>Beveiliging</strong>: je IP-adres gebruiken we kortstondig om misbruik en overbelasting van de webshop tegen te gaan. Grondslag: gerechtvaardigd belang.</li></ul>
<h2>Met wie delen we gegevens</h2><p>Alleen met partijen die nodig zijn voor de bestelling: DPD (bezorging, met je naam, adres en eventueel telefoonnummer en e-mailadres), onze boekhoudsoftware en onze hosting- en e-mailleveranciers. Met hen hebben we afspraken over het beveiligen van je gegevens. We verkopen geen gegevens.</p>
<h2>Cookies en meten</h2><p>Per dienst en per cookie staat alles in onze <a href="../cookieverklaring/">cookieverklaring</a>. Bij je eerste bezoek vragen we wat we mogen gebruiken. Je kunt je keuze altijd wijzigen of intrekken via <em>Cookie-instellingen</em> onderaan elke pagina; weigeren is net zo makkelijk als accepteren. We bewaren je keuze, met de datum en de versie van deze tekst, in je browser.</p>
<ul><li><strong>Noodzakelijk</strong> (geen toestemming nodig): een cookie met je winkelwagen, een cookie waarmee <em>Verder winkelen</em> naar de laatst bekeken lijst terugkeert (verdwijnt als je de browser sluit), de inlogsessie en, als je als gast bestelt, een cookie waarmee je je bestelling kunt bekijken.</li>
'
            .$measuring
            .'</ul>
<h2>Je rechten</h2><p>Je kunt ons vragen om inzage in, correctie of verwijdering van je gegevens, om beperking van de verwerking, of om overdracht ervan. Verwijderen kan niet voor gegevens die we wettelijk moeten bewaren. Mail ons via '
            .self::escape(self::orText($contact, 'email', 'het adres hierboven'))
            .'; we reageren binnen een maand. Ben je het niet eens met hoe we met je gegevens omgaan, dan kun je een klacht indienen bij de Autoriteit Persoonsgegevens (autoriteitpersoonsgegevens.nl).</p>';
    }

    /**
     * The right of withdrawal with the model form.
     *
     * @param  Contact  $contact  The contact facts from Beheer.
     * @param  int  $days  The cooling-off days of the settings; the terms for sending back and paying back are the legal 14.
     */
    private static function withdrawal(array $contact, int $days): string
    {
        return '<p>Dit gaat over bestellingen van consumenten. Zakelijke klanten hebben geen herroepingsrecht.</p>
<h2>Bedenktijd van '
            .$days
            .' dagen</h2><p>Je mag een bestelling binnen '
            .$days
            .' dagen na ontvangst zonder opgave van reden herroepen. De termijn begint de dag nadat jij (of een door jou aangewezen derde) de artikelen hebt ontvangen. Bestelde je meerdere artikelen die apart worden bezorgd, dan begint de termijn bij het laatste artikel.</p>
<h2>Zo doe je dat</h2><p>Log in op je account, open de bestelling onder <em>Mijn bestellingen</em> en kies <em>Retour aanvragen</em>. Je kunt ook het modelformulier hieronder invullen en mailen naar '
            .self::escape(self::orText($contact, 'email', 'ons e-mailadres'))
            .'. Na goedkeuring ontvang je van ons het retouradres. Stuur de artikelen binnen '
            .'14'
            .' dagen nadat je hebt herroepen terug, ongebruikt en het liefst in de originele verpakking.</p>
<h2>Kosten en terugbetaling</h2><p>De kosten van het terugsturen zijn voor jou. Wij betalen het aankoopbedrag, inclusief de standaard verzendkosten van de heenzending, binnen '
            .'14'
            .' dagen terug nadat wij je herroeping hebben ontvangen. We mogen wachten met terugbetalen tot we de artikelen terug hebben of je hebt aangetoond dat je ze hebt teruggestuurd. De terugbetaling verwerken we met een creditnota bij je factuur.</p>
<h2>Waardevermindering</h2><p>Is het artikel meer gebruikt dan nodig om de aard en werking vast te stellen, dan kunnen wij de waardevermindering op de terugbetaling in mindering brengen.</p>
<h2>Uitzonderingen</h2><p>Geen herroepingsrecht bestaat bij artikelen die wij voor jou op maat maken of naar jouw wens samenstellen, en bij artikelen die door hun aard niet kunnen worden teruggestuurd of snel kunnen bederven.</p>
<h2>Modelformulier voor herroeping</h2>
<p>(Vul dit formulier alleen in en stuur het terug als je de overeenkomst wilt herroepen.)</p>
<blockquote><p>Aan: '
            .self::companyLines($contact)
            .'</p>
<p>Ik/Wij (*) deel(en) u hierbij mede dat ik/wij (*) onze overeenkomst betreffende de verkoop van de volgende producten herroep(en): ........................................</p>
<p>Besteld op (*) / ontvangen op (*): ........................</p>
<p>Bestelnummer: ........................</p>
<p>Naam consument(en): ........................</p>
<p>Adres consument(en): ........................</p>
<p>Handtekening van consument(en) (alleen wanneer dit formulier op papier wordt ingediend): ........................</p>
<p>Datum: ........................</p>
<p>(*) Doorhalen wat niet van toepassing is.</p></blockquote>';
    }

    /**
     * The company facts as HTML lines for in the texts.
     *
     * @param  Contact  $contact  The contact facts from Beheer.
     */
    public static function companyLines(array $contact): string
    {
        $kvk = $contact['kvk'] ?? null;
        $lines = ['Aquatechshop.nl (AquaTech Service)', $contact['address'] ?? null, self::truthy($kvk) ? 'K.v.k.-nummer '.self::string($kvk) : null, $contact['email'] ?? null, $contact['phone'] ?? null];

        return implode('<br>', array_map(static fn (mixed $line): string => self::escape($line), array_values(array_filter($lines, self::truthy(...)))));
    }

    /**
     * A contact field, or a fallback text when it is empty (`contact.email || 'text'`).
     *
     * @param  Contact  $contact  The contact facts.
     */
    public static function orText(array $contact, string $field, string $fallback): mixed
    {
        $value = $contact[$field] ?? null;

        return self::truthy($value) ? $value : $fallback;
    }

    /**
     * Makes a value safe for HTML as the storefront's escapeHtml did (&, <, >, " and ').
     */
    public static function escape(mixed $value): string
    {
        return str_replace(['&', '<', '>', '"', "'"], ['&amp;', '&lt;', '&gt;', '&quot;', '&#39;'], self::string($value));
    }

    /**
     * A value as JavaScript's String() writes it (null and undefined as empty, via escapeHtml's `?? ''`).
     */
    private static function string(mixed $value): string
    {
        return $value === null ? '' : JsValue::string($value);
    }

    /**
     * Whether a value is truthy in JavaScript.
     */
    private static function truthy(mixed $value): bool
    {
        return JsValue::truthy($value);
    }
}
