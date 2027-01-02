# Inkooporders
Staff make, place, mail and receive purchase orders; receiving books stock at the order price.
Where: frontend/src/views/inkoop/InkooporderView.vue, frontend/src/views/inkoop/InkoopordersView.vue, backend/app/Domains/Purchasing/PurchaseOrders.php
ADR: 0035
Goods without a purchase order are received in the orderpick app (Ontvangen > Ontvangen zonder inkooporder, TAK-0093); received orders show freight and cost incl. freight per line.
Mailing a concept to the supplier saves the lines and delivery address on the screen first, and ordering a new order at once opens that order (TAK-0388). Saving another card keeps typed receive quantities. Leaving with unsaved input asks first.
Prices per supplier (TAK-0532): a new line has an empty price, which the server fills with the price of the chosen supplier. Choosing another supplier on a concept clears untouched prices, numbers and packs of the old one (back at the first supplier they return); typed prices and document lines stay. A receipt or an applied invoice also updates the price of that supplier at the article (`ReceivedPrices.php`, ADR 0035).
A pack name may have 60 characters, as on the article.
Full boxes (TAK-0672): on a concept a line whose quantity is no multiple of "Bestellen per" of the chosen supplier (`article_suppliers.order_qty`) shows "Gaat per 20." with a button that rounds it up; also on saved lines and lines read from a document. It only advises: the typed number can be saved and ordered. Not on receipts and not on lines in a purchase pack. `frontend/src/views/inkoop/order-quantities.ts`.
Files of an order (card "Bestanden"), also the PDF that was read for a receipt or invoice: see stock-files.md (Melding: TAK-0677). It replaces the single document per order of TAK-0021.
