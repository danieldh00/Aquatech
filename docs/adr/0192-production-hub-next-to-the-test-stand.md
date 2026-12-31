# ADR 0192: A production Hub next to the test stand

**Status:** accepted · **Date:** 2026-12-31 · **Extends:** ADR 0164 (stand-alone stack), ADR 0165 (backups on the VPS) · Melding: TAK-0625

## Context
Staff want to work in the Hub with real data (requests, quotes, customers) while the new webshop is still being tried out on the test
stand. Both cannot be the same stack: the shop needs test orders, test keys and a closed way out, the work needs none of those.
Decided with the plan "one Hub" (Daniël 2026-12-31): a second Hub, filled once from the test stand, on the same VPS.

## Decision
1. **A stack of its own**, `hub-prod`, with its own database, app key, tunnel, backups and address (`DB_MODE=eigen`). It follows the
   same released images as `hub-test`. The module Webshop is off there; the new shop stays on the test stand.
   While that module is off, `/` goes to `/app/` and the shop pages answer 404 (`CloseShopPages`); the pages of a customer (account,
   an existing order) stay open.
2. **One command** on the VPS, `aquatech-servertaken productie`: it runs the normal tasks of a new server for `hub-prod`, then server
   task 0030. It can be run again after a failure. With two stacks the fixed command does both, the test stand first.
3. **Own unit names.** The backup and disk tasks used fixed names (`hub-wal.timer` and so on), so a second stack would have taken over
   the timers of the first. `unit_prefix` (lib.sh) gives a production stack with its own database the prefix `hub-prod`; every existing
   server keeps its names. The dump and the update check of the two stacks run at different minutes.
4. **What comes along is a list** (`StartDataTables`): articles, suppliers, prices, categories, specifications, roles and the choices
   of the organisation. Customers, orders, accounts, keys and the content of the new shop stay behind. Every table and setting is on
   one of the two sides; a test fails on a new one.
5. **Two keys.** Several links and tokens are made from the app key, so one that is valid on the test stand must not be valid in production.
   Files are therefore decrypted by the one stack and encrypted again by the other. The rows go through a pipe between the two containers
   and are never on disk.
6. **Only into an empty Hub**, in one transaction, and only between two stacks with the same migrations.
7. The accounts do not come along: the first one is made in the terminal, colleagues are invited from the app.

## Alternatives
- Copy the whole database and clean it afterwards (as 0017 does for the test stand): whatever is forgotten in the clean-up then is in production.
- Make the test stand production: no place left to try the shop with the real articles.
- The Excel import of articles: has no pictures, documents, supplier prices or specifications.

## Consequences
- The VPS runs two Hubs: about 700 MB more in use, and an update of each needs memory for a moment (ADR 0190). `productie` refuses to
  start below 1500 MB free.
- From the day it is filled, articles and prices are changed in production; the test stand is not kept in step.
- The copy at home and the restore test (servertaken 0022 and 0026) follow one address; before customers are read in, production needs its own.
- A new table needs a line in `StartDataTables`. The list can go when production is filled and nobody will make a second one.
