---
titel: Planning-agenda weer als tijdraster
---

## Nieuws
- [planning] De Planning heeft weer de agenda met tijdraster per dag (uitvoerders naast elkaar) of werkweek, de maandweergave, de tegels bovenaan, het paneel Klant vraagt ander moment, de lijst In te plannen, slepen naar een tijdstip (op een telefoon: kies een werkorder en tik op een moment) en Excel.

## Changelog
- Nieuw: `GET /api/planning.xlsx?from&to[&assignee_id]` (recht planning, een regel per werkdag).
- Werkorder-JSON geeft `appointment_reason` (reden van de klant bij een ander moment).
- Planning-scherm (SPA) volgt de oude indeling; tijdrekenwerk in `planningGrid.ts`.
