---
titel: Offerte met werkorder blijft staan, aanbetaling telt als omzet
---

## Nieuws
- Een offerte waar een werkorder of aanbetalingsfactuur aan hangt is niet meer te verwijderen; zo blijft de eindfactuur kloppen en ziet de klant zijn werkorder. [offertes]
- De nacalculatie telt de aanbetalingsfactuur mee zodra de eindfactuur er is, zodat de marge bij een werkorder met aanbetaling niet te laag uitvalt. [nacalculatie]

## Changelog
- `DELETE /api/quotes/:id` weigert met 409 `has_follow_up` bij een werkorder of niet-gecrediteerde aanbetalingsfactuur (FU-09).
- `GET /api/workorders/:id/costing` telt de aanbetalingsfacturen van de offerte (excl. btw) mee bij `invoiced`, alleen als er ook een eindfactuur is; anders blijft de opbrengst de offerte (FU-06).
