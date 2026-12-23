# Enter a new order (Nieuwe bestelling)
Staff enter a sales order by hand (WhatsApp, phone, e-mail, counter) in Verkoop > Bestellingen > "+ Nieuwe bestelling": customer search, article lines at the customer price, free lines, delivery, concepts without number, confirm gives a VO-number and reserves stock.
Where: frontend/src/views/webshop/NieuweBestellingView.vue, backend/app/Domains/Webshop/Orders/ManualOrders.php, backend/app/Domains/Webshop/Orders/OrderDraft.php

To a work order (Melding: TAK-0353): a sales order has the button "Werkorder maken"; see work-orders.md. With status Via werkorder the order cannot be picked, shipped, invoiced or changed; cancelling the work order makes it Nieuw again.

Payment (ADR 0173, Melding: TAK-0371): the form says whether the order goes on account or is paid up front and why. An order that is paid up front ("Vooraf betalen") cannot be picked until it is paid: by the link in the confirmation, or with "Betaling ontvangen" on the order when the bank transfer is in (`POST /api/webshop/orders/{order}/payment-received` with the `due_cents` on the screen; 409 when that changed). Paying makes the invoice. While the deposit invoice of the quote is unpaid, the mail and the order page ask that one first and offer no online payment; a bank payment is refused when a work order took the order over meanwhile (Melding: TAK-0444).
Confirm button (Melding: TAK-0387): "Bestelling bevestigen" waits until the price on the screen includes the last typed lines and the calculated shipping cost. When that cost cannot be calculated, a typed amount is needed.
