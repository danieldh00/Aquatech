# Audit findings in work order costing, sales orders and refunds (TAK-0528, TAK-0529)

**Done**
- TAK-0528 and TAK-0529: every finding of both briefs, each with a test that failed on the old code.
- Migration 0673 (`web_order_refunds.uncounted_reason`).
- New: "Rest laten vervallen" on a partly shipped order (ADR 0058, `docs/features/order-changes.md`).

**Choices**
- A refund without a return becomes an open point instead of an automatic credit note: only the office knows what it was for.
- A missing invoice does not block archiving a work order (ADR 0170).
- Orders from a quote or entered by staff keep their agreed prices when they change; only unpaid shop orders are priced again.
- The customer's own backorder view stays as it was: before a shipment the order is simply open.

**Not done**
- Cancelling a paid order together with its refund in one step (ADR 0058, "Not yet").
- A short composed product does not list its parts in Backorders.

**Work for the owner**
- None.
