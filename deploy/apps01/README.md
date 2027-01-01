# Deploy: apps01 (Proxmox VM)

Production runs on the VM `apps01` (Debian 13, Docker). Since the old app was removed (Melding: TAK-0201, TAK-0204) there
are two parts:

| Path | Content |
|---|---|
| `/opt/aquatech-hub/hub-prod/` | the app (Laravel + Vue): compose project `hub-prod`, server tasks in `ops/servertaken/` (see `ops/README.md`) |
| `/opt/apps/aquatech/` | compose project of the database container `aquatech-postgres` and the tunnel `aquatech-cloudflared` (`compose.yml`, `compose.localdb.yml`, `compose.wal.yml`, `compose.zonder-oude-app.yml` via `COMPOSE_FILE` in `.env`) |
| `/opt/apps/aquatech/pgdata/` | the database files (schema `hub`; the old schema `aquatech` is dropped by servertaak 0014) |
| `/opt/apps/aquatech/secrets/master-key` | master key: encrypts every backup (root, mode 400; copy in the password vault) |
| `/opt/apps/aquatech/backups/postgres/` | nightly encrypted dumps (`pg-backup.sh`, `aquatech-pg-backup.timer`, 02:30): `hub-<stamp>.dump.enc` + `.hmac` |
| `/opt/apps/aquatech/backups/oud-schema/` | the final dump of the old schema `aquatech` (servertaak 0014), outside every clean-up |
| `/opt/apps/aquatech/backups/basebackup/`, `wal-archive/` | WAL archiving and base backups for point-in-time recovery (below) |
| `/opt/apps/aquatech/update/status/` | `host-tasks.json` (ledger of the fixed server tasks), `wal-archive.json`, `pitr-test.json` |

Updates of the app: every master push builds signed images; `hub-prod-bijwerken.timer` runs servertaak 0006 -> 0002 every
quarter of an hour (backup, migration dry run, migrate, restart, health check, rollback). See `ops/README.md`.

## Fixed server tasks from the Proxmox host

`pve/servertaken.sh`, run as root on the Proxmox host. It finds `apps01` (LXC via `pct exec`, VM or plain host via ssh,
`APPS01_SSH=daniel@apps01` + `sudo -n`), sends itself there on stdin and runs there; nothing is installed on the server and
no secrets cross the connection or appear in the output.

| Command | What it does | Changes production? |
|---|---|---|
| `status` (default) | containers of `hub-prod` and the database/tunnel, version via `web` -> `/api/health`, available build, update timer, pending migrations, disk and memory, age of the nightly dump and the WAL base backup, timers, last PITR trial; exit 1 on an error | no |
| `update` | checks the channel (0002 `--controleren`); only with a newer build: servertaak 0002 (same path as the timer) | yes, after confirmation |
| `migraties` | pending migrations (`php artisan migrate:status` in `app`); only when some are pending: 0002 `--force` (backup, dry run, migrate, rollback on failure) | yes, after confirmation |
| `pitr-test` | trial point-in-time restore in a throw-away container without network | no |
| `pitr-herstel ["YYYY-MM-DD HH:MM"]` | real point-in-time restore (below) | yes, after confirmation |
| `openstaand` | runs every pending host task (`HOST_TASK_IDS`) at a fixed commit (`TASKS_REF`) and records it in the ledger | yes, after confirmation |

**Pending server tasks** go through a fixed starter on the Proxmox host, `/usr/local/sbin/aquatech-servertaken` (source
`pve/aquatech-servertaken.sh`). It fetches `servertaken.sh` at the newest master commit, checks only the syntax and runs it
exclusively via ssh on apps01, never on the host itself. Updating the starter is manual on purpose. `lijst` only shows what is pending.
Claude can start pending tasks through the gate in `poort/` (ADR 0197), once the owner has installed it.

Options: `--yes` (or `YES=1`) skips the confirmation; `APPS01_NAME`, `APPS01_CTID`, `APPS01_VMID`, `APPS01_SSH`, `APP_DIR`,
`HUB_ROOT`. Without a terminal and without `--yes` it stops without changing anything.

## Database, backups and point-in-time recovery

