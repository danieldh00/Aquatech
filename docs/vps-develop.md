# VPS: develop stack (hub-test) with its own tunnel

Goal: the stack runs on the VPS at a develop hostname (`<host>` below; the repository is public, so the real name only
lives in Cloudflare and in the server's `.env`). Design: ADR 0164. Nothing here touches apps01.

## Order

1. **Cloudflare (once, already done by Claude 2026-12-21).** Tunnel `hub-develop` (remote config) with public hostname
   `<host>` → `http://hub-web:8080` and a proxied CNAME `<host>` → the tunnel. The record is new, nothing was replaced.
   Roll back: delete that CNAME and the tunnel. Token: Zero Trust > Networks > Tunnels > `hub-develop` > Configure.
2. **Prepare the VPS** (as root, from a fixed commit `<sha>` of master):
   ```sh
   git clone https://github.com/danieldh00/Aquatech.git /tmp/hub && git -C /tmp/hub checkout <sha>
   sudo /tmp/hub/ops/servertaken/0015-vps-voorbereiden.sh --controleren   # report only
   sudo /tmp/hub/ops/servertaken/0015-vps-voorbereiden.sh
   ```
3. **Create the stack:**
   ```sh
   sudo APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=eigen INGRESS=cloudflared \
     /tmp/hub/ops/servertaken/0001-stack-aanmaken.sh hub-test <sha>
   ```
4. **Tunnel token:** `sudo sh -c 'umask 077; cat > /opt/aquatech-hub/hub-test/secrets/tunnel_token'` (paste, Ctrl-D),
   then `sudo chmod 0444` on it (same mode as the other secrets).
5. **First start:** `sudo /opt/aquatech-hub/hub-test/repo/ops/servertaken/0002-stack-bijwerken.sh hub-test`.
   It verifies the image signature (cosign), migrates, starts, checks health.
6. **Timer:** run `0015-vps-voorbereiden.sh` once more now that `hub-test/.env` exists; it installs
   `hub-test-bijwerken.timer` (every quarter hour, follows master).
7. **Check:** `sudo docker compose -p hub-test ps` (all healthy, `tunnel` too), then `https://<host>/up` and the login page.
   First admin user: `php artisan` in the `app` container, as for any fresh stack (see `docs/noodherstel-nieuwe-stack.md`).

## Notes
- Changing ops files later: `0001` again on the new SHA moves the checkout, then `0002 hub-test --force`.
- Mail stays on the `log` mailer until `GRAPH_*` and `MAIL_ALWAYS_TO` are set in `.env` (test stack: every mail to one address).
- Roll back: `docker compose -p hub-test down` stops it; the tunnel can be paused in Cloudflare.
- Not covered here: DNS switch of the production hostname. Backups: see below (ADR 0165).
- Updates on a stack with backups (`BACKUP_HOME` in `.env`, set by 0021): 0002 first makes a backup and tries the
  migrations on a throwaway copy, as on apps01; a failing migration stops the update before anything changes (TAK-0329).
- Restore after data loss: `docs/noodherstel-nieuwe-stack.md`, *Restore from base backup + WAL*.

## Copy of production on develop (0016 + 0017)
Develop starts empty. To test with real data: on apps01 `sudo ops/servertaken/0016-productiekopie-maken.sh hub-prod --verzenden root@<vps>`
(scp asks for the VPS password), then on the VPS
`sudo ops/servertaken/0017-productiekopie-terugzetten.sh hub-test ~/hub-kopie/<file>.dump.enc ~/hub-kopie/<file>.sleutel`.
The copy is made safe first: no way out to the internet (`EGRESS=dicht`), mail on the log mailer and the copied mail
settings switched off (`MAIL_SETTINGS_WIN=false`, and the closed-egress compose file does the same), every stored secret,
session, shop session, token, OAuth grant and queued job deleted, also the tokens of the health API and the back-up pull
API (make new ones on develop when needed). Passwords of users stay, so log in with the normal account. Enter only test
keys in Beheer. After a good run 0017 deletes the dump (and the key, unless a 0019 archive waits next to it) and 0020
deletes the archive and the key; running 0017 again with a new copy replaces everything.

### App key and uploaded files (0019 + 0020)

The database copy alone is not 1-to-1: 2FA secrets and encrypted files need the production `app_key`, and photos and
documents live in the `storage` volume. Run 0017 with `--geheimen-houden` to keep the service keys (inert while egress is closed). Run `0019` on apps01 (after 0016; same folder), copy `*.bestanden.enc` next to
the other two files, then `0020 hub-test <bestanden.enc> <sleutel>` on the VPS. Develop then holds the production key:
keep it closed (egress `dicht`, no real mail) and treat the VPS like production for access.

## Backups on the VPS and the restore test at home (ADR 0165)

The VPS keeps one day of backups; everything older is on Google Drive; the restore test runs on the home Proxmox.
Run from a fixed commit `<sha>` of master that holds servertaken 0021/0022.

On the VPS (as root):
1. Put the checkout on `<sha>` and restart the stack on it, so the database gets the `/wal-spool` mount and the app the
   `/backups` mount: `0001-stack-aanmaken.sh hub-test <sha>`, then `0002-stack-bijwerken.sh hub-test --force`.
2. Master key: `0021-wal-archief-vps.sh hub-test --sleutel-zetten`, paste the master key from the vault (the same key
   goes on the Proxmox). Only once; it is never overwritten.
3. `0021-wal-archief-vps.sh hub-test --installeren`: archiving on (the database restarts once, a few seconds), dump
   and WAL timers, and 0005/0008/0009/0010 for this stack. Check with `--diagnose`.
4. In the app (Beheer > Systeem > Back-ups): connect Google Drive (tab Google Drive) and make the token in the tab
   Hersteltest ("Hersteltest op de Proxmox").

On a small Debian VM with Docker on the Proxmox (outbound HTTPS only):
1. `git clone` the repository and check out `<sha>`.
2. `0022-hersteltest-proxmox.sh --instellen https://<host>` and paste the token; `0022 --sleutel-zetten` and paste the
   master key.
3. `0022-hersteltest-proxmox.sh --installeren`: weekly timer (Sunday 05:30) and a first run. The result shows in the
   Hersteltest tab; Bewaking warns when it is older than 9 days. `--installeren` also installs cosign: the test only
   runs an app image with a valid signature, the build production runs when the pull API names it, else `master`.
