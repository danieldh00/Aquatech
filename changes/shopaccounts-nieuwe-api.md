---
titel: Klantaccounts en bevestigingsmails op de nieuwe webshop-API
---

## Nieuws
- [beheer] De nieuwe app kan klantaccounts van de webshop aan: inloggen, registreren, wachtwoord vergeten en e-mail bevestigen. Klanten krijgen een bevestigingsmail van hun bestelling.

## Changelog
Nieuwe stack (ADR 0048): `/api/shop/account/*` (inloggen, registreren, wachtwoord vergeten/herstellen, e-mail bevestigen, account, uitloggen, eigen bestellingen) met shopsessie `X-Shop-Session` (tabel `shop_sessions`, migratie 0474). Bestellen en bestelling openen met een sessie gebruiken de klant van de sessie. Gastlimieten (3 per adres per uur, 2 open onbetaald). Bevestigingsmail via de queue: op rekening meteen, online na betaling; gastlink met versleuteld token (`web_orders.guest_token_sealed`, migratie 0475). Geen nieuwe dependencies.
