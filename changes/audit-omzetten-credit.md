---
titel: Omzetten met bevestiging en deelcredit laat het restant openstaan
---

## Nieuws
- Bestaande artikelen omzetten vraagt nu eerst om bevestiging en vinkt niets meer vanzelf aan. [voorraad]
- Een gedeeltelijke creditfactuur laat de rest van de factuur gewoon openstaan; klanten betalen online het restbedrag. [facturen]

## Changelog
- Audit FU-03: Artikelen > Bestaande omzetten start met niets aangevinkt, "Geldige voorstellen op deze pagina aanvinken" gebruikt alleen de zichtbare rijen en omzetten vraagt een bevestiging met het aantal.
- Audit FU-05: `credited_at` wordt pas gezet als de definitieve credits het factuurbedrag bereiken; online betalen rekent met het restbedrag (`invoices.outstanding`).
