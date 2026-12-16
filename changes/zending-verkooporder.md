---
titel: Zending en transportopdracht vanuit een verkooporder
---

## Nieuws
- [voorraad] Voor een verkooporder die niet met de koerier gaat, kun je een zending maken met aflevergegevens, een transporteur of eigen transport en een geplande datum. De klant krijgt automatisch een mail bij ingepland, onderweg, datum gewijzigd en afgeleverd.
- [voorraad] Je kunt een transporteur eerst om een prijs vragen (ook voor een mogelijke order) en die met één klik omzetten in de opdracht met de afgesproken prijs. De vrachtkosten staan alleen intern bij de order, nooit bij de klant.

## Changelog
Melding: TAK-0034. Migratie 0624: `sales_shipments`, `sales_shipment_mails`; `shipment_transport_orders` krijgt `sales_shipment_id`, `kind` en de statussen prijsaanvraag/offerte_ontvangen/niet_gekozen (`shipment_id` nullable, precies één van de twee). API onder `/api/webshop/sales-shipments`; mailtekst in `SalesShipmentText`.
