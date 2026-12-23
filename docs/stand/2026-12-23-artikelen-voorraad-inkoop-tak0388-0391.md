# Articles, stock and purchasing (TAK-0388, TAK-0389, TAK-0391, TAK-0407)

1. **What is there:** all findings of the code review of 2026-12-23 in these three areas, and the buttons "Excel inlezen" and
   "Excel downloaden" at the top of Voorraad boeken. Details per feature in `docs/features/`: `articles.md`,
   `stock-overview.md`, `stock-booking.md`, `stock-count.md`, `orderpick.md`, `supplier-price-list.md`, `purchase-orders.md`,
   `shipments.md`, `purchase-proposal.md` and `suppliers.md`.
2. **What not:** a price list row that changes only the lead time still counts as unchanged. Freight that was spread before
   this version has no mark; the first click on such a shipment sets it.
3. **Builder's choices:** goods do not say with which shipment they came, so the freight of shipments that share an order
   is spread over all goods of those orders. Freight counts once that shipment was spread, not while it is still on its way.
   A net price above the gross price is a warning, not an error. A GO! registration that was never confirmed can still be
   cancelled here, because there is no waybill to cancel at GO!.
4. **Manual work for the owner:** none. Migration 0665 only adds nullable columns.
