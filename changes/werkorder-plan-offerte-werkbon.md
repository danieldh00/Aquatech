---
titel: Werkorder: zones en materialen opnieuw overnemen, werkbon afdrukken
---
## Nieuws
- In het menu van een werkorder: zones en afstelling opnieuw uit het plan, en materialen opnieuw uit de offerte.
- Werkbon / PDF drukt nu een nette werkbon af met klant, zone-indeling, kopafstelling, werkstappen, materialen en handtekeningregels.

## Changelog
- Backend: `POST /api/workorders/{id}/rezones` en `/rematerials` (`WorkOrderRefresh`), `PlanSource` met `PlanWorkOrderSource` (Planner), plannerkern `workOrderZones` en CLI-methode.
- Frontend: menu-acties (materialen met bevestiging), aandachtspunten van het plan, afdrukweergave `WerkorderPrint`.
