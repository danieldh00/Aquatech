# ADR 0174: Composed products from other articles

Status: accepted (2026-12-22). Melding: TAK-0373. Builds on ADR 0023 (articles), 0030 (stock ledger and FIFO layers), 0032 (order
reservations), 0035 (purchase proposal) and 0055 (orderpick).

## Context
Prefab sets are assembled in the workshop from articles that are also sold loose. Their price was typed by hand and got out of date,
the parts were never booked off, and the purchase proposal did not see that parts were needed.

## Decision
1. **An article is a composed product when it has rows in `article_components`**; there is no flag that can disagree with them. One
   level only: a part is an ordinary article, never a group or a composed product. A part of an active composed product cannot be
   archived or deleted, and an archived composed product only comes back when its parts are active and not composed themselves.
2. **The database keeps the prices.** Article prices are written in many places (form, bulk, import, price list, receipt,
   proposal), partly with query-builder updates. Triggers therefore set the cost price (always) and the sale price (price mode
   `onderdelen`: the parts plus `composition_fixed_cents`). Each part is rounded to cents, so the total is the sum of the lines on the
   screen. A part without a price makes the total unknown, never a guess.
3. **Reservations of parts are derived, not stored.** An order or work order reserves the composed product in full. What is reserved
   above the assembled stock, times the quantity per piece, is held of each part (`ComponentDemand`). It follows a cancel, a change, a
   count and an assembly by itself, so nothing is reserved twice or left behind. The oldest reservation gets the assembled stock.
4. **Assembly is a pair of ledger bookings** of kind `samenstellen`: parts off (FIFO), pieces on at the value of the consumed layers.
   Taking apart is the reverse; the value of the pieces is spread over the parts by their current cost price.
5. **An issue beyond the assembled stock assembles first** (`StockLedger::bookFor`), whichever document books it. So the parts leave
   the stock once, and cost of goods sold counts only the composed product. A count or correction never touches the parts.
6. **One allocator** (`StockBudget`) decides what can be delivered, for the webshop, the order, the pick list and the shipment.
   Loose articles go before composed products, and parts shared by two lines are given once.
7. **The composition stays inside the back office.** Only the article API and the pick screen return it. The webshop gets one number
   (assembled plus what can be made); customer documents have the product line only.
8. A part without stock keeping counts in the prices, but never limits, reserves or books anything.

## Consequences
- The composed product is never in the purchase proposal; its parts are, with the order numbers that need them.
- A purchase price typed on a composed product is overwritten by the sum of its parts.
- Whoever may set prices (`artikelen.prijzen`) may change the composition, because it decides the price.
- Out of scope: composed products inside composed products and labour time.
