---
titel: Actieprijs en transportkosten invullen bij een artikel
---

## Nieuws
- [voorraad] Bij een artikel staat een blok Webshop: zet het artikel in de webshop en geef een tijdelijke prijsaanpassing op (verlagen of verhogen, in procenten of een bedrag, met start- en einddatum). In de artikellijst zie je welke actie actief of gepland is.
- [voorraad] In het blok Prijs vul je de transportkosten van de inkoop per eenheid in. Alleen voor intern gebruik; na een vrachtfactuur volgt het veld de laatste levering.

## Changelog
- Nieuwe stack, Melding: TAK-0013: invoerblok Webshop op het artikel voor `PUT /api/webshop/articles/{id}/terms` (`ArticleShopTerms.vue`); `GET /api/articles` geeft per regel `promo` {lowered, status} (`Webshop\ArticlePromos`).
- Nieuwe stack, Melding: TAK-0007 (ADR 0126): migratie 0167 `articles.transport_cost_cents`; artikelformulier, Excel-import/-export en `artikelen:import-oud`; `CostLayers::setFreight` zet het op de vracht per eenheid van de laatste levering.
