---
titel: Webshopprijzen in de nieuwe app
---

## Nieuws
- [beheer] De nieuwe app rekent de webshopprijzen voor particulieren, zakelijke klanten en groothandel op één plek.

## Changelog
Nieuwe stack, domein Webshop (ADR 0045): shopkoppeling met sleutel, catalogus en wagenprijzen voor de bestaande shop (`/api/shop/catalogue`, `/api/shop/prices`), prijsregels in `ShopPricer` (particulier, zakelijk met categoriekorting, groothandel, verpakkingen, acties), webshopvoorwaarden per artikel en categoriekortingen (migraties 0470, 0540, 0541), `App\Support\Money`. Geen nieuwe dependencies.
