# Stand 2026-12-12: webshop-API, catalogus en prijzen (golf 3)

## Wat er staat
- **Domein `Webshop`** (`backend/app/Domains/Webshop/`): shopkoppeling met een sleutel (`shop_clients`, migratie 0470), catalogus en wagenprijzen voor de shop (`/api/shop/catalogue`, `/api/shop/prices`), prijsregels in `ShopPricer`, webshopvoorwaarden per artikel (`shop_article_terms`, 0540) en categoriekortingen voor zakelijke klanten (`shop_category_discounts`, 0541).
- **Beheer-API:** `/api/webshop/clients` en `/api/webshop/category-discounts` (recht `beheer`), `/api/webshop/articles/{id}/terms` (recht `voorraad`).
- **Gedeeld:** `App\Support\Money` (centen, afronding half van nul af), `Articles\ArticleDirectory`, `Klanten\CustomerDirectory`.
- **Besluit:** ADR 0045.

## Wat nog niet
- Winkelwagen, afrekenen met Mollie, shopaccounts, bestellingen en het beheer daarvan in de SPA (volgende PR's, ADR 0046 en verder).
- Schermen voor de shopsleutel, categoriekortingen en webshopvoorwaarden in de SPA.
- De shop zelf (`hub/`) gebruikt de nieuwe routes nog niet; dat volgt per onderdeel.
- Echte voorraad: het domein Voorraad bindt `StockAvailability`.
- Import van gepubliceerd/actie/groothandelsvoorwaarden en kortingen uit de oude database.

## Keuzes van de bouwer
Alle in ADR 0045.

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee.
