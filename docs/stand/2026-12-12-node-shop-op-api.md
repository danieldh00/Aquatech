# Node-shop op de webshop-API (2026-12-12)

## Wat
- Schakelaar `SHOP_API_URL` + `SHOP_API_KEY(_FILE)` in `hub/` (ook in `config.js`).
- Adapters `api-storefront-data.js`, `api-web-orders.js`, `api-shop-accounts.js`, `api-media.js` en client `shop-api.js` in `hub/backend/src/webshop/`.
- `storefront.js`: bestelroutes en prijzen async; pagina's e-mail bevestigen en wachtwoord herstellen met de link uit de API-mail.
- Tests met nagebootste API.

## Keuzes van de bouwer
Alle in ADR 0061 (ook wat in de API-stand nog uit staat).

## Volgt
- De onderdelen onder "Nog niet in de API-stand" (ADR 0061).
- Variabelen zetten bij de cutover.