- **Nightly dump** (`localdb/pg-backup.sh`): every schema that exists gets an encrypted, verified `pg_dump` with HMAC;
  a missing schema `hub` is an error, the old schema `aquatech` is skipped once dropped. Retention 14 days, Sundays 56
  days, newest 3 always. Restoring is done from the app (Beheer > Systeem > Back-ups, servertaak 0009); disaster recovery
  on a rebuilt server: `docs/noodherstel-nieuwe-stack.md`.
- **WAL archiving** (structural gaps H-04; host task 024, scripts in `wal/`): PostgreSQL writes every WAL segment (at
  least every 5 minutes, `archive_timeout=300`) compressed to `wal-archive/`. Every night at 03:15 `wal-backup.sh base`
  makes an encrypted base backup (`backups/basebackup/base-<stamp>.tar.gz.enc` with `.hmac` and `.startwal`)
  and removes WAL no longer needed. Servertaak 0010 keeps only the newest base backup (disk space, TAK-0186), so this goes
  back to last night at most; for an older moment restore a dump or the backup chain from the app; `wal-backup.sh status` (every 10 minutes) writes `update/status/wal-archive.json` for
  monitoring. Limitation: the archive is on the same disk as the database; it helps against a broken database or a bad
  change, not against losing the server.
- **Trial restore**: every Sunday 05:00 `pitr-restore.sh test` restores the newest base backup plus all WAL into a
  throw-away database without network, after checking that no WAL file is missing or damaged, and checks schema `hub` (migrations, organisations, users); result in
  `update/status/pitr-test.json`, which Bewaking in the app reads too (handed on by servertaak 0009). By hand: `servertaken.sh pitr-test`.
- **Real restore**: `servertaken.sh pitr-herstel "2026-11-30 14:35"` (Dutch time; without a time up to the last archive).
  It stops the app services of `hub-prod` (`app`, `queue`, `scheduler`; the edge shows its maintenance page) and the
  database, keeps the current `pgdata` as `pgdata.voor-pitr-<stamp>`, puts the restored database in place and starts
  everything again; on failure the old state comes back. Pick the moment just before the mistake; everything after it is
  gone (Mollie payments can be reconciled again).
- **Undo archiving**: remove `:compose.wal.yml` from `COMPOSE_FILE`, `ALTER SYSTEM RESET archive_mode; ALTER SYSTEM RESET
  archive_command;`, restart `aquatech-postgres` and switch off the three `aquatech-wal-*.timer`. A failed setup rolls
  itself back.

## Publicly reachable

Cloudflare tunnel `apps01` (remote-managed, token in `/opt/apps/aquatech/.env`), route to `http://hub-web:8080`.

### Cloudflare cache rule for photos (once, in the Cloudflare dashboard)

Cloudflare only caches addresses with a file extension by default. Article photos (`/artikelfoto/<id>` and the thumbnail
`/artikelfoto/<id>/klein`) and files from the page editor (`/media/…`) have none and so always come from the server
(`cf-cache-status: DYNAMIC`). The server already sends `Cache-Control: public, max-age=31536000, immutable`; the ids cannot
be guessed and an image never changes under the same id, so caching is safe.

1. Cloudflare -> the domain -> *Caching* -> *Cache Rules* -> *Create rule*.
2. Name: `Artikelfoto's en media`. Condition (*Custom filter expression*), without `matches` (regular expressions need a
   Business plan; `starts_with` works on the free plan):
   `(starts_with(http.request.uri.path, "/artikelfoto/")) or (starts_with(http.request.uri.path, "/media/"))`.
   In the editor without code: *URI Path* *starts with* `/artikelfoto/`, then *Or* and *URI Path* *starts with* `/media/`.
3. *Cache eligibility*: *Eligible for cache*. *Edge TTL*: *Use cache-control header if present* (otherwise 1 year). *Browser TTL*: *Respect origin*.
4. Save and check: `curl -sI https://<web address>/artikelfoto/<id>/klein | grep -i cf-cache-status` gives `HIT` on the second call.

Not for HTML or `/app/…`: those hold sessions and prices per customer.
