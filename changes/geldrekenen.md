---
titel: Bedragen worden overal op dezelfde manier afgerond
---

## Nieuws
- Bedragen op offertes en facturen worden overal op dezelfde manier afgerond (half cent van nul af). Een creditfactuur is daardoor precies het spiegelbeeld van de factuur.

## Changelog
- Structurele hiaat H-09. Nieuw `shared/money.js` (afronden op hele centen, `allocate` verdeelt zonder centenverlies, `vatOf`), ADR 0009 en `test/money.test.js` (eigenschapstest: afronding is spiegel en idempotent, kernen gelijk aan `Money.round`, factuurtotalen sluiten). De afronding in `quote-core.js` en `invoice-core.js` rondt half van nul af (1,005 wordt 1,01 in plaats van 1,00); de kernen houden een eigen kopie zodat ze afhankelijkheidsvrij blijven.
