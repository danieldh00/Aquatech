# Work orders: leftovers of the release review (TAK-0422)

1. **What is there:** discount lines of the quote no longer block the nacalculatie, Meerwerk of the administrator after the
   invoice joins the open draft on "Goedkeuren, op de factuur", work orders of guest orders are in the AVG export, erasure and retention, a restored work order
   and its sales order never both hold the material, and Resultaat per project reads with a fixed number of queries. The
   sixth point (planned material billed next to a sales order) was already solved in PR 1218.
2. **What not:** free text of a work order (title, instructions, handover notes, Meerwerk and booking notes) stays after
   erasing a person; permanently deleting the work order clears it. A restored work order whose order was given back,
   edited and handed over again keeps the order lines of the backup.
3. **Builder's choices:** see the additions in ADR 0170.
4. **Work for the owner:** none.
