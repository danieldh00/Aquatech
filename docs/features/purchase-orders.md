# Inkooporders
Staff make, place, mail and receive purchase orders; receiving books stock at the order price.
Where: frontend/src/views/inkoop/InkooporderView.vue, frontend/src/views/inkoop/InkoopordersView.vue, backend/app/Domains/Purchasing/PurchaseOrders.php
ADR: 0035
Goods without a purchase order are received in the orderpick app (Ontvangen > Ontvangen zonder inkooporder, TAK-0093); received orders show freight and cost incl. freight per line.
Mailing a concept to the supplier saves the lines and delivery address on the screen first, and ordering a new order at once opens that order (TAK-0388). Saving another card keeps typed receive quantities. Leaving with unsaved input asks first.
