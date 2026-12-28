# PostgreSQL major version change (H-22)

Production runs PostgreSQL 17 in its own container on apps01 (`aquatech-postgres`, `deploy/apps01/compose.localdb.yml`, WAL archive via `compose.wal.yml`). The images in `ops/` pin the major version 17. A major version change is a planned operation, preferably combined with the move to the VPS. The old app and its schema `aquatech` are gone (Melding: TAK-0201, TAK-0205); only the schema `hub` of the new stack matters.

## Preparation (every change)
1. Read the release notes of the new version; check extensions, `COLLATE "C"` and the RLS settings.
2. **Dry run:** restore the newest backup into a throwaway database of the new version with the restore test of the new stack (`ops/servertaken/0007-hersteltest-back-up.sh`, image adjusted temporarily) and let the app check pass. Also run `php artisan migrate` once on that copy (the migration dry run of `0002-stack-bijwerken.sh`).
3. Check WAL archiving (`compose.wal.yml`, `wal/wal-backup.sh`): a new major version starts a new archive; keep the old base backup until the new one succeeds and `servertaken.sh pitr-test` passes.

## Execution (dump and restore, recommended)
For this size dump/restore is simpler and safer than `pg_upgrade`.
1. Announce it in the shop; pick the rollout window (night).
2. Maintenance mode on, fresh full backup (`ops/servertaken/0009-back-ups-beheren.sh`).
3. Stop the app, start the new container version with empty data, restore.
4. Start the app with the runtime role (`app`, never `app_migrate`) and check: Bewaking, smoke test, a test order.
5. Keep the old data directory (`pgdata.voor-upgrade-<date>`) until the new archive and the restore test have succeeded.

## Rollback
Put the old container and data back. Data added since the dump is then lost, so keep maintenance mode on until the checks pass.

## Notes
- The roles `app` (DML) and `app_migrate` (DDL) and the RLS policies must exist after the restore; the backup does not keep roles.
- Turn this runbook into a server task (`AGENTS.md`) once the change is planned.
