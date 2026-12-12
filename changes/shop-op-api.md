---
titel: Webshop kan op de nieuwe API draaien
---

## Nieuws

## Changelog
- Webshop: met `SHOP_API_URL` en een shopsleutel (`SHOP_API_KEY_FILE`/`SHOP_API_KEY`) haalt de bestaande shop catalogus, prijzen, foto's, PDF's, bestellingen, betalingen en accounts uit de nieuwe webshop-API (ADR 0061). Zonder die variabelen verandert er niets.
- Nieuwe adapters in `src/webshop/` (`shop-api.js`, `api-storefront-data.js`, `api-web-orders.js`, `api-shop-accounts.js`, `api-media.js`); bestelroutes in `storefront.js` werken nu async.
- Pagina's *E-mail bevestigen* en *Wachtwoord herstellen* nemen ook de link uit de mail van de API aan.
