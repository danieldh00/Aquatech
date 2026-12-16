---
titel: Vrachtfacturen boeken veiliger bij gelijktijdig gebruik
---

## Changelog
TAK-0068: `FreightInvoices::book` vergrendelt eerst de ontvangstlagen (vaste volgorde) en telt daarna pas de facturen per laag op, zodat twee gelijktijdige vrachtfacturen geen update verliezen. Een dubbel factuurnummer dat langs de controle glipt (unieke index) geeft 409 `duplicate_invoice` in plaats van 500. Tests toegevoegd.
