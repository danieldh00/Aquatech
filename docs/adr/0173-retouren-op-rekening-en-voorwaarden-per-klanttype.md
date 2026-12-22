# ADR 0173: Returns, paying on account and agreed terms per customer type

Status: accepted (2026-12-22). Melding: TAK-0370, TAK-0371, TAK-0372. Builds on ADR 0046 (webshop orders), 0057 (returns), 0129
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
   name, sends no "received" mail, and then follows the normal steps.
3. **The tick belongs to a VAT number.** It is asked from a private customer who types one. A number that has a wrong format or that
   VIES refuses does not make an order business; an unreachable VIES does not block. A company name alone changes nothing. The shop
   API (`/api/shop/orders`) does not know the tick, so its orders of private customers stay consumer orders.
4. **On account is a permission per customer** (`customers.on_account_allowed`, off for everyone, administrators only) with an optional
   maximum (`on_account_limit_cents`). `OnAccount` decides at every order (shop, manual, accepted quote): not allowed, an overdue
   invoice, or open invoices + orders on account without invoice + this order above the maximum means paying up front. An advisory lock
   per customer keeps two orders at once from passing the maximum together. The shop-wide setting `on_account` is gone.
5. **A sales order that is paid up front** is an online order that never lapses: it cannot be picked until it is paid, by the payment
   link or by a bank transfer that staff register (`payment_registered_by`). Paying makes the invoice as for a shop order. Registering
   first syncs a running online payment; an online payment that still arrives later is refunded.
6. **One page explains shipping and returns**: `verzenden-en-retouren`, with the parts `#verzending`, `#retourneren` and
   `#herroepingsrecht`, found by the start of their H2 heading. The shop links to a part only when it has text. The old page
   `herroepingsrecht` redirects (302) only when the withdrawal part is published and contains the model form; until then all
   links keep pointing to the old page.
7. **The agreed texts are versioned.** `shop_terms_versions` holds the texts of the terms, the policy page and the privacy statement,
   with a hash; a changed text makes a new number. An order stores `terms_accepted_at` and `terms_version_id`.

## Consequences
- After this change every customer pays up front until an administrator ticks the box. Existing orders keep their payment method.
- Without online payment and without the permission a customer cannot order in the shop.
- An order moved to a work order is billed by the work order, also when it was to be paid up front (unchanged).

## Rejected
- A separate order status "waits for payment": the payment status already says it, and picking already checks it.
- Deriving "on account" from the customer group: business says nothing about credit.
- Storing the full texts on every order: the same text thousands of times.
