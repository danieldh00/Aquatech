# scripts/omzetting/flowrun

Runs the old app (`hub/`) and the new stack (`backend/`) side by side on the same seeded data and compares them.
Method and how to adapt it to another use case: `docs/testing/flow-compare.md`. Sandbox only: never production.

## One command

```sh
bash scripts/omzetting/flowrun/run.sh --fresh [inventory.json] [report.xlsx]
```

`--fresh` drops the schemas `aquatech` and `hub` of the sandbox database and starts over. Without it the existing
sandbox is reused (flows then pick the next free record). Default inventory: `/mnt/project-files/omzetting/functie-inventaris-oud-nieuw.json`.
Work folder (seed, sessions, TOTP secrets, results, report): `$FLOWRUN_WORK`, default `/tmp/flowrun`; never commit it.

About 10 minutes on a fresh cloud sandbox when `/opt/php85` and `backend/vendor` exist; otherwise
`scripts/php85-installeren.sh` adds the build (5 to 15 minutes).

## Parts

| File | Does |
|---|---|
| `setup.sh` | PostgreSQL 16, old app on :3300, `seed-old.mjs`, PHP 8.5 + vendor, new app migrate + takeover (`*:import-oud` in entrypoint order), new app on :8000 |
| `seed-old.mjs` | First admin, test environment `default-pariteit`, test data via the old API; makes it the oldest live tenant so the takeover takes it |
| `map-routes.py` | Maps each inventory row to its old route (from `hub/` source) and new route(s) → `map.json` |
| `run-get.mjs` | Every GET pair on both apps, scored by `lib/compare.mjs` → `res-get.json` |
| `flows/f3-quote-accept.mjs` | Sent quote to akkoord: automatic work order, steps, materials, reservations |
| `flows/f1-invoice.mjs` | Invoice from that work order, finalize, totals, PDF text, credit |
| `flows/f4-po-receive.mjs` | Partial purchase order receipt: status, stock, FIFO layers, cost price |
| `flows/f5-stock-count.mjs` | Interim count on one location, +2 on a line, close: lines, booking, stock |
| `flows/f6-documents.mjs` | PDFs in both apps (PO, count statement, count form) + smoke of every new Excel export (`exports.json`) |
| `flows/jobs.sh` | Every scheduled job of the new app once (`schedule:test`), errors from the log |
| `flows/f7-mcp.mjs` | AI-koppeling: OAuth (register, consent, PKCE token, refresh, revoke) and every MCP tool on both apps, read tools by value recall, write tools by stored rows |
| `flows/f8-shop.mjs` | Node shop (hub storefront) on the new shop API (:3301): register, checkout on account, pick, tracking, shipping mail, return, approve, restock, credit, mails |
| `screens.mjs [roles]` | Playwright click-through of every SPA route per role (opens it, clicks its tabs, records API/page errors) → `screens.json` |
| `rights.mjs [roles]` | Every GET pair as non-admin roles on both apps: same access (allow/deny) or not → `rights.json` |
| `settings.mjs` | Settings round-trip per Beheer screen: GET, PUT the same values back, GET again unchanged, old value recall → `settings.json` |
| `write-probe.mjs [role ...]` | Part 4: every unprobed write route pair called with a random uuid and an empty body as beheerder and klant1 on both apps (same auth gate, refusal class, no 5xx) → `write-probe.json` |
| `flows/f9-documents.mjs` | Part 4: PDFs and Excel exports (server text recall, client-side exports by source) |
| `flows/f10-mails.mjs` | Part 4: mails; old mails captured by `lib/fake-smtp.mjs` behind a second old-app process, new mails from the Laravel log |
| `flows/f11-integrations.mjs` | Part 4: Visma, DPD, Mollie, Drive, captcha, PDOK, VIES, feeds, AI; external hosts are hard-coded so evidence is same input on both apps plus PHPUnit/old tests (`f11-phpunit.sh`) |
| `report.py` | Excel: Summary, Functions (per inventory row), Flows |
| `part3.py` | Folds screens, settings, rights and flows (and `verdicts-part3.json`) into an earlier report's rows → Excel for a Claude Sheet |
| `lib/` | HTTP client with cookies, login (old; new with 2FA computed from the secret), compare metric, database helper, route parameters |

Manual verdicts (triage of "needs review", rechecked rows) go in `$FLOWRUN_WORK/verdicts.json` as
`{"<row id>": ["same|by design|different|present|open", "evidence", "TAK-xxxx"]}`; `report.py` uses them over the automatic result.
Earlier verdicts: `pariteit-flowrun/scripts/` in the project files.

Part 3 needs: all new modules on (`PUT /api/admin/modules`), the old main tenant's `storefront` + `shopOrdering` on, a shop
client (`f8-shop.mjs` makes one), and dummy Graph values in `backend/.env` so mails go to the log (`GRAPH_TENANT_ID`,
`GRAPH_CLIENT_ID`, `GRAPH_CLIENT_SECRET`, `MAIL_SETTINGS_WIN=false`). The new API allows 60 requests per minute per user:
the scripts pace and retry once after a 429. The SPA asks every account to set up 2FA (ADR 0013), so the login helper
confirms 2FA for every role.

## A new flow

Copy a flow in `flows/`: find the record by a business key with `lib/db.mjs`, do the same action through both APIs,
compare the state in both schemas with SQL, end with `record(flow, what, result, evidence)`. Add it to the loop in `run.sh`.
