---
titel: Inkooporder-PDF toont het adres van de leverancier
---

## Nieuws
- [voorraad] De PDF van een inkooporder toont onder de naam van de leverancier het adres, en achter elke regel de code van de fabrikant in plaats van de interne code (als die bekend is).

## Changelog
`SupplierDirectory::contact` geeft adres, postcode en plaats; `PurchaseOrderPdf` tekent ze onder de naam en gebruikt `supplier_sku` tussen haakjes (Melding: TAK-0107).
