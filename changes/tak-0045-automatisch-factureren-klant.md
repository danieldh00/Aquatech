---
titel: Automatisch factureren per klant
---

## Nieuws
- [klanten, facturen] Op de klantkaart kun je per klant aanzetten of facturen automatisch worden gemaakt en gemaild. Staat het uit, dan blijft de factuur een concept om eerst te controleren.

## Changelog
Melding: TAK-0045. Migration 0113 adds `customers.auto_invoice` (default true). `WebOrderInvoicer` only finalizes (and so mails) when the setting and the customer flag are both on; otherwise a concept stays. Exposed on the customer card and its update request (optional field).
