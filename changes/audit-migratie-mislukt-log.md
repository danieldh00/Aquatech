---
titel: Update wacht niet onnodig op een migratie die al is mislukt
---

## Nieuws
- Mislukt een databasemigratie tijdens een update, dan draait de update meteen terug in plaats van tot 30 minuten te wachten. [updates]

## Changelog
- `migrateInTransaction` logt `[migratie] mislukt` bij een fout, zodat `update.sh` (`migration_running`) niet meer op een gestrande migratie wacht (vervolg op TE-05).
