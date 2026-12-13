---
titel: Pakbonnen in bulk afdrukken en factuur bij verzenden van een bestelling op rekening
---

## Nieuws
- [orderpick] Bij Te picken kies je meerdere bestellingen en maak je er één PDF met pakbonnen van, op volgorde van de magazijnlocatie. Een bestelling waarvan de pakbon al is afgedrukt krijgt het label Pakbon afgedrukt.
- [facturen] Een bestelling op rekening krijgt vanzelf een factuur zodra hij helemaal is verzonden. In het orderdetail zie je de factuur en kun je hem zo nodig zelf maken.

## Changelog
`POST /api/orderpick/packing-slips` (`PrePickSlips`, `web_orders.packing_slip_printed_at`, migratie 0526), `InvoiceShippedWebOrder` bij `OrderShipped`, `WebOrderInvoicer` maakt ook een factuur voor een verzonden bestelling op rekening, `GET|POST /api/webshop/orders/{order}/invoice`. ADR 0140.
