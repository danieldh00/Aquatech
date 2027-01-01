# ADR 0173: Returns, paying on account and agreed terms per customer type

Status: accepted (2026-12-22), extended 2027-01-01 (Melding: TAK-0660, see the addendum). Melding: TAK-0370, TAK-0371, TAK-0372. Builds on ADR 0046 (webshop orders), 0057 (returns), 0129
(quote to order) and 0154 (checkout page).

## Context
Everybody could request a return in the shop, counted from the shipping date. On account was one setting for the whole shop, so a
new customer could order without paying. The checkout asked for agreement with the terms but did not record which text applied, and
shipping and returns were explained on several pages.

## Decision
1. **Who may return is decided by the order.** A consumer or guest requests a return in the shop within the cooling-off period
   (`shopReturnOptions.cooling_off_days`, never below 14). It ends at the end of the day in Amsterdam, counted from the delivery
   date, or from shipping plus `receipt_days` (default 5) while the delivery date is unknown. An order of a business customer, or one
   placed with the tick "Ik bestel zakelijk, zonder bedenktijd" (`web_orders.ordered_as_business`), has no returns in the shop: no
   block, no text, and the server refuses a direct request.
2. **Staff can always enter a return** for what was delivered, whatever the customer type and date. It gets `entered_by` and the
   name, sends no "received" mail, and then follows the normal steps. The customer sees it in the shop but cannot withdraw it.
3. **The tick belongs to a VAT number.** It is asked from a private customer who types one. A number that has a wrong format or that
   VIES refuses does not make an order business; an unreachable VIES does not block. A company name alone changes nothing. The shop
   API (`/api/shop/orders`) does not know the tick, so its orders of private customers stay consumer orders.
4. **On account is a permission per customer** (`customers.on_account_allowed`, off for everyone, administrators only) with an optional
   maximum (`on_account_limit_cents`). `OnAccount` decides at every order (shop, manual, accepted quote): not allowed, an overdue
   invoice, or open invoices + orders on account without invoice + this order above the maximum means paying up front. An advisory lock
   per customer keeps two orders at once from passing the maximum together. What was added to a paid order and is not invoiced yet
   counts too; the open deposit of a quote is taken off, because it is paid or already counts as an invoice. The shop-wide setting `on_account` is gone.
5. **A sales order that is paid up front** is an online order that never lapses: it cannot be picked until it is paid, by the payment
   link or by a bank transfer that staff register (`payment_registered_by`). Paying makes the invoice as for a shop order. Registering
   first syncs a running online payment; an online payment that still arrives later is refunded. The employee
   sends the amount that was on the screen; when it changed meanwhile nothing is registered (409 `amount_changed`). The right is
   `verkooporders.bewerken`: registering a payment is part of handling the order, paying money back keeps its own right.
   - **Amount.** Exactly the order total, for an order from a quote minus the deposit. The part of the deposit that comes off is kept on
     the order (`web_orders.deposit_deduction`, per VAT rate) under the deposit lock of the quote, so one deposit never pays two
     orders, and the invoice deducts the same amount. A cancelled order gives it free again. An unpaid deposit invoice comes first.
   - **Fully covered.** An order that the deposit covers completely counts as paid once the deposit is paid (`QuoteDepositPaid`), or at
     once when it is paid already; the customer is not asked for € 0,00. It can still be cancelled: its zero invoice is credited
     and the deposit is free for the other orders of the quote. Not once a part was shipped (409 `not_cancellable`).
   - **Only the amount that is due counts**, compared with the order locked. Any other amount is refunded and the customer is told; a refunded payment never counts again.
6. **One page explains shipping and returns**: `verzenden-en-retouren`, with the parts `#verzending`, `#retourneren` and
   `#herroepingsrecht`, found by the start of their H2 heading. The shop links to a part only when it has text. The old page
   `herroepingsrecht` redirects (302) only when the withdrawal part is published and contains the model form; until then all
   links keep pointing to the old page.
7. **The agreed texts are versioned.** `shop_terms_versions` holds the texts of the terms, the policy page and the privacy statement,
   with a hash; a changed text makes a new number. An order stores `terms_accepted_at` and `terms_version_id`. The checkout form carries a mark
   of the texts it was drawn with; when they changed before the order was sent, the form comes back with the tick empty.

## Consequences
- After this change every customer pays up front until an administrator ticks the box. Existing orders keep their payment method.
- Without online payment and without the permission a customer can only order by bank transfer (addendum).
- A paid order can be cancelled once its whole payment was paid back through Mollie (Melding: TAK-0529, ADR 0058).
- An order with a registered bank payment cannot be cancelled in the app; paying the money back by bank is not
  recorded here.
- An order moved to a work order is billed by the work order, also when it was to be paid up front (unchanged).

## Rejected
- A separate order status "waits for payment": the payment status already says it, and picking already checks it.
- Deriving "on account" from the customer group: business says nothing about credit.
- Storing the full texts on every order: the same text thousands of times.

## Addendum 2027-01-01: bank transfer in advance in the shop (Melding: TAK-0660)
Every customer of the shop, guests included, can choose to pay in advance by bank transfer. Such an order is the prepaid sales order of
point 5, placed by the customer: a boolean `web_orders.bank_transfer` on an online order, not a third payment method. A third value would
have to be added at every place that asks "on account or online" (picking, invoice, refunds, reports), while the answer there is the same
as for online. What differs from an online shop order is only that it does not lapse, holds its stock longer and gets its mail at once.

Because an unpaid order holds stock for days, the number of unpaid orders per visitor, e-mail address and customer is limited.
The shop hides the choice while the bank details are missing; an order that nobody can pay is worse than one choice less.
