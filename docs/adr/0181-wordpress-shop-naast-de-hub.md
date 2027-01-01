# ADR 0181: The WordPress shop runs next to the Hub in its own stack

Status: accepted (2026-12-28), requested by the owner; the choices below are the advised options of the builder (ADR 0018).

## Context
The current shop is a WordPress/WooCommerce site at another host whose contract ends. The owner wants it on the VPS (ADR 0164), from a
backup of the plugin Duplicator, with the database and WordPress in separate containers. The VPS has 4 GB and also runs the Hub.

## Decision
1. **Own compose project `wpshop`** (`ops/wpshop`, servertaak 0024) in its own folder, with its own copy of the compose files. No network, volume,
   container or tunnel is shared with a hub stack. An extra container in the Hub's network would block Docker from recreating that network, and a
   second connector on the Hub's tunnel would receive part of the Hub's visitors; so the shop has a tunnel of its own.
2. **Duplicator's own installer does the restore**, on its command line (Duplicator 5.2.0 and newer) in a throwaway container that only reaches the
   database. It reads both archive formats, replaces the address safely inside serialized data and tells the PHP version. We do not build a second
   importer. `installer.php` is never served.
3. **Always MariaDB 11.4**, also for a backup from MySQL 8: it knows the MySQL 8 collations. The PHP version follows the backup; the images are pinned by digest.
4. **A restore is a closed test copy** unless `--live` is given and confirmed: only internal Docker networks (no mail, payment or webhook can leave,
   whatever a plugin does), a password on every request (no incoming webhooks), noindex. The task checks both and stops the copy when one fails.
5. **New next to old.** A restore gets a new database and folder; the previous shop comes back when the new one does not answer.
6. **The Hub goes first.** Memory limits (on 4 GB together about 2 GB), 4 PHP requests at a time (8 from 8 GB), half the processor weight of the Hub, a higher `oom_score_adj`, and a refusal to start with
   less than 1.8 GB available (3.4 GB from 8 GB). The sum for the whole server: docs/vps-wordpress-shop.md, *Memory*.
7. **Pages are cached in our own nginx, not in Cloudflare or a WordPress plugin.** It can tell phones from computers and look at cookies, is tested in CI, and costs no
   PHP worker. Only what is known to be impersonal is cached; the visitor's cookies never reach WordPress for such a page, so they cannot end up in it. Pages stay for 8 hours; a small must-use plugin
   of the stack removes them when something changes. It works on the files of nginx, so nginx runs as the user of WordPress.
8. **Visitors never see an error page of Cloudflare.** New settings go live by a second container next to the first. For what the server cannot catch itself (tunnel or VPS down) a small Cloudflare Worker
   shows our own page; the setting for own error pages is not in the free plan of Cloudflare.

## Consequences
- The nightly backups stay on the VPS (newest 3). A copy at home: ADR 0189.
- WordPress has no mail server in the container: the live shop needs a mail plugin with an SMTP or API account.
- PHP versions without support (8.1 and older) get an image without security updates; upgrade WordPress and its plugins afterwards.
- Hub (staging), later the production Hub, and the shop do not fit together on 4 GB.
