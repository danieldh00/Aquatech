# Werkorder: opnieuw overnemen uit plan en offerte, werkbon

- `POST /api/workorders/{id}/rezones`: zones, ontwerp en kopafstelling opnieuw uit het plan (zelfde rekenkern als de planner, `workOrderZones`), met de aandachtspunten van het plan. 409 `no_plan` zonder plan.
- `POST /api/workorders/{id}/rematerials`: geplande materialen opnieuw uit de offerte; eigen wijzigingen en afvinkingen vervallen (bevestiging in het scherm). 409 `no_quote` zonder offerte. Reservering volgt.
- Werkorders leest het plan via `PlanSource` (Planner levert), niet uit de plantabellen.
- Werkbon: afdrukweergave `WerkorderPrint` (alleen zichtbaar bij afdrukken).
- Uitbesteden blijft bewust niet omgezet.
