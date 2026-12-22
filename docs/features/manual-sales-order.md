# Enter a new order (Nieuwe bestelling)
Staff enter a sales order by hand (WhatsApp, phone, e-mail, counter) in Verkoop > Bestellingen > "+ Nieuwe bestelling": customer search, article lines at the customer price, free lines, delivery, concepts without number, confirm gives a VO-number and reserves stock.
Where: frontend/src/views/webshop/NieuweBestellingView.vue, backend/app/Domains/Webshop/Orders/ManualOrders.php, backend/app/Domains/Webshop/Orders/OrderDraft.php

To a work order (Melding: TAK-0353): a sales order has the button "Werkorder maken"; see work-orders.md. With status Via werkorder the order cannot be picked, shipped, invoiced or changed; cancelling the work order makes it Nieuw again.
