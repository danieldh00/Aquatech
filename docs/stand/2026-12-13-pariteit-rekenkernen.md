# Parity of the money cores old vs new (2026-12-13)

**Done**
- Golden cases from the old hub/ cores (`scripts/omzetting/pariteit/rekenkernen.mjs`, seeded, 250 cases per family):
  invoice totals (credits, deposit lines, % and fixed discount), quote totals (options, reverse charge, deposit and
  deposit split), sale price from price factor (all rounding rules), promo price, wholesale price.
- `backend/tests/Unit/Pariteit/RekenkernenTest.php` checks the new cores against them on every CI run.
- Fixed in the new stack: % discount and category VAT on lines that almost cancel out (`InvoiceMath::rateShares`),
  price factor half-cent rounding, promo price rounding.

**Accepted differences** (documented in the test): VAT per rate and total at most 1 cent (VAT over the rounded base,
ADR 0009); VAT per revenue category at most 1 cent (adds up to the rate row); deposit split parts at most 2 cents (add
up to the deposit); wholesale exact half cents (old float error).

**Follows**: flow-level parity (API on the same seeded data): webshop order, quote to invoice, work order, return,
portal, orderpick, Visma payload, mails, Excel, rights per role.

Regenerate after a change in a hub/ core: `node scripts/omzetting/pariteit/rekenkernen.mjs` (`--check` verifies).
