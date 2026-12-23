# Cancelling an order that the deposit covers, after a line was added (TAK-0449)

- Cause: `coveredByDeposit` compared the deposit with the total including the added line, so the order counted as paid by the customer and could not be cancelled.
- Now the additions after the payment are left out (`OrderAmountDue::addedAfterPayment`). Cancelling credits the unpaid additional invoice too; a paid one has to be credited first (`addition_paid`).
- `WebOrderInvoicer::supplement` makes no invoice any more for an order that was cancelled before the listener ran.
- The order screen follows `prepayment.covered` from the API instead of its own check on the amount.
- Tests: three in `QuotePrepaymentTest`, one in `Bestellingen.spec.ts`; all failed before the fix.
- Left: the credit note of the addition is not mailed by itself, the same as for other credit notes.
