---
titel: Extra beveiliging van gegevens per organisatie in de database
---

## Nieuws
- [beheer] De database laat de app nu alleen gegevens van de eigen organisatie zien (row-level security). Je merkt er niets van; het is een extra slot achter de bestaande controle in de app.

## Changelog
- Database: migration 0649 enables row-level security with policy `tenant_isolation` (`tenant_id = app.tenant_id`) on every table with tenant_id; runtime role `app` owns no table and has NOBYPASSRLS (ENABLE without FORCE: owner and postgres keep migrations, dumps and restores working). ADR 0162 (Melding: TAK-0306).
- `TenantDatabaseSession` sets `app.tenant_id` before the first query of every (re)connected database connection and again after a rollback that undid it. `RowLevelSecurityTest` guards the policy on every tenant table and the behaviour as a non-owner role; the compose smoke test checks the real roles.
