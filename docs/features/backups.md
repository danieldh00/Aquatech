# Back-ups
Admins see the server's database backups and their status, set the backup schedule, restore (the whole database or single records), run the full-system restore test, and optionally copy backups to a connected Google Drive.
Where: frontend/src/views/BackupsView.vue, frontend/src/components/backups/, frontend/src/views/koppelingen/GoogleDriveView.vue, backend/app/Domains/Backups/ (ServerBackups, BackupHost, RecordRestore, RestoreTest, DriveFetch, DriveBackup, BackupStatus), ops/servertaken/0007-hersteltest-back-up.sh, ops/servertaken/0009-back-ups-beheren.sh, ops/servertaken/0010-schijfruimte-vrijmaken.sh
ADR: 0114, 0115, 0156

Schedule (ADR 0156): weekly full physical backup + daily incremental (PostgreSQL 17), weeks kept, set in Beheer > Systeem > Back-ups; the app writes update/request/back-up-schema.json, servertaak 0009 reads it every quarter hour. "Nu back-up maken" and "Nu testen" are requests (back-up-aanvraag.json).

Restoring: choose a server dump, a backup from a chain, an uploaded file (in pieces of 4 MB, at most 4 GB, optional .hmac) or one fetched from Google Drive (queue job). Full restore asks password + TERUGZETTEN; the host makes a safety backup, keeps the old schema 7 days, migrates and starts the app. Single records: the host opens the backup as read-only schema hub_herstelbron (4 h); RecordRestore::ENTITIES lists the kinds (klanten, artikelen, leveranciers, offertes with lines, werkorders); answered quotes stay locked.

Restore test: a complete separate system in its own containers without internet, timed from blank to healthy, smoke checks and table/row compare; hersteltest.json keeps the last run + 52 earlier; Excel export GET /api/admin/backups/restore-test/export (sheets Hersteltest, Stappen, Controles, Historie); Bewaking check `hersteltest` (also warns on a skipped run).

Disk usage: servertaak 0008 writes backups/schijf.json (free %, main users); the card "Schijfruimte van de server" shows it (backend/app/Domains/Backups/DiskUsage.php).

Disk guard (TAK-0186): 0009 and 0007 estimate the size of the backup or restore test first (back-up-lib.sh `estimate_backup_kb`/`estimate_restore_kb`) and skip with state `overgeslagen` when less than 10% of the disk would stay free; back-ups.json carries `space` (free, total, next full/incremental MB), shown on the schedule card. Bewaking: `schijf` warns below 25% free on the host (updates stop at 20%, error) or when the next full backup does not fit; `fysieke-back-up` reports a failed (fout) or skipped (waarschuwing) run. Servertaak 0010 frees space with a fixed retention (newest 7 new-stack dumps, 3 old-app dumps and app backups, newest old-app base backup + its WAL, unused hub images; never chains, key or pgdata), dry run by default, daily timer with `--installeren`.
