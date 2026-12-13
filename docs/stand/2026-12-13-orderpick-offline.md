# Orderpick offline (2026-12-13)

- `src/offline/orderpick-offline.ts`: cache + queue (pick, count), flush on mount and `online`.
- Screens: list, order, count use cache when offline and show a banner. `OrderpickQueue.vue` lists waiting and refused work.
- Not offline: receiving, packing slip, label, closing a count.
- Gaps: no service worker (pages must be loaded); no pixel-diff against old app.
