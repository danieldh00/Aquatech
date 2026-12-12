# ADR 0123: Verzenden en zoekmachines van de webshop in Beheer

**Status:** geldig · **Datum:** 2026-12-12 · **Vult aan:** ADR 0046 (verzendkosten van de shop), ADR 0061 (Node-shop op de API), ADR 0085 (instellingen overnemen), ADR 0093 (levermethodes en levertijd)

## Context
De verzendinstelling (`shopShipping`: DPD, pallet en eigen transport met tarieven per land, afhalen, standaardgewicht, levertijd per methode) en de vrijgave voor zoekmachines (`shopSeo`) stonden geparkeerd. In de API-stand rekende de Node-shop de verzendkosten nog met de waarde uit de oude database, en de API controleerde alleen bedrag en methode-naam.

## Besluit
- **Instellingen** `shopShipping` (`ShippingSettings`) en `shopSeo` (`SeoSettings`) in de nieuwe stack, beide `internal` en alleen via `GET|PUT /api/webshop/shipping` en `GET|PUT /api/webshop/seo` (recht `beheer`, audit `webshop.shipping_updated`/`webshop.seo_updated`). Dezelfde regels als `shipping.js`, maar bedragen in centen incl. btw en namen met underscore; `clean()` sorteert de klassen, houdt elk land één keer en begrenst alles.
- **Schermen** Beheer > Webshop > *Verzenden* en *Zoekmachines*, zoals de oude schermen (tarieven als `2000=6,95; 5000=8,95`). Bezorgen staat voorop; afhalen staat altijd als laatste en wordt nooit vooraf gekozen (blijft `Shipping.defaultMethod` in de shop).
- **De shop leest ze uit de API**: `GET /api/shop/catalogue` geeft `shipping` en `seo`; `api-storefront-data.js` zet ze om naar de oude vorm (`shippingSetting`, `seoSetting`). Zonder die velden geldt de eigen instelling van de oude app. De shop rekent de kosten zelf (ADR 0046).
- **Controle in de API**: een methode die in Beheer uit staat geeft bij het plaatsen 409 `shipping_method_off`, maar pas als de instelling hier is opgeslagen (daarvoor beslist de shop nog met de oude waarde).
- **Zoekmachines**: standaard dicht (noindex, robots.txt blokkeert, geen sitemap/feeds). Openen kan pas met een webadres en hoort bij de livegang; zoekmachines zien altijd dezelfde inhoud als bezoekers.
- **Overname**: `shopShipping` omgezet (euro's naar centen, oude veldnamen) en gesaneerd; `shopSeo` alleen `indexing` (alleen `true` telt). Beide `overgenomen`.

## Gevolg
- Verzendtarieven en levertijden worden op één plek beheerd; de oude Beheer-pagina is na de overstap niet meer leidend.
- Bewust zo gelaten: de API rekent de verzendkosten nog niet zelf na (grens 0-1000 euro uit ADR 0046 blijft); een aantalstaffel boven 1000 euro wordt dus door de API geweigerd.
- Tests: `ShopShippingSettingsTest`, `ImportLegacySettingsTest`, `WebshopVerzendenView.spec.ts`, `shop-api-mode.test.js`.
