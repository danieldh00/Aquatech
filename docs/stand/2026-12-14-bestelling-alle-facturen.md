# Status: all invoices and open amount on the order screen

Melding: TAK-0045. Verkoop > Bestellingen > order: lists every invoice of the order (one per shipment for an order on account) with number, status and amount, plus the open amount of the final, unpaid invoices. The API already returned `invoices`; the screen now uses it. Test: `Bestellingen.spec.ts`.

Remaining for the melding: sum check on the last shipment invoice, "Nog niet gefactureerd" list after 30 days.
