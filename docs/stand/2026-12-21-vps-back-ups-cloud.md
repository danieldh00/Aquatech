# Backups on the VPS to the cloud, restore test on the home Proxmox (ADR 0165, Daniël 2026-12-21)

1. **What is there:** servertaak `0021-wal-archief-vps.sh` (VPS: key, `.env` defaults, WAL archiving, dump timer, WAL
   and base backup into the mirror, retention after the Drive copy), `0022-hersteltest-proxmox.sh` (home Proxmox: pull,
   HMAC, dump restore + migrations, base + WAL replay, report). 0005/0008/0009/0010 run on a stack with its own
   database. App: Drive copy of `wal/` and `base/` (DriveArchiveCopy), pull API with its own token
   (`app/Domains/Backups/Pull`, `app/Support/ApiToken` shared with the health API), restore-test results via the API,
   Bewaking check `wal-archief`, token card in the Hersteltest tab. Tests: `ops/servertaken/tests/0021.test.sh`,
   `0022.test.sh`, `CloudArchiveTest`, `PullTokenCard.spec.ts`.
2. **What not:** not run on the real VPS/Proxmox yet; no production cutover (DNS, EGRESS=open); the Drive round stays
   hourly (cloud recovery point about an hour).
3. **Builder's choices:** WAL/base in the existing read-only mirror; host deletes local copies only when the app lists
   them as on Drive (with `.hmac`) and a day old; base backup = 0009's full backup with `BACKUP_CHAIN=off`; the Proxmox
   test uses throw-away PostgreSQL containers instead of the whole stack (small VM).
4. **Manual work for the owner:** `docs/vps-develop.md` section "Backups on the VPS and the restore test at home".
