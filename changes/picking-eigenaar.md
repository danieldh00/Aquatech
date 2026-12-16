---
titel: Picken afronden of annuleren alleen door degene die begon
---

## Nieuws
- [orderpick] Een bestelling die een collega aan het picken is, kun je niet meer per ongeluk afronden of annuleren. Dat kan alleen de picker die begon, of iemand met het recht Voorraad.

## Changelog
Melding: TAK-0042. `Picking::cancel`/`finish` weigeren met 409 `picking_not_yours` als iemand anders dan de starter (zonder recht `voorraad`) het probeert; test in `PickingStatusTest`.
