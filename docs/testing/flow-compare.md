# Flow compare: prove an old and a new system behave the same

Method used for the Laravel/Vue switch-over (parity run parts 1 and 2, 2026-12-16), written so it can be reused for a
future migration, an audit or a big refactor. The AquaTech scripts live in `scripts/omzetting/flowrun/`
(`README.md` there has the commands). Results so far: `pariteit-flowrun/` in the project files.

## Principle

Run **both systems side by side on the same seeded data** and compare what they answer and what they change. Never
production: a throwaway sandbox with test data only. Code reading says a feature *exists*; only a run says it *works the
same*.

## 1. Inventory first

One row per function (route, screen, action, setting, mail, PDF/Excel, scheduled job, integration, right) with: id,
domain, category, old source, new source, status (present / partly / missing / *bewust weg*). Rows marked *bewust weg*
(deliberately dropped, decided in an ADR) are out of scope. The inventory is the denominator of "% proven".

## 2. Sandbox (one database, two schemas)

1. Database server in the sandbox (here PostgreSQL 16, `apt-get update` before installing build packages).
2. Old system on its own port, test switches off (2FA, captcha, mail confirmation), seeded through its own API
   (first admin, test environment, test data). Seeding through the API keeps the data valid by the old rules.
3. New system on another port, migrated into its own schema, then the **takeover/import** run in production order.
   Same ids after the takeover make one id usable in both systems; where ids change (uploaded documents), look them up.
4. Mail to a log mailer and queues synchronous, so nothing leaves the sandbox.

Toolchain gaps (here PHP 8.5): build from source once (`scripts/php85-installeren.sh`) and keep the archive in the
project files.

## 3. Login

Cache one session per role; respect rate limits (pace requests ~1 s on the new API). When the new system forces 2FA,
switch it on through its own API and compute the TOTP code from the secret it returns (RFC 6238, SHA-1, 30 s). Keep
secrets and sessions in the work folder only, never in the repo.

## 4. Automatic read compare (GET pairs)

Map each inventory row to an old and a new route, fill path parameters with a record that exists in both, call both and
score:

| Check | Rule |
|---|---|
| Status | both 2xx, or both refuse = same; old 2xx and new 404 = missing |
| Rows | largest array: new ≥ old |
| Value recall | share of old leaf values (strings ≥3 chars, numbers > 1, dates to the UTC minute) found in new; numbers also ×100 / ÷100 (euros vs cents) |
| Verdict | recall ≥ 80% and rows ok = *same*, else *needs review* |
| PDF / Excel | text via `pdftotext -layout` / openpyxl, then the same token recall |

Shape differences (camelCase vs snake_case, cents vs euros, envelope `items` vs `data`) are expected and do not count.

## 5. Triage "needs review" by hand

Dump both answers, compare the shape and look for the real cause. Typical outcomes:

- **by design**: data moved to another endpoint, paging, deliberate change (record which ADR or decision);
- **same**: wrong parameter in the probe, list paged, artefact of the seed (e.g. prices repriced by the takeover);
- **different**: a real gap; write down old vs new values as evidence.

## 6. Write flows

Write actions cannot be compared one route at a time: run a **business flow** on both systems on the same record and
compare the effects in the database, not the response bodies. Pattern per flow:

1. Find the record by a stable business key (number, code), not a hard-coded id.
2. Do the same action through each system's own API.
3. Compare the state afterwards with SQL on both schemas (status, quantities, layers, totals, audit event), and
   documents through the text compare.
4. Record `{flow, what, result, evidence}`.

Order matters (later flows build on earlier ones). Start over with a fresh seed when in doubt.

## 7. Background jobs

Run every scheduled job of the new system once (`schedule:test --name=…`) and check the log for errors. That proves
the job runs, not that its effect equals the old one: compare effects in a flow where it matters.

## 7a. Screens, rights, settings, integrations

- **Screens**: open every route of the new UI per role in a headless browser with that role's session, click its tabs,
  and record API errors (4xx/5xx), page errors and where it landed. *ok* = opens with data and no errors; *refused* =
  sent home or to login (expected for screens the role has no right to). Map each screen row of the inventory to its
  view file to mark it *present*. Opening a screen proves it loads, not that every button does the same.
- **Rights**: call every GET pair as each non-admin role on both systems and compare the access class
  (allow 2xx, deny 401/403/404). A difference is a real finding unless an ADR changed the rule.
- **Settings**: per settings screen GET, PUT the same values back, GET again: must be unchanged (ignore "is set" flags);
  then check the old values came over (value recall). A low recall on a working round-trip usually means a takeover gap.
- **Integrations** (OAuth/MCP, shop front-end): run the external client against both systems (same tool calls, same
  checkout) and compare answers by value recall and stored rows. Mails: read subjects from the mail log.
- Pace every script to the new system's rate limit and retry once after a 429; otherwise every row turns "review".

## 8. Report

One report (Excel, or a Claude Sheet when the reader prefers it): *Summary* (counts, % proven = same + by design + present ÷ in scope), *Functions* (one row per inventory row
with result, evidence, melding), *Flows*, *Meldingen*. Next run reuses the manual verdicts (`verdicts.json`).

## 9. Findings without duplicates

Before filing: check open meldingen **and** the dashboard task list, plus the features index. A finding that extends an
existing melding goes there as a comment; only a new gap becomes a new melding (bug with old vs new values as evidence,
no customer data). Do not fix in the same run: the run only proves.

## 10. Split long runs

Run in parts (reads → triage → flows → screens). At the end of each part write a handoff (what is proven, setup
gotchas, what is next) to project memory and continue in a fresh thread.
