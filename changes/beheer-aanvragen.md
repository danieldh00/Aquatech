---
titel: Aanvragen-historie in Beheer
---

## Nieuws
- [beheer] Beheer > Organisatie & gebruikers > Aanvragen toont de historie van alle plannen en aanvragen met filters op actie, gebruiker, periode en tekst; open een kopie in de planner of exporteer naar Excel.

## Changelog
Aanvragen (nieuwe app): `GET /api/admin/plan-requests` en `/api/admin/plan-requests.xlsx` (recht `beheer`) lezen `plan_history` samen met `plans` (geen migratie). Filters: actie, gebruiker, dag van/tot (Europe/Amsterdam), zoeken op titel, klant en adres. Export is begrensd op 5000 rijen en wordt in het auditlog vastgelegd (`aanvragen_export`). Scherm Beheer > Aanvragen.
