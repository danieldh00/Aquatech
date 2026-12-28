---
titel: Telling afsluiten laat zien wat "Tellen als 0" afboekt
---

## Nieuws
- [voorraad.correctie, beheer] Bij het afsluiten van een telling zie je nu hoeveel niet-getelde regels nog voorraad hebben, wat die samen waard zijn en welke tien de grootste zijn. Zo valt een vergeten stelling op voordat je "Tellen als 0" kiest.

## Changelog
Stock count (Melding: TAK-0538): `GET /api/stock-counts/{count}` returns `write_off` (uncounted lines with stock, value, ten largest), computed with the same rule as closing with
`open: nul`. The closing window shows it and reloads the count when it opens. Without the right on purchase prices there is no value and the order is by quantity.
