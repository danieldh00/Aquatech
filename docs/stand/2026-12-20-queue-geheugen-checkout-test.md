# Queue memory and an end-to-end checkout test (TAK-0305, TAK-0302)

## Wat er staat
- TAK-0305 (audit N-03): the queue container gets 512m; each worker runs with `memory_limit=224M`, so two workers plus process overhead fit. Host task 036 puts the compose file on apps01 and restarts the stack with the same images. Memory budget in docs/schaalgrens.md: 1632 MB of `mem_limit` for the running services on the 6 GB VM, PostgreSQL outside it.
- TAK-0302 (audit T-14): `CheckoutMollieFlowTest` runs the whole guest money flow through the real routes, form handlers, order page and the real Mollie gateway; only Mollie's API is an `Http::fake`. It asserts the server totals and shipping, the payment request (amount, return page, webhook), pay status `betaald` after the webhook and the thank-you page.

## Wat nog niet
- Not a Playwright test: the e2e workflow serves only the SPA build with a mocked API (`vite preview`), without Laravel, database or SSR shop. A browser test of the shop needs the full stack in CI, which is a workflow change (separate PR for the owner). The backend flow test runs in the required `ci` check instead.
- Quote acceptance and invoice finalisation end to end (nice to have) are not added.
- No alert on a restarted queue container: the app cannot see Docker; the container healthcheck already marks a stopped worker unhealthy.

## Keuzes van de bouwer
- 512m plus a per-worker cap of 224M (both options of the melding), so one heavy job fails alone instead of an OOM kill of both workers.

## Handwerk voor de eigenaar
- Run the fixed servertaken command (task 036) after the merge.
