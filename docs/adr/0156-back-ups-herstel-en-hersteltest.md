# ADR 0156: Backup schedule, full and per-record restore, full-system restore test

**Status:** valid · **Decided by:** Daniël (TAK-0182, 2026-12-17: incremental daily + full weekly, schedule adjustable in the
app, full and per-record restore, the restore test brings up the whole system bare from a backup and reports how long
that takes) and the builder (design) · **Extends:** ADR 0114 (server backups visible), ADR 0115 (Google Drive copy) ·
**Replaces:** the line "per-record restore does not come along" of ADR 0017/0114

## Why
Before the move to a VPS the owner must be able to prove and use a restore from the new app. The new stack only showed
the nightly dumps and a restore-test result file of servertaak 0007, which was never installed on the server (it was
not in the host-task list). Full restore existed only as host scripts of the old app; per-record restore was dropped.

## Decision
**One link with the host, as for updates (ADR 0147).** The app has no Docker socket, no root and no master key. It
writes small request files in `<stack>/update/request/` (already mounted writable) and reads status files from
`<stack>/update/status/` and the backup mirror (read-only). Servertaak `0009-back-ups-beheren.sh` does the work:
a path unit starts it when a request appears, a 15-minute timer runs the schedule. It trusts nothing in the request
directory (no symlinks, small files, names checked against the files it lists itself, ids in uuid form).

**Backups: PostgreSQL 17 native incremental backups** (`summarize_wal = on`, `pg_basebackup --incremental`,
`pg_combinebackup`). No new host tool (pgBackRest rejected: extra dependency for what the database already does).
- A *chain* = one full backup + the daily incremental backups on top of it. Each backup is a tar of `pg_basebackup -Ft
  -X fetch` (self-contained), encrypted like the dumps (AES-256-CBC, master key, HMAC); its `backup_manifest` is kept
  next to it (needed for the next incremental; it holds file names and checksums only).
- Schedule from the app (`backupSchedule`: full day + time, incremental time, chains to keep). Defaults: full Sunday
  02:00, incremental daily 02:00, keep 4 chains. The newest complete chain is never removed.
- The nightly logical dumps (`pg-backup.sh`) stay: they are the source for per-record restore and the Google Drive copy.

**Full restore** (schema `hub` only; the old app's schema is never touched):
own password + typing the word `TERUGZETTEN` in the app → request → host: safety dump of the current `hub` → stop
`app`/`queue`/`scheduler` (the edge shows the maintenance page) → `ALTER SCHEMA hub RENAME TO hub_voor_herstel_<stamp>`
→ restore the chosen dump (or a dump taken from a combined chain in a throw-away container) as `app_migrate`, copy the
table rights of the role `app` from the renamed schema (keeps revokes of migrations), default privileges again →
`migrate` → start and wait for healthy. Any failure: drop the new `hub`, rename the old one back, start again.
The previous schema is kept 7 days, then dropped by the timer.

**Per-record restore**: the host restores a chosen backup into the read-only schema `hub_herstelbron` (`app` gets
USAGE + SELECT only), kept for 4 hours or until closed. The app compares and restores records from a fixed register
(`RecordRestore::ENTITIES`: table, title, search columns, child tables, columns never restored, lock rule), always
within the organization of the session, in one transaction, with the own password and an audit line. Password hashes,
2FA secrets and tokens are never restored. A locked record (final invoice, accepted quote) is refused.
Addendum 2026-12-28 (Melding: TAK-0531): a customer erased under the AVG never comes back, nor their quotes and work orders. An
accepted quote in the bin only leaves the bin; one removed for good comes back with its acceptance.

**Restore test: the whole system, bare, from the backup** (servertaak 0007, rewritten). Weekly by the app schedule
(`restoreTestSchedule`), or *Nu testen*. Steps, each timed: free-memory check (skips with a warning below 2.5 GB) →
decrypt + combine the newest chain (fallback: newest dump into an empty cluster) → start a separate compose project
`hub-hersteltest` (db on the restored data, migrate, app, ssr, web, queue, scheduler; every network internal, no
egress, mail to the log) → wait until healthy → smoke checks (`/up`, login page, shop home, migrations, row counts
against production) → tear down everything. Result + duration per step + total "blank to live" go into
`hersteltest.json` with a history of 52 runs; the app shows them (Back-ups > Hersteltest, Excel report with a history
sheet) and Bewaking warns on failure, skip, overdue or a boot slower than 15 minutes.

## Consequences
- Disk: one chain ≈ one compressed full copy of the cluster + small daily increments; 4 chains is a few times the
  database size. The disk card and the `make_room` check of the servertaken keep watching.
- Memory: the test runs a second stack for a few minutes; the memory check keeps production safe on a 6 GB VM.
- Host task `032-back-ups-herstel-en-hersteltest` installs 0007 and 0009 on hub-prod (also turns on `summarize_wal`).
- Off-site copies of the physical chain belong to the VPS move (the Drive copy keeps the dumps).
- Every step that reaches the host (schedule, back-up now, test now, uploads, Drive fetch, full restore, opening a
  restore source) acts on the whole database. Besides the right `beheer` it needs exactly one organisation
  (`RequireSingleOrganisation`, 403 `platform_only`; ADR 0011). A second organisation needs a platform-level role first.
  Searching, comparing and putting back a record stay on `beheer`: they filter on `tenant_id`.
