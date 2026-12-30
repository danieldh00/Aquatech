# ADR 0166: Production copy with keys and uploads on the develop VPS

Status: accepted (2026-12-21). Decision of Daniël, 2026-12-21, taken on a decision card after the security review of
PR 1172 flagged it: "Alles mee, zonder Access". Amends ADR 0164 ("test data only").

## Context
ADR 0164 put a develop stack on the VPS with test data only. Daniël wants develop to be a 1-to-1 copy of production
(users, 2FA, photos, documents, service settings) so he can test the real data. A database copy alone is not 1-to-1:
2FA seeds, encrypted files and encrypted settings need the production `app_key`, and uploads live in the `storage` volume.

## Decision
- Servertaken 0016 (database), 0019 (app_key + uploads), 0017 `--geheimen-houden` (keep encrypted service settings)
  and 0020 (install key + uploads) make develop a 1-to-1 copy. Everything stays opt-in per run.
- develop stays reachable on its public hostname without Cloudflare Access (Daniël's choice). Login + 2FA protect it.
- Mitigations that remain: `EGRESS=dicht` (no outbound call to Mollie, DPD, Visma, Graph, Drive, AI or push), mail on the
  log mailer with the copied mail settings switched off (`MAIL_SETTINGS_WIN=false` in `.env` and in
  `compose.uitgang-dicht.yaml`; before TAK-0330 only the closed way out stopped the copied Graph account), sessions,
  tokens, OAuth grants and the health/back-up API tokens always wiped, the copy files deleted after use, `noindex`, the archive is encrypted with a one-off passphrase, no secrets or hostnames in the repository,
  `secrets/app_key.oud` keeps the previous develop key.

## Consequences
- Residual risk accepted by Daniël: a compromise of the develop stack or the VPS exposes the production `app_key`
  (2FA seeds, signed URLs), the encrypted service keys and all uploads. If that ever happens, treat the production keys
  as leaked: rotate app_key (users re-enrol 2FA), and all service keys.
- Controls that exist today (servertaak 0015, 0001): ufw allows SSH only (the web port is not open; the site is reached
  only through the outbound Cloudflare tunnel); root SSH login is refused and the work user is a personal account;
  unattended-upgrades patches the OS; `hub-test-bijwerken.timer` pulls signed images every quarter hour (cosign);
  the containers run read-only with dropped capabilities, and the edge logs requests. Rate limits live in Laravel (throttle on
  login and API routes), not in the edge (corrected by TAK-0330). Login needs password + 2FA.
- Not present, accepted by Daniël: Cloudflare Access or an IP allowlist in front of develop. Adding Access later needs
  no code change (Zero Trust application on the hostname) and is the first step if the risk is reassessed.
- Closing the way out (`EGRESS=dicht`) is required by 0020 and must not be opened on this stack while it holds production keys.
  One exception, only when the owner chooses it: Microsoft alone, with mail fixed to the log (ADR 0185).
- To undo: run 0017 without `--geheimen-houden`, restore `secrets/app_key.oud`, run 0002 --force.
