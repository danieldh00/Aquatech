# VPS: develop stack (hub-test) with its own tunnel

Goal: the stack runs on the VPS at a develop hostname (`<host>` below; the repository is public, so the real name only
lives in Cloudflare and in the server's `.env`). Design: ADR 0164. Nothing here touches apps01.

## Order

1. **Cloudflare (once, already done by Claude 2026-12-21).** Tunnel `hub-develop` (remote config) with public hostname
   `<host>` → `http://hub-web:8080` and a proxied CNAME `<host>` → the tunnel. The record is new, nothing was replaced.
   Roll back: delete that CNAME and the tunnel. Token: Zero Trust > Networks > Tunnels > `hub-develop` > Configure.
2. **Private repository only (ADR 0159):** the repository is public now, so skip this. Once it is private, server task
   0011 comes first: copy `ops/servertaken/0011-github-toegang.sh` from your own checkout to the VPS and run
   `sudo bash 0011-github-toegang.sh`. Without it no script, clone or image can be fetched. The home VM of the restore
   test needs it too, before 0022.
3. **The one fixed command**, as root on the VPS (also shown in Beheer > Systeem > Updates of the app):
   ```sh
   if [ -x /usr/local/sbin/aquatech-servertaken ]; then /usr/local/sbin/aquatech-servertaken; else REF=$(curl -fsSL -H 'Accept: application/vnd.github.sha' https://api.github.com/repos/danieldh00/Aquatech/commits/master) && T=$(mktemp) && trap 'rm -f "$T"' EXIT && curl -fsSL "https://raw.githubusercontent.com/danieldh00/Aquatech/$REF/deploy/vps/servertaken.sh" -o "$T" && bash -n "$T" && install -m 755 -o root -g root "$T" /usr/local/sbin/aquatech-servertaken && TASKS_REF="$REF" /usr/local/sbin/aquatech-servertaken; fi
   ```
   It installs itself as `aquatech-servertaken`, fetches the newest tasks of master at a fixed commit, shows what is open
   and runs it after a `ja`: prepare the server (0015), create the stack (0001, asks for the address), tunnel token
   (asks, hidden), first start (0002), updating from the app (0006) and back-ups (0021, asks for the master key from the
   vault, the same key as on the Proxmox). A failed task stops the run; run the same command again after fixing it.
   Later the same command runs only what is new. On a VPS that was set up by hand it takes over what is there: existing
   settings and secrets never change.
4. **Check:** `sudo docker compose -p hub-test ps` (all healthy, `tunnel` too), then `https://<host>/up` and the login page.
   First admin user: `php artisan` in the `app` container, as for any fresh stack (see `docs/noodherstel-nieuwe-stack.md`).

## Notes
- Loose server tasks run through the same command: `aquatech-servertaken taak <nnnn> [options]`, for example
  `aquatech-servertaken taak 0021 --diagnose`; `aquatech-servertaken status` only shows the list. The stack name is added and the
  newest version of the task is used (the checkout moves to the newest commit first).
- Go-live check: `aquatech-servertaken controle` (servertaak 0025) prints a green or red line for the address, channel, mail, test data,
  tunnel, containers, backups, restore test, disk, memory and keys. It changes nothing. Run it before go-live and after every server change.
- `sudo aquatech-servertaken bijwerken` moves the checkout to the newest commit when Bewaking says "Serverbestanden horen bij deze versie" is
  open; it shows the commits first and asks for a yes. It does not touch the project `wpshop`.
- A change in `ops/` that the VPS needs = a new line in `backend/resources/servertaken/vps.txt` plus a function in
  `deploy/vps/servertaken.sh`; before it runs, the command moves the checkout to the newest commit.
- Mail stays on the `log` mailer until `GRAPH_*` and `MAIL_ALWAYS_TO` are set in `.env` (test stack: every mail to one address).
- Roll back: `docker compose -p hub-test down` stops it; the tunnel can be paused in Cloudflare.
- Not covered here: DNS switch of the production hostname. Backups: see below (ADR 0165).
- Updates on a stack with backups (`BACKUP_HOME` in `.env`, set by 0021): 0002 first makes a backup and tries the
  migrations on a throwaway copy, as on apps01; a failing migration stops the update before anything changes (TAK-0329).
- Restore after data loss: `docs/noodherstel-nieuwe-stack.md`, *Restore from base backup + WAL*.

## A production Hub next to the test stand (ADR 0192)
Needs: a release that holds server task 0030 on both images, 1500 MB free memory, and in Cloudflare a tunnel of its own with the public
hostname pointing at `http://hub-web:8080` (each stack has its own Docker networks, so the name is the same for both).

1. `sudo aquatech-servertaken productie`. It asks for a yes, the address (`https://<host>`), the token of the new tunnel, the master key
   from the vault (the same one) and, at the end, the e-mail address and password of the first account. Stopped halfway? Run it again.
   The token may be pasted with the whole install command of Cloudflare around it. Something else is refused and asked again, and as
   long as the stack never started a next run asks for it again (Enter keeps the stored one), because a token of another tunnel looks right.
2. Sign in on `https://<host>/app/`, set up two-step verification, then in Beheer: Koppelingen (mail, Microsoft), Gebruikers (invite), and
   Systeem > Back-ups (Google Drive). Put the new `app_key` in the vault: `sudo cat /opt/aquatech-hub/hub-prod/secrets/app_key`.
3. `sudo aquatech-servertaken controle` looks at both stacks. The test stand keeps its red lines for the test address and the way out.

From then on `aquatech-servertaken` and `bijwerken` do both stacks, the test stand first. A task of one stack needs its name:
`sudo STACK=hub-prod aquatech-servertaken taak 0021 --diagnose`. The units of production start with `hub-prod-`.
What comes along: `docs/features/start-data.md`.

### Article data and stock to production once more (ADR 0200)
Moves what was entered on the test stand after the first fill. Every step on the VPS waits for the owner's yes.

1. Everybody is done entering on the test stand, no count is open in either Hub, and both run the same release. Google Drive is linked in production.
2. VPS task 019 on `hub-prod` (or `sudo STACK=hub-prod aquatech-servertaken taak 0033`): the trial. Read the numbers, the own changes of production and the warnings.
   To run the trial again, use the second form: a task that is done does not run again.
3. The move: `taak 0033 --overnemen`, with `--vervangen` only when the trial named own changes and the owner gives those up. For the gate this
   needs a line of its own in `vps.txt`, added after his yes. It makes a back-up and a copy first, and ends with "elke rij en alle voorraad is gelijk".
4. Wrong after all: `taak 0033 --terug`. Articles and stock go back to the copy of before (kept 30 days); requests and customers stay. Work on
   articles or stock of after the move stops it, unless `--vervangen` is given; what was deleted after the move comes back with it.
5. From then on everything is entered in production. Switching off the test stand is a step of its own.

## Copy of production on develop (0016 + 0017)
Develop starts empty. To test with real data: on apps01 `sudo ops/servertaken/0016-productiekopie-maken.sh hub-prod --verzenden root@<vps>`
(scp asks for the VPS password), then on the VPS
`aquatech-servertaken taak 0017 <home>/hub-kopie/<file>.dump.enc <home>/hub-kopie/<file>.sleutel`.
The copy is made safe first: no way out to the internet (`EGRESS=dicht`), mail on the log mailer and the copied mail
settings switched off (`MAIL_SETTINGS_WIN=false`, and the closed-egress compose file does the same), every stored secret,
session, shop session, token, OAuth grant and queued job deleted, also the tokens of the health API and the back-up pull
API (make new ones on develop when needed). Passwords of users stay, so log in with the normal account. Enter only test
keys in Beheer. After a good run 0017 deletes the dump (and the key, unless a 0019 archive waits next to it) and 0020
deletes the archive and the key; running 0017 again with a new copy replaces everything.

### Test stand: everything works, no automatic mail (0027)

`aquatech-servertaken taak 0027 --test [address]` opens the way out for testing (ADR 0185): Microsoft, and every service that has a test
environment. Fill in test keys in Beheer (Mollie `test_...`, DPD and GO! on test, Visma sandbox). Mail sent with a button really goes
to the address on the document; everything automatic stays in the log, except mail to only the given address.
Google Drive stays closed, because the copy may hold production's Drive token. `taak 0027 --dicht` closes it again, `taak 0027` shows the state. A new copy with 0017 closes everything again, and 0020 needs it closed.

### App key and uploaded files (0019 + 0020)

The database copy alone is not 1-to-1: 2FA secrets and encrypted files need the production `app_key`, and photos and
documents live in the `storage` volume. Run 0017 with `--geheimen-houden` to keep the service keys (inert while egress is closed). Run `0019` on apps01 (after 0016; same folder), copy `*.bestanden.enc` next to
the other two files, then `aquatech-servertaken taak 0020 <bestanden.enc> <sleutel>` on the VPS. Develop then holds the production key:
keep it closed or a test stand (never `EGRESS=open`) and treat the VPS like production for access.

## Backups on the VPS and the restore test at home (ADR 0165)

The VPS keeps one day of backups; everything older is on Google Drive; the restore test runs on the home Proxmox.

On the VPS the fixed command does the server part (task "Back-ups, WAL-archief en opruimen inrichten"; check with
`aquatech-servertaken taak 0021 --diagnose`). Then in the app (Beheer > Systeem > Back-ups): connect Google Drive (tab
Google Drive) and make the token in the tab Hersteltest ("Hersteltest en kopie op de Proxmox").

Without Google Drive nothing is lost: WAL files and full backups stay on the VPS until they are on Drive, and of the
nightly dumps the newest three stay instead of one (0010). The disk then fills slowly. The Back-ups page shows how many
files are waiting and Bewaking warns (`wal-archief`, `schijf`).

On a small Debian VM with Docker on the Proxmox (outbound HTTPS only):
1. Private repository only: `0011-github-toegang.sh` first (see step 2 above).
2. `git clone` the repository and check out a fixed commit `<sha>` of master.
3. `0022-hersteltest-proxmox.sh --instellen https://<host>` and paste the token; `0022 --sleutel-zetten` and paste the
   master key. Then `0022 --app-sleutel-zetten` and paste the app key from the vault: the test then also proves that the
   stored secrets open with that key.
4. `0022-hersteltest-proxmox.sh --installeren`: weekly timer (Sunday 05:30) and a first run. The result shows in the
   Hersteltest tab; Bewaking warns when it is older than 9 days. `--installeren` also installs cosign: the test only
   runs an app image with a valid signature, the build production runs when the pull API names it, else `master`.
5. `0026-kopie-bewaren-proxmox.sh --installeren`: from then on the VM keeps a copy of every backup (hourly, ADR 0184). It asks for the
   app key when step 3 skipped it. The card "Kopie op de Proxmox" on the Back-ups page shows the last good round and the room left.
