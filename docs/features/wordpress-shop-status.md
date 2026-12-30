# Status monitor of the old WordPress shop (TAK-0604, TAK-0607)

`https://<shop>/health` and `/health/logs` answer the dashboard of the owner (contract 1, as in `docs/features/health-api.md`) with a secret token. Apache leads both addresses to
`ops/wpshop/wordpress/status/status.php`, outside WordPress, so a broken plugin does not break the message about it.
- Checks: `database`, `pagina-opbouw` (WordPress makes the home page itself, past the page cache), `achtergrondtaken` (WP-Cron runs, WooCommerce tasks wait less than 3 hours), `back-up` (younger than 28 hours; an outage from 52 hours), `back-up-thuis` (the copy at home, ADR 0189: amber from 30 hours, an outage from 52 hours; only when the copy is set up), `schijf`,
  `afrekenen` and `php-fouten` (below),
  `mail` (the mail service accepts the login of WP Mail SMTP; asked every 15 minutes without sending a mail), `mail-verzenden` (could not be sent) and `mail-teruggekomen` (bounced or refused later), the last two over 24 hours.
- The mail part is the must-use plugin `mailcontrole.php`. It keeps times and causes in `cache/mail.json`, never an address, name or subject. Which mail it was: WP Mail SMTP > Tools > Debug Events, or SMTP2GO > Reports > Activity.
- The dashboard sends a warning for `down` and for lines of `/health/logs`, not for `degraded`. So a wrong login (twice in a row), a failed mail and a returned mail also give a line: one warning a day per kind. The dashboard
  sends it with its own mail, so it arrives when the shop cannot mail.
- Ordering is the must-use plugin `bestelcontrole.php`, in the same file and run as the mail part. Every 15 minutes it does what a visitor does: a product from stock goes into a cart, the checkout page opens with its form and at
  least one payment method. It stops there: no order, no payment, and it removes the cart. A fault is tried again after 20 seconds and then gives a warning. A payment method that is gone gives one warning too, also when somebody switched it off.
  A result older than an hour is amber, older than 3 hours an outage: then the check itself no longer runs.
- Fatal PHP errors that visitors run into are counted, with only the time and the plugin or theme; the full text is in the log of the container. One at the cart or checkout is a warning, elsewhere three within an hour.
- Not seen: a payment that Stripe or the bank refuses, and a fault in the browser of the visitor. The check places no order.
- Returned mails need an SMTP2GO key with the permission for `/activity/search` (SMTP2GO > Sending > API Keys). Without it that check says "Niet gecontroleerd". Not seen: a mail that is accepted and ends up in the spam folder.
- Token: the first `--installeren` of a live shop shows it once; only its hash is kept. A new one: `aquatech-servertaken taak 0024 --status-token`.
- Link the monitor in the dashboard to no project: with a project every failed mail becomes a task for a builder.

## Tested
2026-12-30, in a sandbox: WordPress with WooCommerce, WP Mail SMTP 4.11 and a stand-in for SMTP2GO behind our nginx: wrong and missing token, wrong key, key without the right to read returned mails, a refused mail, two returned
mails, a service that does not answer, sending switched off, a broken plugin, maintenance, a page of 8 seconds, an old backup, a late task and a stopped database. Also a login on an SMTP server, right and wrong. Not tested: the real SMTP2GO account.
Ordering (TAK-0607), same day, WordPress with WooCommerce 11.4.2: a good checkout, a fault that passes, a checkout with a PHP error, no payment method, one that is gone, a cart that refuses, nothing in stock, and PHP errors of visitors (checkout, home page,
full memory, before the page, admin). No order, no cart left, stock unchanged. Not tested: the plugins of the real shop; its checkout page has the form and the fields that are looked for.
- `/health/kopie/<file>` and `POST /health/kopie` are for the copy of the backups at home (servertaak 0029) and have a token of their own: `docs/vps-wordpress-shop.md`, *Copy at home*.
