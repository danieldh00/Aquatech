# Retouren
Consumers and guests request a return in the shop within the cooling-off period, staff enter one for any order; staff approve it, restock and credit it, and the money is refunded through Mollie.
Where: frontend/src/views/webshop/RetourenView.vue, backend/app/Domains/Webshop/Returns/, backend/app/Domains/Webshop/Refunds/
ADR: 0057, 0058, 0173

Excel export: GET /api/webshop/returns/export (one row per returned line, same status filter, button on the Retouren list).

Who may request (Melding: TAK-0370): private customers and guests, from receipt (delivery date, else shipping + `receipt_days`) until the end of the last day of the cooling-off period. Settings: Beheer > Webshop > Retouren (`GET/PUT /api/webshop/return-settings`, minimum 14 days); shop texts use the same number. A business order (customer group, or the tick "Ik bestel zakelijk, zonder bedenktijd" at the checkout) shows nothing about returns in the shop and the server refuses it.
Staff entry: card Retouren on the order, button "Retour invoeren" (`GET/POST /api/webshop/orders/{order}/returns`, right `verkooporders.retour`), for delivered pieces that are not in another return, without a period. Who entered it is shown on the return.
Refund without an answer (Melding: TAK-0387): when the last attempt at Mollie gives no answer, the refund is looked up there first; it fails only when Mollie says it does not exist, and stays requested as long as Mollie is silent.
Restocking (Melding: TAK-0446): an article without stock keeping never left the stock, so taking it back books nothing.
