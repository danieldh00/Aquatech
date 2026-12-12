# Shopaccounts, bestelmails en gastlimieten op de webshop-API (2026-12-12)

## Wat
- `/api/shop/account/*`: inloggen, registreren, wachtwoord vergeten en herstellen, e-mail bevestigen, account, uitloggen, eigen bestellingen. Shopsessie `sps_…` via kop `X-Shop-Session` (tabel `shop_sessions`).
- Bestellen en een bestelling openen met een sessie: de klant komt uit de sessie, nooit uit de invoer.
- Gastlimieten: 3 per e-mailadres per uur, 2 open onbetaalde.
- Bevestigingsmail (`OrderConfirmationMail`, queue + Graph): op rekening meteen, online na betaling; gastlink met token uit `web_orders.guest_token_sealed`.

## Keuzes van de bouwer
In ADR 0048: sessietoken dat de shop meestuurt (geen cookie van de API), captcha blijft in de Node-shop, herstellen via de shop alleen voor klantaccounts, mail direct vanuit de bestelflow (geen listener in de kernbestanden).

## Open
- Node-shop omzetten naar deze routes (pagina's `e-mail-bevestigen/` en `wachtwoord-herstellen/`, koppen `X-Shop-Session` en `X-Shop-Visitor`).
- Mailteksten nog alleen Nederlands.

## Handwerk voor de eigenaar
Geen.
