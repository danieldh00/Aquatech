---
titel: Bestelling uit een offerte annuleren als de aanbetaling alles dekt
---

## Nieuws
- [verkooporders.volledig] Heeft de aanbetaling van de offerte een bestelling helemaal betaald, dan kun je die ook annuleren nadat er een regel is bijgekomen. De onbetaalde factuur voor die extra regel wordt dan gecrediteerd en de aanbetaling telt weer mee voor de volgende bestelling. Is die factuur al betaald, dan zegt het scherm welke factuur je eerst crediteert.

## Changelog
`OrderPayments::coveredByDeposit` leaves out what was added after the payment, cancelling is refused with `addition_paid` while the
invoice of an addition is paid, no additional invoice is made for a cancelled order, and the order screen uses `prepayment.covered`
of the API for *Annuleren*. Melding: TAK-0449.
