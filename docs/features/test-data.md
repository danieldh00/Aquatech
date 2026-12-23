# Test data (development environment)
Recognisable test data on the development environment (apps01), so a feature like returns can be tried at once.
Where: backend/app/Domains/TestData/ (TestDataSet, TestDataReset, Console/FillTestDataCommand), ops/servertaken/0023-ontwikkelomgeving.sh, 0002 (top-up after update)
ADR: 0167

- `php artisan testdata:vullen` adds what is missing: customers `*@example.test`, articles `TEST-*` (50 in stock, not published in the shop), composed product `TEST-SET-6` (2 assembled), supplier `TEST`, orders `TEST-W-0001..0009` (open unpaid online/on account, never paid online so no Mollie refund, shipped 2/5/8/30 days ago; 0004 business and 0009 private have no return yet; only the business customer may order on account, cancelled), returns `TEST-W-0005-R1` (requested), `-0006-R1` (approved), `-0007-R1` (done), quotes `TEST-O-0001..0003` (concept/sent/accepted), work orders `TEST-WO-0001..0002`, invoices `TEST-F-*` + one concept (reference `TESTDATA`).
- `--opnieuw`: remove and rebuild (dates relative to now, so returns are inside their period again). `--weg`: remove only. Removal follows the blocking foreign keys, so returns, credit invoices, shipments and stock movements made while testing go too; a row behind a blocking key goes even when it is real (e.g. a purchase order line on a TEST- article), and the command prints per table what it removed. Accounts stay. One run at a time (advisory lock).
- Only with `TESTDATA=aan` (stack `.env`, set by servertaak 0023 on apps01 only); refused elsewhere. 0002 tops it up after every healthy update.
- Owner: `servertaken.sh ontwikkelomgeving aan` (develop + test data), `testdata-opnieuw`, `testdata-weg`, `uit`.
- A new feature a tester needs data for extends `TestDataSet` in the same PR.
