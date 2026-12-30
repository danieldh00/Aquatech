# ADR 0187: Articles that are phased out ("Uitlopend")

Status: accepted (2026-12-30), Melding: TAK-0589; the choices below are the advised options of the builder (ADR 0018).

## Context
Some articles are sold until they are gone and never bought again. The app kept proposing them for purchase, and the shop kept accepting orders for more
than there was. Archiving by hand came too early (stock left) or was forgotten. Archiving must stay right when orders, receipts and counts happen at the
same moment.

## Decision
1. **A checkbox on the article, not a status.** `phase_out` stands next to `archived_at`. Packagings follow their article, sub-articles have their own
   checkbox, a group follows its sub-articles. Only for articles with "Voorraad bijhouden", and never on a composed product itself.
2. **The app archives and restores by looking at how things are now** (`Stock/PhaseOut::settle`): nothing on hand, nothing reserved, no sold line still to
   deliver. It runs after the commit of every booking or change in a reservation, and every fifteen minutes as a safety net. No events that can be missed,
   and running it twice changes nothing.
3. **`phase_out_archived` marks what the app archived.** Only that comes back by itself and only that gets a 301 in the shop. What a person archived stays
   archived.
4. **It never waits for a stock or article row** (`for update skip locked`). Whoever holds the row settles again after its own commit. So it cannot be part
   of a deadlock and never delays a booking. It does take the locks for compositions and for order stock, always in that order.
5. **The limit is checked under the lock of the order stock**, so two orders at once never both get the last piece. Staff get the same limit as customers.
   An order that waited for stock already may keep that quantity. For a composed product the parts that still have to be used count.
6. **A part of an active composed product is not archived**, because the product would lose a part. The dashboard lists it as a task.
7. **Restoring by hand without stock makes it a normal article again**; otherwise the next booking would archive it again.
8. **An accepted quote stays accepted when the stock has gone meanwhile**; no order is made and staff see why.

## Consequences
- A work order or a loose invoice is not limited, as asked: material can still be booked below zero there.
- Buying it by hand stays possible, after a warning.
- An article that is archived keeps its history, and its old address goes to its main product or its category.
