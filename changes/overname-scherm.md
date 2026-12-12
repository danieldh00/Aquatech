---
titel: Scherm Overname oude app in Beheer
---

## Nieuws
- [beheer] Onder Beheer > Systeem staat nu "Overname oude app": per onderdeel zie je of het is overgenomen, wanneer en hoeveel, en of een poging mislukte.

## Changelog
Nieuwe stack: scherm `OvernameView` (Beheer > Systeem, alleen lezen) op `GET /api/admin/overname`; een mislukte stap krijgt staat `failed` (instelling `takeoverFailures`, alleen moment). De logmelding van een mislukte `--auto`-stap bevat bij een databasefout alleen de SQLSTATE, nooit de SQL met waarden. Geen migratie, geen nieuwe dependencies.
