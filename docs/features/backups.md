# Back-ups
Admins see the server's database backups and their status, set the backup schedule, restore (the whole database or single records), run the full-system restore test, and optionally copy backups to a connected Google Drive. Everything is managed on this one page, including the Google Drive connection (TAK-0316).
Where: frontend/src/views/BackupsView.vue, frontend/src/components/backups/, frontend/src/components/backups/DriveSection.vue, frontend/src/views/koppelingen/GoogleDriveTerugView.vue, backend/app/Domains/Backups/ (ServerBackups, BackupHost, RecordRestore, RestoreTest, DriveFetch, DriveBackup, BackupStatus), ops/servertaken/0007-hersteltest-back-up.sh, ops/servertaken/0009-back-ups-beheren.sh, ops/servertaken/0010-schijfruimte-vrijmaken.sh
ADR: 0114, 0115, 0156, 0160

Schedule (ADR 0156): weekly full physical backup + daily incremental (PostgreSQL 17), weeks kept, set in Beheer > Systeem > Back-ups; the app writes update/request/back-up-schema.json, servertaak 0009 reads it every quarter hour. "Nu back-up maken" and "Nu testen" are requests (back-up-aanvraag.json).

Restoring: choose a server dump, a backup from a chain, an uploaded file (in pieces of 4 MB, at most 4 GB, optional .hmac) or one fetched from Google Drive (queue job). Full restore asks password + TERUGZETTEN; the host makes a safety backup, keeps the old schema 7 days, migrates and starts the app. Single records: the host opens the backup as read-only schema hub_herstelbron (4 h); RecordRestore::ENTITIES lists the kinds (klanten, artikelen, leveranciers, offertes with lines, werkorders); answered quotes stay locked.

Restore test: a complete separate system in its own containers without internet, timed from blank to healthy, smoke checks and table/row compare; hersteltest.json keeps the last run + 52 earlier; Excel export GET /api/admin/backups/restore-test/export (sheets Hersteltest, Stappen, Controles, Historie); Bewaking check `hersteltest` (also warns on a skipped run).

Disk usage: servertaak 0008 writes backups/schijf.json (free %, main users); the card "Schijfruimte van de server" shows it (backend/app/Domains/Backups/DiskUsage.php).

Disk guard (TAK-0186): 0009 and 0007 estimate the size of the backup or restore test first (back-up-lib.sh `estimate_backup_kb`/`estimate_restore_kb`) and skip with state `overgeslagen` when less than 10% of the disk would stay free; back-ups.json carries `space` (free, total, next full/incremental MB), shown on the schedule card. Bewaking: `schijf` warns below 12 GB free on the host (updates stop below 8 GB, error; an absolute bound since TAK-0311, was 20%) or when the next full backup does not fit; `fysieke-back-up` reports a failed (fout) or skipped (waarschuwing) run. Servertaak 0010 frees space with a fixed retention (newest 7 new-stack dumps, 3 old-app dumps and app backups, newest old-app base backup + its WAL, unused hub images; never chains, key or pgdata), dry run by default, daily timer with `--installeren`.

Nightly dump and point-in-time recovery (host side, outside the app): `deploy/apps01/localdb/pg-backup.sh` (aquatech-pg-backup.timer) dumps schema `hub` encrypted with HMAC; WAL archiving + base backups `deploy/apps01/wal/` with a weekly PITR trial restore that checks `hub` tables. Fixed command `servertaken.sh status|pitr-test|pitr-herstel` on the Proxmox host. The old schema `aquatech` is dropped by servertaak 0014 after a verified final dump in `backups/oud-schema/` (TAK-0205, ADR 0160).

Drive copy password (TAK-0192, TAK-0309): PUT /api/admin/backups/drive asks the own password (UpdateDriveRequest, ChecksPassword) when the copy is on and the change switches it off, keeps fewer days, or points it elsewhere: another client ID, redirect URI or folder (compared after DriveSettings::cleanConfig) or a client secret that differs from the stored one. First-time setup while the copy is off needs no password. Each change is audited (`backup_drive.ingesteld`); no extra mail.

Tabs (TAK-0316): Overzicht (status cards, schedule, server back-ups), Terugzetten (restore, upload, from Drive, records), Hersteltest, Google Drive; the open tab follows the address hash (`#terugzetten`, `#hersteltest`, `#drive`).

Google Drive tab (TAK-0316): connection, settings, upload now, test, what is on Drive and the log are the tab `#drive` of Back-ups (DriveSection.vue, plus the check of the copy); the old screen under Beheer > Koppelingen and its menu item are gone, `/beheer/koppelingen/google-drive` redirects to `/beheer/systeem/back-ups#drive`. The Google return path `/beheer/koppelingen/google-drive/terug` stays (it is registered at Google; DriveSettings::CALLBACK_PATH) and sends back to Back-ups#drive.

Overzicht tab (TAK-0320): four status cards side by side, each as tall as its own content; restore-test checks behind "Details", disk usage as a meter with the split behind "Waar de ruimte heen gaat".

Header bar (TAK-0319): the bar is sticky, so sticky elements use `top: var(--topbar-height)` (guards: `frontend/src/__tests__/sticky-offsets.spec.ts`, e2e `findHeaderOverlap` in screens.spec.ts); the Beheer menu column keeps below the bar and scrolls inside itself when long.
