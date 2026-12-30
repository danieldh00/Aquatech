<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The shop's cookie statement (cookie-notice.js of the old storefront): per service and per cookie what the shop uses,
 * what for, how long and by whom. Only services that are on are named. Melding: TAK-0183.
 *
 * @phpstan-import-type Contact from ShopLegalPages
 * @phpstan-import-type Services from ShopLegalPages
 */
final class ShopCookieNotice
{
    /**
     * The whole cookie statement.
     *
     * @param  Contact  $contact  The contact facts from Beheer.
     * @param  Services  $services  What the shop uses.
     */
    public static function body(array $contact, array $services): string
    {
        $asks = $services['analytics'] || $services['clarity'] || self::advertises($services);
        $phone = $contact['phone'] ?? null;

        return '<p>Aquatechshop.nl gebruikt cookies en vergelijkbare technieken (zoals opslag in je browser). Hieronder staat per dienst en per cookie wat we gebruiken, waarvoor, hoe lang en bij wie.</p>'."\n"
            .self::necessary($services)."\n"
            .self::analytics($services)."\n"
            .self::thirdParty($services)."\n"
            .self::marketing($services)."\n"
            .'<h2>Je keuze wijzigen</h2><p>'.($asks ? 'Je kunt je keuze altijd wijzigen of intrekken via <em>Cookie-instellingen</em> onderaan elke pagina. Weigeren is net zo makkelijk als accepteren.' : 'Er is niets om toestemming voor te geven, dus er is ook geen cookiekeuze. Zodra we een analytische dienst gebruiken, vragen we eerst je toestemming.').' Cookies verwijderen kan ook in de instellingen van je browser. Noodzakelijke cookies verwijderen betekent dat je winkelwagen leeg is en dat je opnieuw moet inloggen.</p>'."\n"
            .'<h2>Meer informatie</h2><p>Hoe we met persoonsgegevens omgaan staat in onze <a href="../privacyverklaring/">privacyverklaring</a>. Vragen over cookies? Mail ons via '
            .ShopLegalPages::escape(ShopLegalPages::orText($contact, 'email', 'het adres in de privacyverklaring'))
            .(JsValue::truthy($phone) ? ' of bel '.ShopLegalPages::escape($phone) : '').'.</p>';
    }

    /**
     * The necessary cookies and browser storage of the shop itself.
     *
     * @param  Services  $services  What the shop uses.
     */
    private static function necessary(array $services): string
    {
        $blocks = [
            self::facts('aquatech_winkelwagen (cookie)', [
                ['Doel', 'Onthoudt de artikelen en aantallen in je winkelwagen.'],
                ['Bewaartermijn', '30 dagen.'],
                ['Aanbieder', 'AquaTech Shop zelf (eerste partij).'],
            ]),
            self::facts('aquatech_laatste_lijst (cookie)', [
                ['Doel', 'Onthoudt de laatst bekeken categorie of productgroep, zodat <em>Verder winkelen</em> daarheen terugkeert. Er worden geen zoektermen in bewaard.'],
                ['Bewaartermijn', 'Tot je de browser sluit.'],
                ['Aanbieder', 'AquaTech Shop zelf.'],
            ]),
            self::facts('aquatech_session (cookie)', [
                ['Doel', 'Houdt je ingelogd in je account. Via een beveiligde verbinding heet de cookie __Host-aquatech_session. Alleen aanwezig als je inlogt.'],
                ['Bewaartermijn', 'Hoogstens 30 dagen, korter als je een tijd niet actief bent.'],
                ['Aanbieder', 'AquaTech Shop zelf.'],
            ]),
        ];
        if ($services['guestOrders']) {
            $blocks[] = self::facts('aquatech_gastbestelling (cookie)', [
                ['Doel', 'Geeft je als gast toegang tot je eigen bestelling na het afrekenen. Via een beveiligde verbinding heet de cookie __Host-aquatech_gastbestelling. Alleen aanwezig als je als gast bestelt.'],
                ['Bewaartermijn', '180 dagen.'],
                ['Aanbieder', 'AquaTech Shop zelf.'],
            ]);
        }
        if ($services['analytics'] || $services['clarity'] || self::advertises($services)) {
            $blocks[] = self::facts('aquatech_shop_consent (opslag in je browser)', [
                ['Doel', 'Bewaart je cookiekeuze, met de datum en de versie van deze tekst, zodat we je niet bij elk bezoek opnieuw vragen.'],
                ['Bewaartermijn', 'Tot je je keuze wijzigt of je browsergegevens wist.'],
                ['Aanbieder', 'AquaTech Shop zelf.'],
            ]);
        }

        return '<h2>Noodzakelijke cookies (functioneel)</h2><p>Deze cookies zijn nodig om de webshop te laten werken. Ze volgen je niet, delen niets met andere partijen en hebben geen toestemming nodig.</p>'.implode('', $blocks);
    }

