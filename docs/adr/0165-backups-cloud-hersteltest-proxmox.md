# ADR 0165: Back-ups in the cloud, restore test on the home Proxmox

Status: accepted (2026-12-21), builds on ADR 0114, 0115, 0156, 0164. Decision of Daniël, 2026-12-21: after the move to
one VPS the server keeps at most one day of back-ups locally, everything older lives in the cloud, and the restore test
runs on his own Proxmox environment instead of on the production machine.

## Context
On apps01 everything is local: nightly dumps (7 kept, `0010`), a weekly full + daily incremental physical chain (`0009`),
WAL archiving, and a weekly full-system restore test (`0007`) that starts a second copy of the whole stack next to
production (1.5 to 2.5 GB extra memory, a lot of disk). The Google Drive copy (ADR 0115) already uploads the nightly
dumps with their `.hmac` and prunes by `keep_days`. A single 4 GB VPS has no room for the restore test, and local copies
on the machine that fails do not protect against losing that machine.

## Decision
1. **Cloud = the existing Google Drive copy.** It holds the nightly encrypted dump + `.hmac` of the last `keep_days` days
   (default as set in the app, newest 3 always stay). No second storage service, no new dependency.
2. **Local = one day.** On the VPS `KEEP_HUB_DUMPS=1` (new `.env` setting read by `0010`; today fixed at 7). The dump of
   last night is the buffer between making it and the Drive upload; a failed upload stays visible in Bewaking
   (`fysieke-back-up`, Drive check).
3. **WAL and weekly base backup go to the cloud too** (decision Daniël 2026-12-21, card: "WAL naar de cloud"; the
   alternative "daily dump + snapshot only" was declined). PostgreSQL's `archive_command` writes to a local spool; the
   Drive copy (same connection, one folder per kind: `dump/`, `wal/`, `base/`) uploads each WAL file and the weekly base
   backup, each encrypted with its `.hmac`, and deletes the local copy only after a verified upload. Locally at most one day
   (and the newest base backup) is kept. Recovery point is minutes, as on apps01. `0009`'s incremental physical chain is
   not used on the VPS (`BACKUP_CHAIN=off`): base backup + WAL replace it. Cost: WAL volume on Drive (pruned with the
   base backups it belongs to) and a longer restore (download + replay). The TransIP snapshot stays as a third layer.
   If Drive is unreachable the spool keeps growing: Bewaking warns on spool age and a disk guard stops at the existing
   free-space limits.
4. **The restore test runs on the Proxmox** (a small VM with Docker, no inbound connection from the internet): a new
   task `0022-hersteltest-proxmox.sh` PULLS the newest dump from the production app, restores it into a throwaway
   `hub-hersteltest` project with the production images (compose.hersteltest.yaml, internal networks only), runs the same
   smoke checks as `0007` and reports the outcome back. Once a week it does a point-in-time trial from base backup +
   WAL pulled the same way (replaces the weekly PITR trial of apps01, task 024). Nothing connects from the VPS to the home network.
5. **Pull API** (same pattern as the health API, ADR 0163): `GET /api/backups/latest?kind=dump|base|wal` and a listing
   (newest dump or base backup + `.hmac`, WAL files after it, streamed from Drive through the app or from the spool) and `POST /api/backups/restore-test-result` (the `hersteltest.json` document),
   both with a dedicated bearer token made in Beheer > Systeem > Back-ups (shown once, SHA-256 hash stored, 60 calls a
   minute). The token can do nothing else. The result lands in the same place `0007` writes today, so the Hersteltest
   tab, the Excel export and the Bewaking check `hersteltest` keep working; a missing result for more than 9 days warns.
6. **The master key must be on the Proxmox** to decrypt the dump (key policy, `docs/sleutelbeleid.md`: the Proxmox host
   is already a listed place, 2FA required). The key is never sent through the API and never in a backup.
7. `0007` stays for apps01 as long as it runs there; on the VPS its unit is not installed.

## Consequences
- Production no longer needs the headroom of a second stack: one 4 GB VPS is enough (ADR 0164).
- Restoring after losing the VPS needs the Drive copy plus the master key from the vault, as in the noodherstel runbook.
- If the home connection or Proxmox is down, the test is late (the 9-day warning), not production.
- Build order, one PR: (a) `KEEP_HUB_DUMPS`/`BACKUP_CHAIN` in `0010`/`0009`, WAL/base spool + upload job (`SyncDriveJob`
  for `wal/` and `base/`) with tests; this slice is the largest and goes first; (b) token + the two API routes
  with tests (401/403/422, tenancy, rate limit); (c) `0022` + Proxmox runbook;
  (d) feature doc `docs/features/backups.md` and the Beheer text.

## Implementation (2026-12-21)
- Task numbers: `0021-wal-archief-vps.sh` (VPS side: key, `.env` defaults, archiving, dump timer, WAL/base shipping,
  local retention) and `0022-hersteltest-proxmox.sh` (Proxmox side); 0016 was already taken.
- WAL/base files are put in the existing read-only mirror (`backups/wal`, `backups/base`), so the app reads them the
  way it reads the dumps. The host learns what is on Drive from `update/request/drive-gekopieerd.json` written by the
  Drive round; a name only counts with its `.hmac` on Drive. The app can at most make the host keep files longer.
- The weekly base backup is 0009's full backup with `BACKUP_CHAIN=off` (no incremental, newest kept); its first WAL
  segment comes from `backup_manifest` and is part of the file name.
- The Drive round stays hourly: the cloud recovery point is about an hour plus `archive_timeout` (15 min); locally the
  spool and mirror hold the last day, the TransIP snapshot is the third layer.
- Routes: `/api/backups/latest`, `/api/backups/files/{name}`, `/api/backups/restore-test-result`; token and gate share
  `app/Support/ApiToken` with the health API.
- 0022 does not start the whole stack (compose.hersteltest.yaml): on the small home VM it restores the dump into a
  throw-away PostgreSQL and runs the production image's migrations against it (as the pre-update dry run does), and
  replays base + WAL in a second throw-away PostgreSQL. Both on internal networks only.
