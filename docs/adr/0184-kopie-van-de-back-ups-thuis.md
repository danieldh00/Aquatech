# ADR 0184: Keep a copy of the backups at home

Status: accepted (2026-12-29), builds on ADR 0165. The owner asked: the backup of the Hub must also be put on the Proxmox,
with as few server commands as possible.

## Context
The VPS keeps about a day of backups. Older ones only exist when Google Drive is connected, which is postponed for the VPS.
The restore test at home (servertaak 0022) fetches the newest backup every week and removes it after the test. When the VPS is
lost or taken over, nothing older than a day is left.

## Decision
1. The Docker VM of the restore test on the home Proxmox keeps the copies (servertaak 0026). It has the address, the token and
   the master key already, so nothing new has to be entered, and it can check each file with its HMAC before it counts.
2. It fetches, the VPS cannot send: the VPS has no way to reach the VM. A copy is never overwritten, and its age counts from the
   day it was fetched, so whoever takes over the VPS cannot remove or replace a copy.
3. Every hour, over the existing pull API. The loss after a disaster is then about an hour plus 15 minutes.
4. Kept: nightly dumps 30 days, full backups with WAL 14 days, always the newest three and two. It stops fetching when less than
   5 GB or 10% of the disk would stay free.
5. Each round is reported (`POST /api/backups/copy-result`, same token). Bewaking warns after a day without a good round, or a day
   after the first report when none succeeded yet.

## Not chosen
- A script on the Proxmox host itself. The starter there on purpose runs nothing from the repository on the host, so that a bad
  commit never reaches the machine under all VMs. `COPY_DIR` can point to a share when the copies must live outside the VM.
- A key for SSH from home to the VPS, as aquatechservice.nl uses: the pull API does the same without a login on the server.

## Consequences
- The VM holds the copies, the master key and, for the restore test, the app key. That was already so for the test; treat it as a
  machine with customer data.
- It is no off-site copy of apps01, which runs on the same Proxmox. apps01 is the test environment, with its own copy on Drive
  when that is connected.
- Backups of the WordPress shop are not in it: the pull API only knows the files of the Hub. They have their own copy: ADR 0189.
