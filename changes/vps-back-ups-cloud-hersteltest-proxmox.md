---
titel: Back-ups op de VPS naar de cloud, hersteltest op de eigen Proxmox
---

## Nieuws
- [beheer] Op de VPS lopen de back-ups zoals op de huidige server: elke nacht een dump, elke week een volledige back-up en doorlopend de WAL-bestanden. Lokaal blijft één dag staan, de rest staat op Google Drive.
- [beheer] De hersteltest kan nu op een eigen Proxmox thuis draaien: maak het token in Beheer > Systeem > Back-ups > Hersteltest. De uitslag verschijnt op dezelfde plek.
- [beheer] Bewaking controleert het WAL-archief (archivering aan, niets blijft hangen, alles staat op Google Drive).

## Changelog
ADR 0165. Servertaak 0021 (VPS, DB_MODE=eigen): master key, BACKUP_HOME/BACKUP_CHAIN=off/KEEP_HUB_DUMPS=1, archive_command into `<stack>/wal-spool`, nightly dump timer, WAL and newest full backup into the read-only mirror (`backups/wal`, `backups/base`), local retention only after the Drive round lists a file in `update/request/drive-gekopieerd.json`; 0005/0008/0009/0010 accept a stack with its own database (`require_backup_stack`, `backup_home`). compose.db.yaml mounts `/backups` in app/queue/scheduler and `/wal-spool` in db. Drive round copies `wal/` and `base/` subfolders and prunes them (DriveArchiveCopy). Pull API with its own bearer token (`/api/backups/latest`, `/files/{name}`, `/restore-test-result`), token storage and gate shared with the health API (`app/Support/ApiToken`). Servertaak 0022 on the home Proxmox: dump restore + production migrations and base + WAL replay, results via the API (RestoreTest merges them). Bewaking check `wal-archief`.
