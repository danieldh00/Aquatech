# Tijdelijke prijsactie invoeren en transportkosten inkoop (2026-12-13)

## Wat
- Melding: TAK-0013. Rekenen en tonen stonden al in de API (ADR 0045: `Promo`, `ShopPricer`, `CatalogueFeed`); nieuw is het invoerblok *Webshop* op het artikel (`ArticleShopTerms.vue`, `api/articleTerms.ts`): in de webshop aan/uit, tijdelijke prijsaanpassing (verlagen/verhogen, % of € excl. btw, start- en einddatum, status gepland/actief/verlopen) en groothandel (bestellen per, minimale afname; staffels blijven zoals ze zijn). De artikellijst toont *Actie actief/gepland* onder de verkoopprijs (`Webshop\ArticlePromos`, één query per pagina).
- Melding: TAK-0007 (ADR 0126, migratie 0167): `articles.transport_cost_cents`, veld in blok Prijs, Excel-import en -export, overname uit de oude app, volgt de vracht per eenheid van de laatste levering (`CostLayers::setFreight`).

## Volgt
- Staffels per artikel bewerken in het blok Webshop (nu alleen via de overname).

## Handwerk voor de eigenaar
Geen.
