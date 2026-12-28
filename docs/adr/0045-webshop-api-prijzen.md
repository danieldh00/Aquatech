# ADR 0045: Webshop-API: catalogus en prijsregels in de nieuwe stack

**Status:** geldig, behalve de zakelijke categoriekorting (vervallen op 2026-12-24, TAK-0469; vervangen door Prijsafspraken, ADR 0150) · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0015, 0016 en 0023

## Besluit
- **Domein `Webshop`** (`backend/app/Domains/Webshop/`). De bestaande, server-gerenderde shop (ADR 0015) praat met de API van server naar server; de bezoeker praat nooit rechtstreeks met de API.
- **Shopkoppeling met een sleutel.** De shop stuurt `Authorization: Bearer shp_…`. Een beheerder maakt de sleutel in de app (`POST /api/webshop/clients`, recht `beheer`); de sleutel staat alleen in dat antwoord, de database bewaart de SHA-256 en de laatste vier tekens (`shop_clients`, migratie 0470). Intrekken werkt meteen. Een shopsleutel is geen gebruikerssessie: de app-routes weigeren hem.
- **Routes voor de shop:** `GET /api/shop/catalogue` (alle gepubliceerde artikelen met particuliere en zakelijke prijs, groothandelsvoorwaarden, verpakkingen, vrije voorraad, artikelgroepen en categorieën) en `POST /api/shop/prices` (een wagen prijzen voor een gast of een klant: `customer_id`). Een onbekende klant is 404, nooit stilletjes een gast.
- **Prijsregels** staan alleen in `ShopPricer` (ADR 0016), in hele centen met `App\Support\Money` (afronding half van nul af, alleen gehele getallen, ADR 0009). Zelfde regels als `priceCart` in de oude shop:
  - particulier: verkoopprijs, met een actieve actie; nooit zakelijke prijs of categoriekorting;
  - zakelijk: eigen zakelijke prijs van het artikel, anders verkoopprijs min de korting van de diepste categorie met een korting; een eigen zakelijke prijs krijgt geen categoriekorting; nooit meer dan de particuliere actieprijs;
  - groothandel (zakelijk met groothandelsvinkje): de hoogste van staffel, vaste klantkorting en categoriekorting, nooit opgeteld, plus verpakkingseenheid en minimale afname;
  - verpakking: eigen prijs zonder korting, anders factor × stukprijs met de hoogste van categorie- en klantkorting (geen staffel).
  - De verkoopprijs zelf (prijsfactor: artikel > voorkeursleverancier > diepste categorie > standaard, afronding) blijft van het domein Articles (ADR 0023).
- **Webshopvoorwaarden per artikel** in een eigen tabel `shop_article_terms` (migratie 0540): in de webshop ja/nee, tijdelijke prijsaanpassing (`promo_kind` `pct` in basispunten of `amount` in centen, met teken, dagen in Europe/Amsterdam) en groothandelsvoorwaarden. Zonder rij staat een artikel niet in de shop. Zo blijft de artikeltabel vrij van shopregels.
- **Categoriekorting** per categorie van de artikelen (`shop_category_discounts`, migratie 0541, basispunten, hoogstens 90%) in plaats van per menuslug zoals in de oude shop. Het menu van de shop is geen eigen boom meer; de shop deelt in op de artikelcategorieën.
- **Voorraad via een contract.** `StockAvailability` geeft de vrije voorraad per artikel (stand min reserveringen, basiseenheid). Het domein Voorraad levert de echte uitvoering door het `#[Bind]`-attribuut op het contract naar zijn eigen klasse te laten wijzen. Tot dan is de voorraad onbekend en beperkt de shop het bestellen niet (`available: null`).
- **Leesdiensten tussen domeinen:** `Articles\ArticleDirectory` en `Klanten\CustomerDirectory` geven platte arrays; de webshop leest geen artikel- of klantmodellen.

## Reden
Eén plek voor de prijsregels voorkomt centenverschillen tussen shop, bestelling en factuur. Een sleutel voor de shop houdt de zakelijke prijzen uit een openbaar eindpunt, zonder dat de shop een gebruikerssessie hoeft na te bootsen.

## Gevolg
- De shop (`hub/backend/src/webshop/`) schakelt per onderdeel over op deze routes; tot dan rekent hij met zijn eigen kopie. `category-discounts.js`, `wholesale.js` en `artikelen/item-promo.js` zijn bevroren.
- De gegevens (gepubliceerd, actie, groothandelsvoorwaarden en categoriekortingen) komen met de import uit de oude database. Kortingen per menuslug worden bij de import naar de categorie van de artikelen vertaald; een slug zonder passende categorie valt af.
- Volgende stappen: winkelwagen, afrekenen met Mollie, shopaccounts (ADR 0046) en het beheer van bestellingen in de SPA.
