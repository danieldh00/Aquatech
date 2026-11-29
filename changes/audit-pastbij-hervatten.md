---
titel: Past bij-taak met opnieuw opzoeken begint na een herstart niet van voren af aan
---

## Nieuws
- Een Past bij-ronde met "opnieuw opzoeken" gaat na een herstart verder met wat nog niet is opgezocht, in plaats van alles nog eens te betalen. [voorraad]

## Changelog
- `startJob` (related-routes.js) hervat met `staleBefore` = oorspronkelijk startmoment in plaats van `again`; `persistence.save` bewaart dat startmoment bij hervatten (TE-01). Het dagplafond blijft in het geheugen staan.
