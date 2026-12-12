---
titel: Inkoop in de nieuwe app
---

## Nieuws
- [voorraad] In de nieuwe app staan nu Inkooporders en het Bestelvoorstel. Ontvangen en het bestelvoorstel werken zodra de voorraad ook is overgezet.

## Changelog
Nieuwe stack: domein Purchasing (ADR 0035, migraties 0270-0272) met inkooporders, ontvangen (alles of niets, `seen`-controle tegen dubbel boeken), ontvangstbon, bestelvoorstel, automatische voorstellen per voorkeursleverancier en prijslijsten van leveranciers (Excel via `XlsxReader` of JSON, controleren en toepassen). Voorraad via de interface `StockGateway`, gekoppeld aan `Stock\StockLedger` (`LedgerStockGateway`). Prijslijst inlezen ook als blok op de pagina Import en export. Inkoopprijs volgt de voorkeursleverancier en de verkoopprijs de prijsfactor via `Articles\PurchasePrices`; een backup-leverancier verandert geen artikelprijzen. SPA-schermen Inkooporders, Inkooporder en Bestelvoorstel (lazy). Oude inkoopbestanden in `hub/` bevroren.
