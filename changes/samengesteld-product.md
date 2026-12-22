---
titel: Samengesteld product
---

## Nieuws
- [artikelen.inzien] Een artikel kan nu een samengesteld product zijn. Vink "Samengesteld product" aan in het blok Basis en kies de onderdelen met hun aantal. De kostprijs is altijd de som van de onderdelen. De verkoopprijs kan ook automatisch: onderdelen plus een vast bedrag voor het prefab maken.
- [voorraad.inzien] Bij "Mutatie boeken" zet je een samengesteld product in elkaar of haal je het uit elkaar. De voorraad van de onderdelen gaat vanzelf mee, en je ziet hoeveel je er nog kunt maken.
- [magazijn.inzien, voorraad.inzien] Een bestelling gebruikt eerst wat al in elkaar zit. Voor de rest worden de onderdelen gereserveerd en staan ze met locatie op het pickscherm. Onderdelen die op raken komen in het bestelvoorstel.

## Changelog
Composed products (ADR 0174): `article_components`, price mode `onderdelen` kept by database triggers, movement kind `samenstellen`,
`POST /api/stock/articles/{article}/assemblies`, `POST /api/articles/composition/preview`, derived reservations of parts
(`ComponentDemand`) and one allocator (`StockBudget`) for shop, orders, picking and shipping. Melding: TAK-0373.
