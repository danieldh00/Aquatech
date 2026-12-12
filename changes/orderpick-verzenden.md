---
titel: Orderpick en DPD-labels in de nieuwe app
---

## Nieuws
- [orderpick] Nieuw scherm Orderpick in de nieuwe app: bestellingen picken met scanner of camera, ook op de telefoon, met pakbon en DPD-label per zending.
- [beheer] De DPD-koppeling voor verzendlabels staat in de nieuwe app onder Beheer > Koppelingen.

## Changelog
Nieuwe stack, domein Orderpick (ADR 0055, 0056): zendingen in `web_order_shipments` en `web_order_shipment_lines` (migratie 0520), API `/api/orderpick/orders` (lijst, detail, picken met controle op `shipment_count`, pakbon-PDF en DPD-label per zending; recht en module `orderpick`, zonder prijzen of adres), afboeken van voorraad en reservering via de poort `ShipmentStock`, event `OrderShipped` bij volledig geleverd. DPD Shipper Webservice (`/api/admin/dpd`, test en live, wachtwoord versleuteld, label één keer gemaakt en bewaard). SPA-schermen Orderpick, Orderpick-bestelling (scan en camera via `BarcodeDetector`) en DPD verzendlabels. Geen nieuwe dependencies.
