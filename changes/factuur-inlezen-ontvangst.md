---
titel: Latere factuur inlezen op een ontvangen inkooporder
---

## Nieuws
- [voorraad] Komt de factuur van de leverancier later dan de levering? Lees hem in op de ontvangen inkooporder (kaart *Factuur inlezen*). Je ziet per regel de afwijking in aantal en prijs; na bevestigen worden de inkoopprijs, de kostprijs van de voorraad die er nog ligt en de inkoopprijs van het artikel bijgewerkt. Wat al verkocht is houdt zijn kostprijs.

## Changelog
- Nieuwe stack, Melding: TAK-0021 (ADR 0130): `POST /api/purchasing/orders/{order}/invoice/read` vergelijkt een ingelezen factuur met de ontvangst (`InvoiceComparison`, schrijft niets); `POST …/invoice/apply` zet bevestigde prijzen door (`InvoicePrices`: orderregel, `CostLayers::reviseUnitCost` op de lagen van de order, artikelprijs alleen bij de nieuwste ontvangst en geen back-upleverancier). Lezen met AI gedeeld in `SupplierDocumentReading`; `OrderDocumentMatcher::match` kan een vaste leverancier krijgen. Kaart `OrderInvoiceCard` op de inkooporder.
