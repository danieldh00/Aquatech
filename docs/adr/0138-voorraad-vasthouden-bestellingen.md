# 0138 Stock holds of webshop orders (30 minutes online, days on account)

Status: accepted (2026-12-13)

## Decision
- An unpaid online order holds its stock for 30 minutes (`web_orders.stock_hold_until`, migration 0524). An order on account holds it for the days in Beheer > Webshop > Betalen (`account_hold_days`, 0 to 90, default 14, 0 = until shipped or cancelled; `reserved_until`). `OrderReservations::release` runs every 5 minutes and frees the stock of orders whose hold has passed (`reservation_released_at`); the order stays and is not cancelled. An online order with a payment still running keeps its stock.
- The customer at the payment page (`OrderPayments::start`) holds the stock again for 30 minutes, never beyond the hold hours after placing; if the stock is gone the start is refused (409). A payment that comes in for a freed order holds what is still free (`reserveAvailable`); a paid order is never refused.
- `UnpaidOrders` (cancel after the hold hours) is unchanged. This restores the behaviour of the old app (`releaseUnpaidHolds`, `releaseExpired`).
- The reminder mail claims an order with the same conditions as its selection, so a payment or expiry between select and claim wins.

## Consequences
- Columns are nullable and added only, so the previous app version still reads the table.
- Old orders taken over by the import have no hold moments and are never freed by this round.
