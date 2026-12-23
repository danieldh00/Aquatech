# Work orders, planning, project results and mobile app (TAK-0390, TAK-0393, TAK-0403, TAK-0404)

1. **What is there:** all findings of the code review of 2026-12-23 for work orders, planning and the mobile app, a new work
   order after a cancelled one, no shipment for an order Via werkorder, and Marge per eigen uur in Resultaat per project.
   Every finding has a test. Details in `docs/features/work-orders.md`, `planning.md`, `mobile-app.md` and
   `sales-shipments.md`.
2. **What not:** amounts on invoices made before this change are not recalculated.
3. **Builder's choices:** see the additions in ADR 0170. The own hours belong to one chosen employee; a project without own
   hours shows a dash and does not count in the average.
4. **Work for the owner:** choose once whose hours are the own hours, on Resultaat per project ("Eigen uren van").
