---
titel: Voorraad reserveren voor webshopbestellingen
---

## Nieuws
- [voorraad] Een webshopbestelling houdt nu de voorraad vast; bij annuleren of een verlopen betaling komt die weer vrij.

## Changelog
Nieuwe stack: `StockOrderStock` (ADR 0032) reserveert in de transactie van de bestelling met een lock per organisatie en weigert bij te weinig vrije voorraad (409 `cart_not_orderable`).
