# Clean-up after removing the old app (Melding: TAK-0203)

Status 2026-12-18. Follow-up of TAK-0201.

## Done in this PR
- Shop session required for customer prices, customer orders and customer order access (tests: `ShopApiTest`, `ShopOrdersTest`, `CustomerBackordersTest`; helper `tests/Support/ShopCustomerSession.php`).
- `?voorbeeld=1` concept preview (`backend/app/Domains/Webshop/Storefront/Models/ShopPreview.php`, test `ShopPreviewTest`).
- `*:import-oud` and `import:nieuws` code and tests removed; `Takeover` is read-only.
- `hub-proef` removed from `ops/` and from the host tasks; `docs/WERKWIJZE.md` has the rule "chat asks become a melding".

## Workflow PR (Daniël merges)
- Review prompts retargeted to `backend/` + `frontend/`; `ci.yml` (Hub CI) removed. First take the required checks `test` and `test-postgres` out of the ruleset.

## Open (waits on Daniël or a design)
- Drop old schema `aquatech`: only after Daniël's OK, via a servertaak with a backup first.
- Old DB scripts in `deploy/apps01/` and `pve/servertaken.sh` subcommands still target the old app (WAL/PITR live): needs a short design.
- `.claude/hooks/` hub rules: needs Daniël's OK. `egress.proef.conf` stays while `ops/smoke-test.sh` checks it.
- Links inside a preview page do not carry `?voorbeeld=1` along.
