# Stand 2026-12-12: retouren, terugbetalen en verzendmail (nieuwe stack)

## Gedaan
- Retouren (ADR 0057): `web_returns` + `web_return_lines` (0480), shop-API `/api/shop/orders/{order}/returns` (bekijken, aanvragen, intrekken), beheer `/api/webshop/returns` (lijst, detail met voorstel terugbetaling, besluit, afronden met terugboeken op voorraad). Poort `ReturnStock` → `Stock\StockReturnStock`. Event `WebReturnCompleted` voor Facturen.
- Terugbetalen (ADR 0058): `web_order_refunds` (0481), `Refunds`, queue-job `ProcessRefund`, `MollieRefunds` (idempotent op rij-id), afstemmen elke 15 min, event `WebOrderRefunded`. `/api/webshop/orders/{order}/refunds`.
- Achtergrondrondes (ADR 0059) in `routes/console.php`: onbetaalde online bestellingen vervallen na 24 uur (`UnpaidOrders`, annuleren via nieuwe `OrderCancellation`, ook gebruikt door `CancelOrderController`), verzendmail per zending met volgcode (`ShipmentMails`, 0521 `mail_sent_at`), geparkeerde DPD-labels opslaan of opruimen (`ShippingLabels::sweepParked`).
- `cutover.md`: volume `storage` en uitgaand verkeer.
- Bevroren: `webshop-retouren` (`web-returns.js`, `web-returns-mail.js`).

## Volgt
- Facturen luistert naar `WebReturnCompleted` / `WebOrderRefunded` (creditnota).
- SPA-scherm Retouren en knop Terugbetalen bij een bestelling; mails bij retourstatus.
- Mollie-start/sync en DPD-labels uit de app-container halen (geen egress), zie cutover.md.
