---
titel: Goederen ontvangen zonder inkooporder en vracht per regel
---

## Nieuws
- [orderpick] In de orderpick-app kun je goederen ontvangen zonder inkooporder: kies de leverancier, scan de artikelen, vul de aantallen in en boek. Prijzen zie je daar niet.
- [voorraad] Op een ontvangen inkooporder of pakbon staan nu per regel de vracht en de kostprijs per eenheid inclusief vracht.

## Changelog
TAK-0093: `DirectReceiptController` (leveranciers, artikel op scan, boeken via `PurchaseOrders::createReceived`), scherm `OrderpickReceiveDirectView`, `FreightInvoices::linesForSource` en `freight_cents`/`cost_incl_freight_cents` per regel in `OrderData::detail`.
