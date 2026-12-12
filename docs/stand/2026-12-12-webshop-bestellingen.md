# Stand 2026-12-12: webshop-API, bestellingen en online betalen (golf 3)

## Wat er staat
- **Bestellingen** (`backend/app/Domains/Webshop/Orders/`): tabellen `web_orders`, `web_order_lines`, `web_order_payments` (migraties 0471-0473). Plaatsen via `POST /api/shop/orders` met prijzen uit `ShopPricer`, tonen via `GET /api/shop/orders/{id}` (eigen klant of gasttoken), "Mijn bestellingen" via `GET /api/shop/customers/{id}/orders`.
- **Online betalen**: `POST /api/shop/orders/{id}/payment` (betaalpagina), `…/payment/sync` (terugkeer) en de openbare webhook `POST /api/public/webshop/payments/{id}`; `MollieGateway` achter `PaymentGateway`.
- **Beheer in de app**: `/api/webshop/orders` (lijst met zoeken en status, detail met betaalpogingen, annuleren van een nieuwe onbetaalde bestelling; recht `beheer`) en het scherm Bestellingen (`/app/bestellingen`, menu Verkoop).
- **Koppelpunten**: `OrderStock` (Voorraad reserveert), `PaymentGateway` (Instellingen levert de Mollie-sleutel), event `WebOrderPaid` (facturen en mail).
- **Reviewpunten PR 667**: limiet vóór de shopsleutel (met 429-test), webshopvoorwaarden bij gelijktijdige eerste opslag geen 500 meer.
- **Besluit:** ADR 0046.

## Wat nog niet
- Shopaccounts tegen de nieuwe API, annuleren/verzenden/retour/terugbetalen, uurtaak voor verlopen betalingen, bevestigingsmails, gastlimieten per e-mailadres.
- Verzenden, deelleveren, retour en terugbetalen in het scherm (nu alleen bekijken en annuleren).
- Binding van de Mollie-sleutel (wacht op het domein Instellingen) en van `OrderStock` (domein Voorraad).
- De shop (`hub/`) gebruikt de nieuwe routes nog niet.

## Na de review
- Limiet per bezoeker van de shop i.p.v. per adres, foute sleutels per adres (ADR 0046).
- Annuleren wacht op een lopende betaling; een late betaling op een geannuleerde bestelling wordt nooit betaald (audit voor terugbetalen); opnieuw betalen na verlopen reserveert weer.

## Keuzes van de bouwer
Alle in ADR 0046.

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee.
