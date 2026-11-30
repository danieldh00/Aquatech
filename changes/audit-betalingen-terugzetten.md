---
titel: Betalingen en terugbetalingen blijven kloppen
---

## Nieuws
- Een online betaalde factuur die je bewust terugzet op openstaand springt niet meer vanzelf terug op betaald.
- Een terugbetaling die bij Mollie alsnog mislukt of wordt geannuleerd staat niet meer als terugbetaald; de bestelling vraagt dan weer om terugbetalen.

## Changelog
- Audit 1.47.8 FU-26: betaalrijen van een bewust teruggezette factuur krijgen de stand `teruggezet`; een herhaalde webhook of controle laat de factuur open.
- Audit 1.47.8 TE-15: `reconcileOrder` volgt terugbetalingen die bij Mollie nog onderweg zijn (queued, pending, processing) en laat mislukte of geannuleerde vallen; `refundableOf` telt ze niet mee.
