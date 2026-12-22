---
titel: Restpunten van de rechten per domein
---

## Nieuws
- [verkooporders.inzien] Bij een verkoopzending en een bestelling zie je de zending nu ook in de documentketen als je geen rechten voor inkoop hebt.
- [artikelen.bewerken] Wijzig je de code van een verpakking, dan blijven de prijzen staan, ook als je zelf geen prijzen mag wijzigen.
- [offertes.inzien] De klantlink van een offerte is alleen nog te zien voor wie offertes mag versturen.

## Changelog
- `share.url` of a quote is null without `offertes.versturen` in every staff answer (Melding: TAK-0376).
- Document chain: a sales shipment needs `verkooporders.inzien` or `inkoop.inzien`, the same rights as its screen.
- Packagings: without `artikelen.prijzen` prices are kept by packaging id first, then by code; the screen sends the id.
