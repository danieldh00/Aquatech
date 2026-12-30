# ADR 0189: Keep a copy of the backups of the WordPress shop at home

Status: accepted (2026-12-30), builds on ADR 0181 and 0184. The owner asked for an automatic backup of the old shop on the Proxmox,
database dump included, in the same way as the backups of the Hub. Melding: TAK-0608.

## Context
The shop makes a backup every night, but the newest three stay on the same server. When the VPS is lost, the shop is lost. The copy of
the Hub (servertaak 0026) goes through the pull API of the Hub, which only knows files of the Hub. The files of the shop are large and
hardly change, and the VM at home has little room.

## Decision
1. After the nightly backup, servertaak 0024 puts an encrypted copy ready: the database dump each night, all files once in 14 days and
   in between only what changed (incremental archives of GNU tar). The archives of Duplicator and the cache folder are left out.
2. The VM of the restore test fetches it every hour (servertaak 0029). It pulls, as in ADR 0184: the VPS cannot reach the VM, and a copy
   that is there is never overwritten, so whoever takes over the VPS cannot change or remove it.
3. The shop itself hands the files out, at `/health/kopie/`. PHP only checks the token; nginx sends the file, so a large download keeps
   no PHP worker busy. The token is another one than that of the status monitor, and neither opens the door of the other.
4. Key and token are derived from the master key of the Hub, which both sides already have. Nobody has to copy a secret, and the
   vault already holds what is needed for a restore. WordPress can read only the hash of the token; what it can reach is encrypted.
5. A signed list names each file with its SHA-256 and size. The VM keeps a file only when it matches.
6. Kept at home: database dumps 30 days, files 14 days (a full copy stays as long as a later part needs it), always the newest three.
   It stops before less than 8 GB or 10% of the disk would stay free. That is more than the 5 GB of the Hub copy, so the shop never
   takes the room of the Hub.
7. The VM reports each round to the shop. `/health` gets the check `back-up-thuis`: amber after 30 hours, an outage after 52 hours.

## Not chosen
- Through the pull API of the Hub: the shop then depends on the Hub, its container and its releases.
- SSH or rsync from home: that needs a login on the server for the VM.
- A full copy every night: the size of the shop, every night, over the connection at home.
- A backup program such as restic or borg: a new dependency on both sides for what tar and openssl do already.

## Consequences
- A restore needs the full copy and all parts after it up to the chosen night. `0029 --uitpakken` does that and gives a normal backup of 0024.
- The VPS needs room for one full copy and its parts, next to the three backups. The copy never takes the room that the next
  backup needs: without room for a full copy only the changes are added, and when the backup itself gets short the copy on the VPS goes first.
- A new master key on the VPS starts a new full copy at the next `0024 --installeren`; then run `0029 --installeren` too. Older copies
  need the older key.
- The restore was tried in a sandbox. There is no weekly test as the Hub has.
