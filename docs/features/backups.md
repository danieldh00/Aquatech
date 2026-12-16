# Back-ups
Admins see the server's database backups and their status, run a restore check, and optionally copy backups to a connected Google Drive.
Where: frontend/src/views/BackupsView.vue, frontend/src/views/koppelingen/GoogleDriveView.vue, backend/app/Domains/Backups/ServerBackups.php, backend/app/Domains/Backups/DriveBackup.php, backend/app/Domains/Backups/BackupStatus.php
ADR: 0114, 0115

Excel export of the last restore test: GET /api/admin/backups/restore-test/export (outcome and checks sheets, button in the Hersteltest card).

Disk usage: servertaak 0008 writes backups/schijf.json (free %, main users); the card "Schijfruimte van de server" shows it (backend/app/Domains/Backups/DiskUsage.php).
