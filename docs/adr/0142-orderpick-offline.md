# ADR 0142: Orderpick offline (cache and queue)

Status: accepted (2026-12-13)

## Context
The old orderpick app worked without a connection through a service worker (picks and counts queued). The new SPA has no service worker (ADR 0082 uses a localStorage cache plus queue for work orders).

## Decision
- Same pattern as ADR 0082: `frontend/src/offline/orderpick-offline.ts`.
- Cached: pick list, first 40 orders, open count, up to 60 location line sets. Keys carry the user id; `signOut` wipes the prefix `aquatech_offline_`.
- Queue: kinds `pick` and `count`, each with its own `client_id`, deduplicated on enqueue. Flush is oldest first. Offline, 5xx, 401, 419 and 429 stop the round. Any other error marks the item (`error`) and keeps it until the picker discards it.
- Offline pick is accepted by the screen only when the network call fails with status 0. The order is hidden from the list and shows "Wacht op verbinding".
- Receiving, packing slip and label stay online.

## Consequences
- No service worker: pages themselves must already be loaded (lazy chunks are not precached). Accepted limit.
- A pick that was refused (409 `changed`) stays visible with Weggooien.

## Known limits
- A queued pick has no idempotency key. If the first request reached the server but its answer was lost, the flush gets 409 `changed` and the item shows as refused: the order is already picked; the picker discards it. No data is lost.
- Up to 60 location line sets are cached; a count with more locations drops the oldest.
