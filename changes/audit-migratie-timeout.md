---
titel: Zware databasemigraties mislukken niet meer door de tijdsgrens
---

## Nieuws
- Een update met een zware databasemigratie wordt niet meer teruggedraaid omdat die langer dan 30 seconden duurt. [updates]

## Changelog
- `migratePg` zet `statement_timeout` voor de migratie op 0 (`SET LOCAL`) en geeft de brug `DATABASE_MIGRATION_TIMEOUT_MS` (standaard 30 minuten) en logt `[migratie] bezig`/`klaar`. `update.sh` wacht tot 30 minuten (`MIGRATION_WAIT_SECONDS`) zolang het log `bezig` meldt. Servertaak `018-update-wacht-op-migratie` vernieuwt update.sh (TE-05).
