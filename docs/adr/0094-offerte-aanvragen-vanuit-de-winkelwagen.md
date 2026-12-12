# 0094 Offerte aanvragen vanuit de winkelwagen in de API-stand

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0061, 0090, 0092

## Context
In de oude shop kan een ingelogde zakelijke klant bij een grote winkelwagen een offerte aanvragen in plaats van af te rekenen (`webshop/quote-requests.js`). Dat maakt een conceptofferte (nooit verstuurd) en meldt het aan het bedrijf. In de API-stand stond de knop uit (ADR 0061). De offertes staan nu in de nieuwe stack (domein Quotes).

## Besluit
- `POST /api/shop/account/quote-requests` (shopsleutel + shopsessie, emmer `quote-requests` 5 per minuut per bezoeker). De klant komt uit de sessie, nooit uit de body; de body heeft alleen regels (code, aantal).
- `Webshop\QuoteRequests\QuoteRequests` prijst de wagen met `ShopPricer` voor die klant en maakt het concept via `QuoteBook::create` (eigenaar = het klantaccount, klant = de klantkaart, zakelijke prijzen excl. btw per regel, sectie materiaal, interne notitie met merkteken). Geen code in de map Quotes.
- Komt in aanmerking: module `webshop-offerte` aan (Beheer > Modules, standaard aan), klant zakelijk, alles bestelbaar, bedrag excl. btw ≥ `shopQuoteRequestMinEuro` (standaard 500). Anders 409 `quote_request_not_possible`.
- Dezelfde wagen (codes en aantallen) binnen 10 minuten geeft de eerdere offerte terug (200, `duplicate`), onder een advisory lock per account.
- Melding aan het bedrijfsadres (`quoteProfile.email`) via de wachtrij na de commit, antwoordadres = de klant. Een mailfout laat de offerte staan.
- `POST /api/shop/prices` geeft `quote_request` mee; de Node-shop toont de knop daarop (`api-quote-requests.js`) en stuurt bij aanvragen alleen codes en aantallen.
- Audit `webshop.quote_requested` in de API; de Node-shop schrijft in de API-stand geen eigen auditregel (het account bestaat niet in de oude database).

## Gevolg
- Aan/uit = de moduleschakelaar `webshop-offerte` (de overname van de oude instellingen zet `shopPayment.quoteRequest` daar al op, ADR 0085); de drempel staat in Beheer > Instellingen > *Webshop: offerte aanvragen* en de overname neemt `shopPayment.quoteRequestMin` over als `shopQuoteRequestMinEuro` (hele euro's).
- Tests: `tests/Feature/Domains/Webshop/QuoteRequestTest.php`, `hub/backend/test/shop-api-mode.test.js`.
