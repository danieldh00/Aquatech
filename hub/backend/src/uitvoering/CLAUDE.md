# Uitvoering: werkorders, planning, portaal, foto's (backend/src/uitvoering)

Only the rules for this folder; on conflict the root `CLAUDE.md` wins. The full memory is in the root `CLAUDE.md` (search by term).

- A customer sees only own data (`quotes.customer_id` or `service_requests.customer_id`) and never hours, notes, instructions, cost price or internal fields; `customerWorkOrder` and `handoverOf` are whitelists.
- A write that must work offline: header via `AquatechOffline.headers`, handle 202 `{ queued }`, server with `Idempotency-Key`/`ifBaseOf`, and in `QUEUEABLE`. A new offline GET goes in `CACHEABLE`, a new offline page in `PRECACHE_PAGES`.
- Photos: check type on content, strip EXIF, store via `vault.sealBytes` (AAD `<tenant>:foto:<id>:…`).
- Book hours and materials via `workLogStore` (idempotent with `client_id`); stock follows via `workLogStore.hook`.
- Outsourcing: before accepting only `previewOf` (no customer data), after that `handoverOf`.
- Public customer links: store the token only as SHA-256, send via a header and let it expire (`public-links.js`).
