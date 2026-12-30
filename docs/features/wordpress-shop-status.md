# Status monitor of the old WordPress shop (TAK-0604)

`https://<shop>/health` and `/health/logs` answer the dashboard of the owner (contract 1, as in `docs/features/health-api.md`) with a secret token. Apache leads both addresses to
`ops/wpshop/wordpress/status/status.php`, outside WordPress, so a broken plugin does not break the message about it.
- Checks: `database`, `pagina-opbouw` (WordPress makes the home page itself, past the page cache), `achtergrondtaken` (WP-Cron runs, WooCommerce tasks wait less than 3 hours), `back-up` (younger than 28 hours), `schijf`,
  `mail` (the mail service accepts the login of WP Mail SMTP; asked every 15 minutes without sending a mail), `mail-verzenden` (could not be sent) and `mail-teruggekomen` (bounced or refused later), the last two over 24 hours.
- The mail part is the must-use plugin `mailcontrole.php`. It keeps times and causes in `cache/mail.json`, never an address, name or subject. Which mail it was: WP Mail SMTP > Tools > Debug Events, or SMTP2GO > Reports > Activity.
- The dashboard sends a warning for `down` and for lines of `/health/logs`, not for `degraded`. So a wrong login (twice in a row), a failed mail and a returned mail also give a line: one warning a day per kind. The dashboard
  sends it with its own mail, so it arrives when the shop cannot mail.
- Returned mails need an SMTP2GO key with the permission for `/activity/search` (SMTP2GO > Sending > API Keys). Without it that check says "Niet gecontroleerd". Not seen: a mail that is accepted and ends up in the spam folder.
- Token: the first `--installeren` of a live shop shows it once; only its hash is kept. A new one: `aquatech-servertaken taak 0024 --status-token`.
- Link the monitor in the dashboard to no project: with a project every failed mail becomes a task for a builder.

## Tested
2026-12-30, in a sandbox: WordPress with WooCommerce, WP Mail SMTP 4.11 and a stand-in for SMTP2GO behind our nginx: wrong and missing token, wrong key, key without the right to read returned mails, a refused mail, two returned
mails, a service that does not answer, sending switched off, a broken plugin, maintenance, a page of 8 seconds, an old backup, a late task and a stopped database. Also a login on an SMTP server, right and wrong. Not tested: the real SMTP2GO account.
