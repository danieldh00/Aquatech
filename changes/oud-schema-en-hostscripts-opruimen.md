---
titel: Oude database en serverscripts opgeruimd
---

## Changelog
- Servertaak `0014-oud-schema-verwijderen.sh` (hosttaak 035, Melding: TAK-0205): maakt een versleutelde, gecontroleerde laatste dump van het oude schema `aquatech` (MAC, volledig ontsleutelen, zelfde aantal tabellen) en verwijdert het schema daarna in één transactie; stopt als er nog iets van afhangt of er sessies van de oude rollen open zijn. Oude inlogrollen verliezen LOGIN.
- `pg-backup.sh` maakt een back-up van de schema's die bestaan (`hub` verplicht); `pitr-restore.sh` controleert tabellen van `hub` en stopt/start de app-diensten van `hub-prod` bij een echt herstel; `wal-setup.sh` raakt de oude app niet meer aan (Melding: TAK-0204).
- `servertaken.sh` herbouwd voor de nieuwe stack: `status`, `update`, `migraties`, `pitr-test`, `pitr-herstel`; oude-app-taken zijn no-ops. Oude-app-scripts, units en tests verwijderd (`update.sh`, `restore-test*.sh`, `migration-dry-run.sh`, `runtime-role.sh`, `local-db.sh`, `pve/db-local.sh`, diagnose-scripts).
- `.claude/hooks`: regels voor `hub/` verwijderd (frozen-domain, post-edit, hub-paden in guard en regels).
- Ongebruikte config `database.legacy_schema` en `legacy_master_key_file` verwijderd. ADR 0160.
