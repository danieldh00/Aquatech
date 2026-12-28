# 0058 Paying back through Mollie in the new stack

Date: 2026-12-12, extended 2026-12-28 (Melding: TAK-0529). Status: accepted.

## Context
The old app paid back with `webPayments.refund` (record first, then Mollie, then finish, plus reconcile). In the new stack the app container has no outgoing traffic; only queue and scheduler may go outside (`ops/compose.yaml`).

## Decision
- Table `web_order_refunds` (migration 0481): per refund the Mollie payment, amount in cents, status `aangevraagd` → `bezig` → `terugbetaald` or `mislukt`, error message, attempts.
- A request only writes the row (order locked; at most what that one payment has left). The queue job `ProcessRefund` sends it to Mollie after the commit. A failed refund holds no money.
- Never double: the row id goes along as `metadata.refund_id` and as `Idempotency-Key`; before creating, the job looks for an earlier refund with that reference at Mollie.
- Mollie unreachable: the row stays `aangevraagd` and the scheduler (every 15 minutes, `Refunds::reconcile`) tries again; after 5 attempts or a refusal (4xx) it is `mislukt` with Mollie's message. Rows on `bezig` are asked for at Mollie.
- At `terugbetaald`: audit and the event `WebOrderRefunded` (for Facturen).
- Port `RefundGateway` (implementation `MollieRefunds`, key `mollieApiKey` from the settings, read per call). Staff: `GET|POST /api/webshop/orders/{order}/refunds`, also without a return (payment after cancelling, goodwill).

## Added 2026-12-28
- **A repeated request pays back once.** The request carries an `Idempotency-Key` from the form (`Idempotency::once`).
- **`web_order_refunds.uncounted_reason`** (migration 0673) tells a refund that never counted as payment of the order (too late, double or wrong amount) from one that gives the payment back. Only the second kind counts for "paid back" and for a missing credit note.
- **An order that was paid back completely can be cancelled** (`PaidBack`): only once Mollie confirmed every refund. Cancelling credits what is not credited yet.
- **A refund without a return makes no credit note by itself.** It becomes an open point ("terugbetaald, nog te crediteren") with a link to the invoice, because only the office knows whether it is goodwill, a price correction or goods. A failed refund, or one that hangs, is an open point too.
- **Dropping the rest** of a partly shipped order (`OrderRemainder`) credits the dropped lines and requests the refund in one transaction. Money that already went back without a credit note is taken off, and what was added after the payment was never paid, so it does not go back. The answer names what was refunded before and what staff must pay back themselves (paid by bank).

## Not yet
- Cancelling a paid order together with its refund in one step: pay back first, then cancel.