    /**
     * The analytics services, only when they are on.
     *
     * @param  Services  $services  What the shop uses.
     */
    private static function analytics(array $services): string
    {
        if (! $services['analytics'] && ! $services['clarity']) {
            return '<h2>Analytische cookies</h2><p>Op dit moment gebruiken we geen analytische diensten en plaatsen we dus ook geen analytische cookies.</p>';
        }
        $blocks = [];
        if ($services['analytics']) {
            $blocks[] = self::facts('Google Analytics 4', [
                ['Aanbieder', 'Google Ireland Limited (Google LLC in de Verenigde Staten).'],
                ['Doel', 'Anoniem meten hoe de webshop wordt gebruikt: welke pagina\'s en artikelen worden bekeken, wat er in de winkelwagen gaat en waar bezoekers afhaken, om de webshop te verbeteren. We meten nooit je naam, e-mailadres of adres. Je bestelling telt mee als aankoop (het bestelnummer en het bedrag), zonder gegevens over jou.'],
                ['Cookies', '_ga en _ga_ gevolgd door het meet-ID. De opslag aquatech_shop_purchased in je browser onthoudt welke bestellingen al zijn doorgegeven, zodat een aankoop niet dubbel telt.'],
                ['Bewaartermijn', 'De cookies 2 jaar. De gegevens in Google Analytics zelf hoogstens 14 maanden (de termijn die wij daar hebben ingesteld).'],
                ['Instellingen', self::advertises($services)
                    ? 'Google Signals en advertentiepersonalisatie staan voor deze dienst uit. Advertentieopslag staat alleen aan als je ook Marketing toestaat.'
                    : 'Alleen analytische opslag. Advertentieopslag staat uit, er worden geen advertentiegegevens gebruikt en Google Signals staat uit.'],
                ['Buiten de EU', 'Google kan gegevens in de Verenigde Staten verwerken, onder het EU-VS Data Privacy Framework en standaardcontractbepalingen.'],
                ['Privacybeleid', '<a href="https://policies.google.com/privacy" rel="noopener noreferrer">policies.google.com/privacy</a>'],
                ['Categorie', 'Analytisch, alleen met jouw toestemming.'],
            ]);
        }
        if ($services['clarity']) {
            $blocks[] = self::facts('Microsoft Clarity', [
                ['Aanbieder', 'Microsoft Corporation (Microsoft Ireland Operations Limited in Europa).'],
                ['Doel', 'Schermopnames en heatmaps van het gebruik van de webshop, om te zien waar bezoekers vastlopen. Alles wat je in een invoerveld typt wordt gemaskeerd en dus niet opgenomen; ook pagina\'s waar persoonlijke gegevens kunnen staan worden gemaskeerd. Medewerkers van de webshop worden niet opgenomen.'],
                ['Cookies', '_clck (ongeveer 1 jaar), _clsk (1 dag), CLID (1 jaar), MUID (ongeveer 1 jaar), ANONCHK (10 minuten), MR (7 dagen) en SM (tot je de browser sluit).'],
                ['Bewaartermijn', 'Opnames 30 dagen, heatmaps tot 13 maanden, daarna verwijdert Microsoft ze.'],
                ['Instellingen', 'Alleen analytische opslag. Advertentieopslag staat uit.'],
                ['Buiten de EU', 'Microsoft kan gegevens in de Verenigde Staten verwerken, onder het EU-VS Data Privacy Framework en standaardcontractbepalingen.'],
                ['Privacybeleid', '<a href="https://privacy.microsoft.com/nl-nl/privacystatement" rel="noopener noreferrer">privacy.microsoft.com/nl-nl/privacystatement</a>'],
                ['Categorie', 'Analytisch, alleen met jouw toestemming.'],
            ]);
        }

        return '<h2>Analytische cookies (alleen met toestemming)</h2><p>Deze diensten laden we pas nadat je op <em>Accepteren</em> hebt gedrukt. Zonder toestemming wordt er niets van deze partijen geladen en worden hun cookies niet geplaatst. Trek je je toestemming in, dan stoppen ze direct en verwijderen we hun cookies van deze site.</p>'.implode('', $blocks);
    }

    /**
     * Whether the shop uses a service for advertising: Google Ads itself or through Tag Manager.
     *
     * @param  Services  $services  What the shop uses.
     */
    public static function advertises(array $services): bool
    {
        return ($services['ads'] ?? false) || ($services['tagManager'] ?? false);
    }

