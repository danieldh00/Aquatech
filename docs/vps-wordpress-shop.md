# WordPress shop on the VPS

Design: ADR 0181. Script: `ops/servertaken/0024-wordpress-shop.sh`, stack: `ops/wpshop`. `<host>` is a placeholder; the repository is public.
All commands run as root on the VPS.

## Test copy
1. **Backup** in the old shop with Duplicator 5.2.0 or newer: all files and the database, no password on the archive. Download the archive
   (`.zip` or `.daf`) and `installer.php`. They hold customer data and passwords: never in this repository or a chat.
2. **Cloudflare**, after the owner's go: a new tunnel for the shop with public hostname `<test host>` → `http://wpshop-edge:8080`. Not the tunnel of the Hub.
3. **Upload** both files to the folder `wpshop` in your home directory on the VPS (WinSCP).
4. **Run the fixed command** `aquatech-servertaken` (not installed yet: the command in Beheer > Systeem > Updates or `docs/vps-develop.md` installs it). It asks for the tunnel token (starts with `eyJ`; the whole install line of Cloudflare also works) and prepares the folders.
5. **Restore** with `aquatech-servertaken taak 0024 --terugzetten`. It asks for the test address (`https://<test host>`).
6. The task ends with the login for the test copy (user `test`); behind it is the normal WordPress login.

The copy cannot send mail or start payments: checkout stops at the payment step. Updates and licence checks of plugins fail as well.

**Cloudflare error 1033** on the test address: the tunnel has no connection. Set the token again with `aquatech-servertaken taak 0024 --tunnel-token`; `--diagnose` shows its log.

**"installer.php kan deze back-up niet lezen"** with a `PHP Parse error` above it: the installer is damaged by the download. The task repairs characters
in front of `<?php` and a cut off last line itself. For anything else, take the original from the old hosting:
`wp-content/duplicator-backups/<name>_installer.php.bak` (the task accepts that name; remove the damaged `.php`).

**White page at `/wp-admin/`** (HTTP 200 with 1 byte): a file of the shop prints a character before the page starts, so the redirect to the login page is
lost. `output_buffering` in `ops/wpshop/wordpress/php.ini` catches this, as normal hosting does. `--diagnose` names the file; repair it (a blank line before
`<?php` or after `?>`), because it also damages downloads, such as `installer.php`.

## Going live (only after the owner's go)
1. Mail: a mail plugin with an SMTP (port 587) or API account that does not depend on the old host.
2. Old shop in maintenance mode, then a **fresh** backup: orders after the backup are lost otherwise. Upload it.
3. `aquatech-servertaken taak 0024 --terugzetten --live`, confirm with `live`.
4. Cloudflare: route the shop's hostnames to `http://wpshop-edge:8080` in the shop's tunnel. Mail records stay as they are.
5. Check a real order: payment, mail, webhook. Roll back: put the old DNS records back and end the maintenance mode of the old shop.

## Daily use
- `aquatech-servertaken taak 0024 --diagnose`: containers, memory, backups, plugins that need attention.
- Backups: every night 02:50 in `/opt/aquatech-wpshop/back-ups`, newest 3. By hand `--back-up`; back with `--back-up-terugzetten <name>`; a backup of the live shop comes back as the live shop, after typing `live`.
- `--stoppen` when the Hub needs the memory; `--installeren` starts again.

## Tested (2026-12-28, sandbox)
A WooCommerce shop with a payment plugin, backed up with Duplicator 5.3.1: `.daf` from MariaDB as a test copy and `.zip` from MySQL 8 with `--live`. Checked:
admin login and product list in a browser, addresses inside serialized data, no way out, password, backup and restore, a damaged
archive and a shop that does not start (the previous one came back). Also a server without the PHP image, a 60 MB
upload and download through nginx (32 MB of memory), and `x.php/anything` below the blocked paths. On the VPS the same day: the real shop as a test copy, through its tunnel. Not tested: going live.
