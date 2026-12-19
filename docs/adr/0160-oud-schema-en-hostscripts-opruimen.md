# ADR 0160: Drop the old schema and rebuild the host scripts for the new stack

Status: accepted (2026-12-19)

## Context
The old app is gone (Melding: TAK-0201, servertaak 0013), but its database schema `aquatech` and the host scripts that
served it (`deploy/apps01/update.sh`, `restore-test.sh`, `migration-dry-run.sh`, `runtime-role.sh`, `localdb/local-db.sh`,
`pve/db-local.sh` and the update/restore-test units) were still in the repository, and `servertaken.sh update|migraties|status`
still targeted the old container. The nightly `pg-backup.sh` always dumped schema `aquatech`, and the weekly PITR trial
restore checked tables of that schema and restarted the old container. Melding: TAK-0204, TAK-0205.

## Decision
1. **Schema `aquatech` is dropped by one server task** (`ops/servertaken/0014-oud-schema-verwijderen.sh`, host task 035),
   only after: the old app was removed (0013 marker), no object outside the schema depends on it, no session of the old
   roles is open, and an encrypted final dump with HMAC is verified (MAC, full decrypt, same table count as live). The
   drop runs in one transaction; the old login roles lose LOGIN and are dropped when nothing still owns objects. The final
   dump stays in `backups/oud-schema/`, outside every automatic clean-up.
2. **Backups and PITR follow the new stack**: `pg-backup.sh` dumps whichever of `aquatech`/`hub` exists (`hub` required);
   `pitr-restore.sh` checks `hub.migrations`, `hub.tenants`, `hub.users` and stops/starts the app services of `hub-prod`
   for a real recovery. Host task 035 refreshes these scripts before the drop and runs a PITR trial afterwards.
3. **`servertaken.sh` targets hub-prod only**: `status` (containers, version, pending migrations, backups, WAL, timers),
   `update` and `migraties` (both servertaak 0002, after confirmation), `pitr-test` and `pitr-herstel` (with a typed
   confirmation). Old commands `logs` and `schijf` and the old-app host tasks 001-010, 017-023, 027 become no-ops; the
   ledger never loses ids.
4. Old-app scripts, units and their tests are deleted; history stays in git (`git show 8ab44b2cb104:deploy/apps01/<file>`).

## Consequences
- Restoring old data means `pg_restore` of the final dump into a throwaway database (command in the header of 0014).
- The compose files in `deploy/apps01/` stay: the server's compose project still holds PostgreSQL, the tunnel and the WAL archive.
