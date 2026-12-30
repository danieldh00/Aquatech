# ADR 0185: Only Microsoft through the closed way out

Status: accepted (2026-12-30), builds on ADR 0059, 0164 and 0166 (Melding: TAK-0580). The server task runs only after the owner chose it.

## Context
The develop stack on the VPS holds a copy of production with its keys, so its way out is closed (`EGRESS=dicht`). Setting up mail
or signing in with Microsoft then fails, because the server itself must reach Microsoft, for signing in at every sign-in.
`EGRESS=open` would also let Mollie, DPD, Visma, Drive, AI and real mail go out with the copied keys.

## Decision
1. A third value, `EGRESS=microsoft`: an allowlist with only `login.microsoftonline.com` and `graph.microsoft.com`.
2. Graph can also send mail. `compose.uitgang-microsoft.yaml` therefore fixes `MAIL_MAILER=log` and `MAIL_SETTINGS_WIN=false` for app,
   queue and scheduler, whatever `.env` or the copied settings say.
3. Servertaak 0027 switches between `dicht` and `microsoft`. It is not in the list of open tasks, so a normal run never opens anything,
   and it refuses `open`: that belongs to go-live.

## Not chosen
- Only `login.microsoftonline.com`: enough for signing in, but the automatic setup makes the app registration through Graph.
- Real mail to one test address (`MAIL_ALWAYS_TO`): not needed for setting up and signing in.

## Consequences
- Remaining risk: whoever takes over this stack can use the copied mail key against Graph, which the closed way out stopped. The
  app itself does not send. Closing again is one command.
- Bewaking checks only that Microsoft gives a token, so its mail check turns green although mail stays in the log.
- A new copy of production (0017) closes everything again.