    /**
     * The advertising services, only when they are on (Melding: TAK-0596).
     *
     * @param  Services  $services  What the shop uses.
     */
    private static function marketing(array $services): string
    {
        if (! self::advertises($services)) {
            return '<h2>Marketing en advertenties</h2><p>We gebruiken geen marketing- of advertentiecookies en volgen je niet voor advertenties.</p>';
        }
        $blocks = [self::facts('Google Ads', [
            ['Aanbieder', 'Google Ireland Limited (Google LLC in de Verenigde Staten).'],
            ['Doel', 'Meten of een bezoek of bestelling via een advertentie van ons komt, en advertenties laten zien die passen bij wat je hier bekeek. Van een bestelling geven we het bestelnummer, het bedrag en de artikelen door, nooit je naam, adres, e-mailadres of telefoonnummer.'],
            ['Cookies', '_gcl_au, en na een klik op een advertentie ook andere cookies die met _gcl_ beginnen (zoals _gcl_aw). Google kan op zijn eigen domein doubleclick.net de cookie IDE plaatsen.'],
            ['Bewaartermijn', 'De cookies die met _gcl_ beginnen 90 dagen, IDE ongeveer 13 maanden.'],
            ['Buiten de EU', 'Google kan gegevens in de Verenigde Staten verwerken, onder het EU-VS Data Privacy Framework en standaardcontractbepalingen.'],
            ['Privacybeleid', '<a href="https://policies.google.com/privacy" rel="noopener noreferrer">policies.google.com/privacy</a>'],
            ['Categorie', 'Marketing, alleen met jouw toestemming.'],
        ])];
        if ($services['tagManager'] ?? false) {
            $blocks[] = self::facts('Google Tag Manager', [
                ['Aanbieder', 'Google Ireland Limited (Google LLC in de Verenigde Staten).'],
                ['Doel', 'Laadt de advertentiemeting hierboven. Google Tag Manager plaatst zelf geen cookies.'],
                ['Categorie', 'Marketing, alleen met jouw toestemming.'],
            ]);
        }

        return '<h2>Marketing en advertenties (alleen met toestemming)</h2><p>Deze diensten laden we pas nadat je Marketing hebt toegestaan. Zonder toestemming wordt er niets van geladen en worden hun cookies niet geplaatst. Trek je je toestemming in, dan geven we niets meer door en verwijderen we hun cookies van deze site.</p>'.implode('', $blocks);
    }

    /**
     * Services of others that work without a cookie of ours, only when the shop uses them.
     *
     * @param  Services  $services  What the shop uses.
     */
    private static function thirdParty(array $services): string
    {
        $blocks = [];
        if ($services['captcha']) {
            $blocks[] = self::facts('Google reCAPTCHA', [
                ['Aanbieder', 'Google Ireland Limited (Google LLC in de Verenigde Staten).'],
                ['Doel', 'Beveiliging: onzichtbaar controleren of een formulier (zoals inloggen of bestellen) door een mens wordt ingevuld en niet door een robot. Het script wordt geladen zodra je een formulier gebruikt en stuurt dan gegevens over je browser en gedrag op de pagina, en je IP-adres, naar Google. Google kan daarbij een cookie (_GRECAPTCHA, ongeveer 6 maanden) plaatsen.'],
                ['Buiten de EU', 'Google kan gegevens in de Verenigde Staten verwerken, onder het EU-VS Data Privacy Framework en standaardcontractbepalingen.'],
                ['Privacybeleid', '<a href="https://policies.google.com/privacy" rel="noopener noreferrer">policies.google.com/privacy</a>'],
                ['Categorie', 'Noodzakelijk voor de beveiliging van de formulieren.'],
            ]);
        }
        if ($services['onlinePayment']) {
            $blocks[] = self::facts('Mollie (online betalen)', [
                ['Aanbieder', 'Mollie B.V., Amsterdam.'],
                ['Doel', 'Veilig betalen. Kies je online betalen, dan ga je door naar de betaalpagina van Mollie. Op onze site plaatst Mollie niets; op de betaalpagina gelden de cookies en het privacybeleid van Mollie.'],
                ['Buiten de EU', 'Mollie is gevestigd in de EU.'],
                ['Privacybeleid', '<a href="https://www.mollie.com/nl/privacy" rel="noopener noreferrer">mollie.com/nl/privacy</a>'],
                ['Categorie', 'Noodzakelijk om te kunnen betalen.'],
            ]);
        }

        return $blocks !== [] ? '<h2>Diensten van anderen</h2><p>Bij deze diensten komt je browser in contact met een andere partij. We noemen ze hier ook als ze geen cookie op deze site plaatsen.</p>'.implode('', $blocks) : '';
    }

    /**
     * A card with the facts of one service or cookie, as a heading with a list below.
     *
     * @param  string  $title  Name of the service or cookie.
     * @param  list<array{0: string, 1: string}>  $facts  Pairs of label and HTML text (the text is already safe).
     */
    private static function facts(string $title, array $facts): string
    {
        $items = implode('', array_map(static fn (array $fact): string => '<li><strong>'.ShopLegalPages::escape($fact[0]).':</strong> '.$fact[1].'</li>', $facts));

        return '<h3>'.ShopLegalPages::escape($title).'</h3><ul>'.$items.'</ul>';
    }
}
