# Noodherstel nieuwe stack (disaster recovery runbook)

Melding: TAK-0187. When apps01 (or its disk) is lost, this brings the new stack (backend/ Laravel + frontend/ Vue) back
on a bare server from a backup and the master key. Every server step is a numbered server task from `ops/servertaken/`,
run as root from a fixed commit SHA (see `ops/README.md`). The old app has its own runbook
(`deploy/apps01/README.md`, *Noodherstel na verlies van apps01*); it is only needed for the fallback.

Target: the app runs again with the data of the newest backup. Expected loss: everything after that backup
(the nightly dump, or the last physical backup when its disk survived). On the VPS (WAL archive on Google Drive,
ADR 0165) the loss is at most the last WAL segments that did not reach Drive (archive every 15 minutes, Drive round
every hour): use *Restore from base backup + WAL* below instead of step 5. Expected time: 1 to 2 hours, most of it the
server install and the restore itself.

## What must exist outside the server (check twice a year)

Without these the data cannot be read back. None of them is in the repo, chat, mail or on Google Drive next to the
backups.

| What | Where it lives on the server | Off-site copy | Why |
|---|---|---|---|
| Master key | `/opt/apps/aquatech/secrets/master-key` | password vault | decrypts every dump, physical backup and Drive copy |
| `app_key` of the new stack | `/opt/aquatech-hub/hub-prod/secrets/app_key` | password vault | Laravel encrypts stored secrets (Mollie, DPD, AI keys) and sessions with it; a new key makes them unreadable |
| Cloudflare tunnel token | tunnel container of the old app | Cloudflare dashboard (can be regenerated) | public address |
| GitHub access for GHCR | server login | GitHub account (new token possible) | pull the signed images |
| Google account of the Drive backups | Beheer > Koppelingen > Google Drive (in the database) | password vault (Google login) | the Drive credentials live inside the database: before the restore the copies can only be downloaded by hand in Google Drive |
| Microsoft Graph client secret (mail) | `secrets/graph_client_secret` | Entra ID (new secret possible) | mail |

The database passwords (`db_migrate_password`, `db_app_password`, `db_superuser_password`) do not need an off-site copy:
0001 makes new ones and the restored data does not depend on them.

Check: Beheer > Systeem > Back-ups shows the fingerprint of the master key; compare it with the vault copy
(`docs/sleutelbeleid.md`).

## Where the backups are

1. **Google Drive** (off-site): the encrypted copies `hub-<date>-<time>.dump.enc` with `.hmac`, uploaded by the app
   (Beheer > Koppelingen > Google Drive). Download the newest one plus its `.hmac` in the Google Drive website.
2. **The copy at home** (the VPS, ADR 0184): the VM of the restore test, see *Copy at home* below. Without Google Drive this is the
   only copy outside the VPS.
3. **The old server's disk**, when it survived: `/opt/apps/aquatech/backups/postgres/hub-*.dump.enc` (nightly dumps) and
   `/opt/aquatech-hub/hub-prod/fysiek/` (physical chains, newer than the nightly dump). A physical chain is restored
   from the app after step 5 (Beheer > Systeem > Back-ups > Terugzetten, source *Keten*) once its folder is copied back.

## Steps

1. **Server.** A VM with Debian 12, Docker Engine with the compose plugin, git, openssl, cosign (old server task 011
   installs it). At least 4 GB RAM, 2 vCPU and a disk of at least four times the size of the database plus 20 GB
   (server task 0008 shows the current sizes). No public ports; the Cloudflare tunnel is the only way in.
2. **Keys back.** As root: create `/opt/apps/aquatech/secrets/` (mode 0700) and put the master key from the vault in
   `master-key` (mode 0400). Create `/opt/aquatech-hub/hub-prod/secrets/` (mode 0700) and put `app_key` from the vault
   there (mode 0444). 0001 never overwrites an existing secret, so the old `app_key` stays.
3. **Stack with its own database.** Server task 0001 with `DB_MODE=eigen` (the old app's PostgreSQL is gone), the same
   `APP_URL`/`APP_DOMAIN` as before and the commit SHA of the newest release:
   `APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=eigen ops/servertaken/0001-stack-aanmaken.sh hub-prod <sha>`.
   Then `0002-stack-bijwerken.sh hub-prod --force`: pulls the signed images, makes the empty schema and starts the stack.
   A new stack follows the image channel `master`, the only channel `images.yml` publishes (TAK-0329).
4. **Backup file on the server.** Copy the downloaded `hub-<date>-<time>.dump.enc` and its `.hmac` to a folder that only
   root can read (for example `/root/noodherstel/`).
5. **Restore.** `ops/servertaken/0009-back-ups-beheren.sh hub-prod --noodherstel /root/noodherstel/hub-<date>-<time>.dump.enc`.
   It checks the HMAC and the contents with the master key, makes a safety dump of the empty schema, stops the app,
   restores the backup, migrates it to the running version and starts the app (same steps as *Terugzetten* in the app).
   A failure leaves the previous (empty) state running and prints the reason. The outcome is in
   `update/status/herstel.json` and later in Beheer > Systeem > Back-ups.
6. **Public again.** Point the Cloudflare tunnel's public hostname to `http://hub-web:8080` (new tunnel token if the old
   one was lost) and log in. Two-step verification codes keep working (they are in the database).
