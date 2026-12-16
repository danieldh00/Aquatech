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
| `report.py` | Excel: Summary, Functions (per inventory row), Flows |
| `lib/` | HTTP client with cookies, login (old; new with 2FA computed from the secret), compare metric, database helper, route parameters |

Manual verdicts (triage of "needs review", rechecked rows) go in `$FLOWRUN_WORK/verdicts.json` as
`{"<row id>": ["same|by design|different|present|open", "evidence", "TAK-xxxx"]}`; `report.py` uses them over the automatic result.
Earlier verdicts: `pariteit-flowrun/scripts/` in the project files.

## A new flow

Copy a flow in `flows/`: find the record by a business key with `lib/db.mjs`, do the same action through both APIs,
compare the state in both schemas with SQL, end with `record(flow, what, result, evidence)`. Add it to the loop in `run.sh`.
