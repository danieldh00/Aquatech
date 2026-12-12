# 0093 Levermethode, levertijd en dropshipping in de API-stand

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0061, 0090

## Context
In de API-stand van de shop (ADR 0061) las Node de levermethoderegels en levertijden nog uit de oude database (`shopDeliveryRulesFor` in server.js, `leadInfoOf` in api-storefront-data.js), en dropshipping met een eigen pakbon werkte er niet (`orderSlips` was `null`). Beide moeten uit de nieuwe stack komen.

## Besluit
**Levermethode en levertijd**
- Kolommen op `articles` (migratie 0164): `delivery_rules` (jsonb-lijst `{method dpd|eigen|pallet, min_qty, max_qty}`, standaard `[]`), `lead_days_min`/`lead_days_max` (beide leeg of beide 0..365, max ≥ min). `DeliveryRules` (domein Artikelen) is de ene plek voor validatie en opschonen; `LegacyArticleImporter` neemt de oude kolommen mee (ook `minQty`/`maxQty`, onbekende methodes vallen weg, levertijd alleen als paar).
- Lezen/schrijven per artikel via een eigen kleine route `GET|PUT /api/articles/{id}/delivery` (recht `voorraad`, audit `articles.delivery_updated`), niet in het gewone artikelformulier (daar werkt een andere draad aan). Een scherm in de beheer-SPA volgt later.
- Regels per categorie zijn de interne instelling `deliveryRules` `{categories: [{category_id, rules}]}` met `GET|PUT /api/webshop/delivery-rules` (beheer, onbekende categorie = 422). De oude regels per menu-slug neemt de instellingen-overname (ADR 0085) mee als precies één actieve eigen categorie dezelfde naam als slug heeft; een onbekende of dubbele naam valt weg en wordt na de overstap opnieuw ingevoerd.
- `DeliveryTerms` (Webshop) rekent de geldende regels uit (artikel > artikelgroep > diepste categorie) en geeft per artikel ook de eigen levertijd, die van de voorkeursleverancier en de verwachte datum van een openstaande inkooporder (poort `IncomingDeliveries`, uitgevoerd door Inkoop). Dat staat als `delivery` in `GET /api/shop/catalogue` en als `delivery_rules` per regel in `POST /api/shop/prices`. `OrderPlacer` weigert een methode die de regels uitsluiten (409 `shipping_method_not_allowed`, zelfde rangregel als Node: een zwaardere methode mag; ophalen altijd).
- Node leest dit uit de API (`deliveryInfoOf`/`rulesFromApi` in api-storefront-data.js, `delivery_rules` in `priceCart`); `shopDeliveryRulesFor` is weg. De oude stand blijft ongewijzigd.

**Dropshipping met eigen pakbon**
- `web_orders.dropshipping` + `dropship_proof_email` (migratie 0485) en tabel `web_order_slips` (migratie 0486, één per bestelling, versleuteld met `Crypt`, hash, pagina's, `printed_at`).
- Alleen met een account (422 `dropshipping_needs_account`) en niet bij ophalen (422 `dropshipping_no_pickup`).
- Shoproutes `PUT|GET|DELETE /api/shop/orders/{id}/packing-slip?customer_id=` (shopsleutel, eigen limiet, toegang zoals bij het tonen van de bestelling: anders 404). De PUT neemt de PDF als body (`application/pdf`, ≤ 2 MB, 1..10 pagina's). Node herbouwt de PDF eerst zelf (`inspectSlip`, pdf-lib) en geeft het aantal pagina's mee; de API controleert opnieuw met de bestaande `PdfCheck` plus een lijst verboden namen (JavaScript, links, formulieren, bijlagen). Omdat pdf-lib objectstromen schrijft, telt de API de pagina's zelf als dat kan en gebruikt anders het aantal van de shop (binnen 1..10).
- Vervangen of verwijderen kan zolang de bestelling `nieuw` is en de pakbon niet is afgedrukt (409 `slip_locked`).
- Orderpick: een dropshippingbestelling is pas te picken met een pakbon. De pakbon-PDF van een zending is dan die van de klant (poort `CustomerPackingSlips`, uitgevoerd door `FulfilmentSlips` in Webshop; bij elke zending dezelfde pakbon, `printed_at` wordt gezet). De verzendmail gaat ook, met vaste tekst (nummer en eventuele DPD-volgcode), naar het adres voor het afleverbewijs (`ShipmentProofMail`), niet bij ophalen en niet dubbel.
- Node: `place` stuurt `dropshipping`/`dropship_proof_email` mee, `createApiOrderSlips` (api-order-slips.js) slaat op en leest via de API; de upload- en leesroute in storefront.js wachten op de bestelling (await).

## Gevolg
- In de API-stand komen levermethoden, levertijd en dropshipping volledig uit de nieuwe stack.
- Bewust niet gedaan: beheerschermen voor de regels per artikel en per categorie in de SPA, import van de oude categorieregels, afleverbewijs van DPD zelf, een aparte pakbon per zending.
