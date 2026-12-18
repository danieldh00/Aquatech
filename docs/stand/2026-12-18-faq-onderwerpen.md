# FAQ page grouped by topic (TAK-0200, mockup option A)

## Wat er staat
- Optional `topic` per faq item (sanitizer, shop model, Beheer editor). Topics give anchor chips + a heading per topic; no topics = old plain list.
- Migration 0646 groups only the untouched default page (no user on the row, default questions) and adds a contact CTA.

## Wat nog niet
- Client-side chip filtering (chips are anchor links, no JS). The old hub/ `normalizePage` does not know `topic` (frozen).

## Handwerk voor de eigenaar
- None.
