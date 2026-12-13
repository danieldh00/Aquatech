---
titel: Facturen in de nieuwe app: overzicht gelijk aan de oude
---

## Nieuws
- Het facturenoverzicht heeft weer dezelfde kaarten bovenaan (openstaand, over de vervaldatum, deze maand, concepten) en dezelfde tabbladen (Facturen, Debiteuren, Visma, Export boekhouding, Instellingen).
- Facturen selecteren en in één keer per e-mail versturen, en het overzicht exporteren naar Excel, werkt zoals in de oude app. De tabel toont ook wanneer een factuur is verstuurd en wat er met de boekhouding gebeurd is.

## Changelog
- API: `GET /api/invoices` geeft `stats` (over alle facturen) en per regel `send_error`, `reminder` en `visma`.
- Facturenoverzicht in de nieuwe app: kaarten, tabbladen, filterbalk, selectie met bulk-mail, kolommen Datum, Excl. btw, Verstuurd en Boekhouding.