7. **Set up the rest.** First, on a stack that archives WAL to Google Drive (`0021`), rename the folders `wal` and
   `base` in the back-up folder on Drive to `wal-old-<date>` and `base-old-<date>`, *before* `0021 --installeren`. The
   rebuilt database starts its own WAL row; mixed with the old one the segments no longer fit together and a next
   restore fails (Melding: TAK-0527). The app makes new folders. Delete the old ones once the first new base backup is
   on Drive and step 8 is fine. Then: `0009 --installeren` (backup schedule and first full backup), `0007 --installeren`,
   `0006 --installeren` (updates from the app), `0008 --installeren` and `0010 --installeren`.
   In the app: Beheer > Koppelingen > Google Drive, check that the connection still works (connect again when it asks).
8. **Check.** Bewaking shows no errors; Beheer > Systeem > Back-ups shows a new full backup; a quote, an invoice PDF and
   a webshop order open; a test mail arrives.

## Restore from base backup + WAL (VPS, ADR 0165; Melding: TAK-0329)

For a stack with its own database whose WAL archive is on Google Drive. It brings the database back to the last
archived WAL segment instead of the last nightly dump. Use it on a rebuilt server (after steps 1 to 3) or on the running
server when the data is damaged.

1. **Master key.** `0021-wal-archief-vps.sh <stack> --sleutel-zetten` and paste the master key from the vault
   (on a rebuilt server; an existing key is never overwritten). `0021 --diagnose` shows its fingerprint.
2. **Files from Google Drive.** In the back-up folder on Drive: from subfolder `base` the newest
   `base-<stamp>-<segment>.tar.enc` with its `.hmac`; from subfolder `wal` every `wal-*.gz.enc` with its `.hmac`
   (older ones than the base are ignored). Put them all in one folder that only root can read, for example
   `/root/noodherstel/`.
3. **Restore.** `ops/servertaken/0009-back-ups-beheren.sh <stack> --noodherstel-wal /root/noodherstel`.
   It checks every HMAC with the master key, refuses when the first WAL segment of the base is missing or the row of
   segments has a hole (it names the missing file; `WAL_GAP=toestaan` restores up to the hole when the file is gone), makes a safety
   dump when the database still runs, stops the stack, keeps the current data in the Docker volume
   `<volume>_voor_herstel_<stamp>`, unpacks the base, replays the WAL without network, sets this stack's own database
   passwords again, empties cache and queue and starts the stack. Any failure puts the kept data back and starts the
   stack as it was. The outcome is in `update/status/herstel.json` and in Beheer > Systeem > Back-ups.
4. **Check** as in step 8, then remove the kept volume (`docker volume rm <volume>_voor_herstel_<stamp>`; the task
   prints its name) and the folder of step 2. On a rebuilt server, first rename the old `wal` and `base` folders on Drive
   (step 7 above) and only then run `0021 --installeren` again.

The `app_key` must be the one of the lost server (step 2 of the list above), as with a dump.

## Copy at home (VPS, ADR 0184; Melding: TAK-0577)

The WordPress shop is another copy with its own steps: `docs/vps-wordpress-shop.md`, *Copy at home*.

The VM of the restore test keeps every backup of the VPS in `/var/lib/aquatech-kopie` (or the folder in
`/etc/aquatech-hersteltest/kopie-map`), at most an hour behind. The files are the same as on Google Drive, still encrypted.

1. `0026-kopie-bewaren-proxmox.sh --diagnose` on the VM shows the newest files and the time of the last round.
2. Copy to a root-only folder on the new server, for example `/root/noodherstel/`: the newest `base-*.tar.enc` and every `wal-*.gz.enc`,
   each with its `.hmac`. That folder is step 2 of *Restore from base backup + WAL*; go on with step 3 there. To go back to one
   night, copy one `hub-*.dump.enc` with its `.hmac` and use step 5 of *Steps*.
3. Was the VPS taken over? Then choose a backup from before that moment. For a full backup that is not the newest one, copy it with
   the WAL files from the segment in its name up to the one in the name of the next full backup.
4. The new server makes its own database, and 0026 keeps its files apart from the old ones by itself. Make a new token in the app (tab
   Hersteltest) when the old one was not restored, and set it on the VM with `0022 --instellen`.

## Practice

The weekly restore test (server task 0007) already brings the whole stack up bare from a backup in separate containers
without internet and times it: that covers steps 3 to 5 every week. The steps above (with `--noodherstel` and `--noodherstel-wal`) are covered
by `ops/servertaken/tests/0009.test.sh` with a fake Docker; the weekly restore test at home (servertaak 0022) replays a
real base backup + WAL every week. Once a year, and after a big change of the server setup, walk through the
whole runbook on a throw-away VM on the Proxmox host with a real Drive copy and the vault keys, and note the date and
the time it took here:

| Date | Who | Time from bare VM to login | Notes |
|---|---|---|---|
| | | | |
