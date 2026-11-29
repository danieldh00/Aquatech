---
titel: Een tweede factuur uit dezelfde werkorder trekt de aanbetaling niet nog een keer af
---

## Nieuws
- Maak je een tweede factuur uit dezelfde werkorder, dan wordt de aanbetaling niet opnieuw afgetrokken en staat er een waarschuwing. [facturen]

## Changelog
- `invoices.depositDeducted` controleert of een eerdere niet-gecrediteerde factuur van de offerte al een aftrekregel (`deposit: true`) heeft; `createDraftFromWorkOrder` geeft dan geen aanbetalingen mee en waarschuwt (FU-25).
