---
titel: Grote imports houden de server niet meer vast
---

## Nieuws

- Een grote Excel-import van artikelen of een leveranciersprijslijst verwerkt de regels in porties, zodat de webshop, de orderpick-app en betalingen tijdens de import gewoon blijven werken. [voorraad]

## Changelog

- `applyItemImport` en `applyPriceList` zijn asynchroon en geven na elke 25 regels de eventloop vrij; de artikelimport werkt de open werkorders één keer bij voor alle nieuwe codes (`create` met `resync: false`, daarna één `resyncOpen`) in plaats van na elk artikel (audit 1.47.8, TE-06).
