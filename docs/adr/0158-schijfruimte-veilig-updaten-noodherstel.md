# ADR 0158: Disk guard, backup and migration dry run before an update, disaster recovery

**Status:** valid · **Decided by:** the builder (TAK-0186, TAK-0187, 2026-12-18, audit new stack 1.96.8 findings T-01..T-05)
under Daniël's standing rule "don't wait, pick the advised option" · **Extends:** ADR 0156 (backups and restore test),
ADR 0147 (updates from the app)

## Why
- apps01 had about 19% free; below 20% `require_disk` refuses every update, and a physical backup or restore test could
  fill the disk and stop PostgreSQL for both apps.
- 0002 migrated production directly: a migration that fails on real data was only seen in production, without a fresh
  backup taken right before it.
- There was no recovery procedure for the new stack after loss of the server.

## Decision
- **Estimate before writing.** A backup needs the newest full backup + 20% (full) or twice the newest incremental (at
  least a tenth of the full one); a restore test needs every part of the chain plus the combined data directory + 10%.
  It only starts when 10% of the disk stays free afterwards; otherwise state `overgeslagen` with the reason. The
  host reports free space and next sizes in back-ups.json; Bewaking warns at 25% and errors at 20% (the update limit).
- **Fixed retention, servertaak 0010.** Newest 7 new-stack dumps, 3 old-app dumps and app backups, newest old-app base
  backup with its WAL; unused hub images. Never chains, master key, secrets, pgdata or a host-wide prune. Dry run by
  default; daily timer.
- **Before an update (production only).** Backup: reuse a dump of the last hour, else a safety dump. Then the new image
  runs `php artisan migrate` (not the migrate role: no takeover imports) as `app_migrate` on a throw-away PostgreSQL with
  the dump (internal network, roles as `10-roles.sh`), max 600 s. Fails = stop, images marked failed, reason in run.json;
  cannot run (restore of the copy fails) = warning, update goes on (as before this check). `MIGRATION_DRYRUN=off`
  skips only the dry run. A first install is left alone.
- **Disaster recovery.** `0009 --noodherstel <file>` runs the app's full restore from a fetched file; with
  `DB_MODE=eigen` the stack's own database container is production. Runbook `docs/noodherstel-nieuwe-stack.md`; the
  stack's `app_key` joins the master key in the password vault.

## Consequences
- An update with new migrations takes a few minutes longer (backup + copy). A backup older than an hour is never the
  only safety net of an update.
- The old app's backup scripts keep their own longer retention; 0010 trims daily after them.
