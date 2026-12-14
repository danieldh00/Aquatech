# Status: backorders for the customer in the shop API

Melding: TAK-0046. Shop API only (the shop is a separate server-rendered client): `fulfilment` on the order, `has_backorder` in the order lists, open backorder overview per customer and per account. Tests: `CustomerBackordersTest`.

Open: shop screens (labels "Deels in backorder", columns, tab "Openstaande backorders"); "Gefactureerd" column and invoice/packing-slip downloads per order (needs TAK-0045); status "Onderweg" (shipments are only created when goods leave, so shipments with track & trace are returned instead).
