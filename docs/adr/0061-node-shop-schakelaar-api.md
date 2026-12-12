# 0061 De Node-shop praat met de webshop-API

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0015, 0045, 0046, 0048, 0060

## Context
De server-rendered shop in `hub/` blijft (ADR 0015). ADR 0060 legde de schakelaar vast (`SHOP_API_URL` + shopsleutel) en vulde de API aan met foto's, PDF's en verpakkingsprijzen. Dit ADR beschrijft hoe de Node-kant die API gebruikt en wat er in die stand (nog) niet kan.

## Besluit
- **Adapters met dezelfde vorm.** `webshop/api-storefront-data.js`, `api-web-orders.js`, `api-shop-accounts.js` en `api-media.js` bieden dezelfde functies als de oude opslag die `storefront.js` gebruikt. `server.js` kiest bij de start één set: met `SHOP_API_URL` en een geldige sleutel (`shp_…`, uit `SHOP_API_KEY_FILE` of `SHOP_API_KEY`) de API-set, anders de oude. `storefront.js` herkent de API-stand aan `accounts.resolve`.
- **Server naar server.** Elke aanroep gaat met `Authorization: Bearer <shopsleutel>` en `X-Shop-Visitor` (SHA-256 van het bezoekersadres, 32 tekens; via `AsyncLocalStorage`, dus zonder dat elke functie het verzoek meekrijgt). De browser praat nooit met de API.
- **Eigen cookies.** Sessie van de shopklant in `aquatech_shopsessie` (`__Host-` over https) met de `sps_`-sessie van de API; een middleware haalt per verzoek het account op (30 s in het geheugen), zodat `viewer(req)` synchroon blijft. Gasttokens van de API in `aquatech_shopgast`; de link uit de mail (`?k=`) wordt zoals voorheen tegen de cookie ingewisseld.
- **Toegang tot een bestelling.** Klant: de API krijgt het klant-id uit de sessie (de shop is met de sleutel vertrouwd). Gast: met het gasttoken. Zonder toegang toont de shop dezelfde neutrale pagina zonder gegevens als bij een gastbestelling (de shop kan niet zien of het id bestaat, dus ook geen verschil tussen bestaat/bestaat niet).
- **Betalen.** Starten en opvragen via de API (`/api/shop/orders/{id}/payment` en `/sync`); de Mollie-webhook gaat rechtstreeks naar de API, de oude route in de shop is in deze stand uit.
- **Levermethoderegels** (artikel > artikelgroep > categorie) leest de shop zolang de API ze niet levert uit zijn eigen database, op artikelcode (codes blijven gelijk na de import). Een pallet-artikel kan dus niet met DPD.
- **Inloglimiet** per account (10 mislukte pogingen per kwartier) zit in de API (`LoginController`); de shop stuurt het antwoord 429 door. Wachtwoord vergeten, herstellen en e-mail bevestigen hebben in de shop een eigen limiet per bezoeker (20 per kwartier).
- **Verzendkosten** rekent de shop nog zelf met `shipping.js` en stuurt methode en bedrag (excl. btw) mee; de API controleert ze (ADR 0046).
- **Captcha** blijft in de shop, vóór de aanroep.
- **E-mail bevestigen en wachtwoord herstellen.** De pagina's `e-mail-bevestigen/?id&exp&sig` en `wachtwoord-herstellen/?token&email` nemen de link uit de API-mail over als verborgen velden; de knop stuurt ze naar de API.
- **Catalogus vers houden.** De shop bewaart de catalogus 30 s en ververst hem elke 20 s op de achtergrond, zodat ook de eerste bezoeker na een stille periode niet op de API wacht. Meting: eerste lading product- en categoriepagina binnen 1,07x de oude shop (Excel in de projectbestanden).
- **Foto's en PDF's** via de shop (`artikelfoto/<id>`, `artikel-pdf/<id>/<naam>`): de shop haalt ze op met de sleutel en houdt hoogstens 64 MB in het geheugen. Een foto-adres bevat de hash, dus de browser mag hem onbeperkt bewaren; een oude hash geeft 404. Een miniatuur is (nog) de volledige foto.

## Nog niet in de API-stand
Uit tot een volgende stap; de shop verbergt ze of stuurt door: eigen levertijd per artikel, btw verleggen en VIES bij afrekenen, groothandelsvenster, retouren, dropshipping met eigen pakbon, factuur-PDF bij de bestelling, offerte aanvragen vanuit de wagen, account maken na een gastbestelling, zakelijk account aanvragen. De planner en "Alles in winkelwagen" vanuit de planner blijven op de oude app.

Ook nog niet: een `Idempotency-Key` bij het plaatsen van een bestelling (de API kent hem nog niet). Een time-out na een geslaagde bestelling kan bij een nieuwe poging een tweede bestelling geven; vóór de cutover bouwen. De bestelhistorie haalt alle bestellingen van de klant op en pagineert in de shop; paginering in de API volgt.

## Gevolg
- Zonder de twee variabelen verandert er niets; de overstap is een kwestie van de variabelen zetten (hoort bij de cutover).
- Tests: `test/shop-api-mode.test.js` met een nagebootste API (`test/helpers/shop-api-fake.js`).
