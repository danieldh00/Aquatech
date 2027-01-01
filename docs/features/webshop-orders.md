# Bestellingen (webshop)
Staff see, filter, cancel, ship in parts, invoice and export webshop orders; customers pay online by iDEAL and cards through Mollie or on account, and unpaid orders release stock.
Where: frontend/src/views/webshop/BestellingenView.vue, frontend/src/views/webshop/BetalenView.vue, frontend/src/views/webshop/BestellingView.vue, backend/app/Domains/Webshop/Orders/OrderPayments.php, backend/app/Domains/Webshop/Orders/
ADR: 0046
Shop session required (TAK-0203): `POST /api/shop/prices` and `POST /api/shop/orders` only price or order for a customer with that customer's shop session (`X-Shop-Session`); a `customer_id` without it is 401. A customer order (show, invoice, payment, slip, returns) opens only with the session (`OrderAccess`); guests use their guest token, which stops 2 years after the order (`WebOrder::opensWithGuestToken`, TAK-0654). The customer's own lists are `/api/shop/account/orders|backorders`; `/api/shop/customers/{id}/…` is gone.

## VAT number typed at checkout (TAK-0024, TAK-0095)
`POST /api/shop/orders` takes `vat_number`. For a logged-in private customer `VatShift::typed` checks it with VIES and the order keeps `vat_number` + `vat_check` (geldig/ongeldig/onbereikbaar); VAT stays 21% and an invalid number or VIES outage never blocks the order (Beheer can re-check). Guests are consumers: the number is ignored. Shift decisions (ADR 0092) are unchanged. The Node shop sends the typed number of a logged-in private customer (`storefront-vat-evidence.js`).

## VAT once per rate (TAK-0332)
Order totals (`ManualOrders::totals`, used by `OrderPlacer`, manual orders and `OrderEditor`) compute the VAT of a rate once over its lines plus the shipping (21%), as the invoice (`InvoiceMath`) and the checkout summary do, so order, Mollie amount and invoice match to the cent. With prices excl. VAT `shipping_vat_cents` is the part of the rate's VAT the shipping adds; with prices incl. VAT the shipping keeps its own price incl. VAT.
## Payments and cancelling (TAK-0387)
- A status check of a payment (webhook, return page, reconcile round) locks the order first, so two checks at the same time book or refund once. Booking and refund are one transaction.
- The webhook answers 503 when Mollie does not answer, so Mollie sends it again.
- A payment that comes in too late or double is sent back on that payment itself, not on the first paid one.
- An unpaid order that is opened again gets a new reservation time.
- An order with a shipment, also a partial one, cannot be cancelled: enter a return instead.
- An order that the deposit of its quote paid completely can be cancelled without a refund, also after lines were added (Melding: TAK-0449). The unpaid invoice of the addition is credited with it (the credit note is not mailed by itself). When that invoice is paid, the answer is 409 `addition_paid` with its number: credit it and pay it back first. The screen shows *Annuleren* by `prepayment.covered` of the order, the same check as the API.
- The confirmation mail and PDF show the VAT per rate, the same split as the invoice.
- A paid order whose whole payment was paid back can be cancelled, leaves the pick list and is credited for what was not credited yet. While the refund is still on its way at Mollie the screen says so and cancelling waits (Melding: TAK-0529).
- An order on account that is shipped in parts shows when a delivery has no invoice, with the button "Factuur maken" (`missing_deliveries` in `GET/POST /api/webshop/orders/{order}/invoice`).
A sales order that is paid in advance by bank gets one reminder with the bank details after seven days, as long as it is not older than 30 days (`OrderPaymentReminders`, mail text `reminder_prepaid`, Melding: TAK-0540). A failed order confirmation shows in `mail_error` and as an open task.

## Shop orders by bank transfer (Melding: TAK-0660, ADR 0173)
- `payment_method` stays `online`; `web_orders.bank_transfer` marks the order. `WebOrder::isPrepaidSale()` (and the scope `prepaidSales`) is the one place that says which orders wait for a bank payment: orders of the office and these. They share everything: picking is refused until "Betaling ontvangen", that click makes the paid invoice, the reminder goes after seven days and the order never lapses by itself.
- The stock is held as long as for an order on account (`account_hold_days`, default 14 days). With 0 (until shipped) it still ends after 14 days, because anybody can place such an order.
- Concept purchase orders for articles the supplier delivers are made at "Betaling ontvangen", not at placing (`PrepareSupplierOrders`). An employee can still make them earlier with "Leveranciersbestelling klaarzetten".
- Limits on unpaid orders: 2 per e-mail address and 3 per visitor for guests, 10 per customer (`WebOrder::holdingUnpaid`). An order counts until its stock is free again.
- The KPIs "Te verzenden bestellingen" and "Webshop-omzet" leave out a shop order by bank transfer until it is paid.
- The note of a guest is not in the mail before the payment: a guest can type any address.
- An unpaid order that moves to a work order is billed there and never gets "Betaling ontvangen": make its purchase orders with the button.

## Orders at the office (Melding: TAK-0544)
- The list filters on period (`from`, `to`: local days in Amsterdam) and on `payment=waiting`: prepaid orders of every source with status Nieuw that are not paid (`WebOrder::awaitingPayment`). Each row has `waiting_days`. The Excel export takes the same filters. The screen opens filtered with `/bestellingen?betaling=wacht`; the dashboard task "Verkooporders die wachten op betaling" links there and counts only orders entered by staff or made from a quote, and shop orders by bank transfer, because an unpaid online shop order lapses by itself.
- "Gegevens wijzigen" corrects the delivery address, e-mail address and phone number of an order with status Nieuw, also a paid one (`OrderDetailsEditor`). The customer card stays as it is. Another country is refused (409 `country_changes_amount`) when the VAT or the shipping cost would change. The change log and the audit log name the fields, never the values. The answer lists what still carries the old address (`stale`: label, printed packing slip, planned sales shipment, purchase order that goes straight to the customer); nothing of that is changed by itself.
- Cancelling can mail the customer, with a reason (`send_mail`, `reason`); the screen has it ticked. An unpaid online order that lapses always mails the customer, with a link to the order. Both texts are in Beheer > Huisstijl > Mail-opmaak (`order_cancelled`, `order_lapsed`).
- "Bevestiging opnieuw versturen" mails the order as it is now (`POST .../confirmation`, 6 per minute); the company gets no second notice. Not for a cancelled order or an online shop order that is not paid yet; a shop order by bank transfer can be mailed before the payment.
