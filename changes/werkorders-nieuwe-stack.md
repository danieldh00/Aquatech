---
titel: Werkorders, uren en materiaal in de nieuwe versie
---

## Nieuws
- [werkorders] In de nieuwe versie staan werkorders, uren boeken, materiaal boeken en de urenstaat (Excel). Bestaande werkorders en geboekte uren gaan bij de overstap vanzelf mee.
- [werkorders] De AI-koppeling kan weer een concept-werkorder maken, uren en materiaal boeken en de urenstaat als Excel geven.

## Changelog
Nieuwe stack: domein `WorkOrders` (ADR 0080, migratie 0350: `work_orders` met `revision`, `work_order_hours`, `work_order_materials`). Materiaal via `Stock` (afboeken en reserveren), factuur uit een werkorder via `InvoiceBook` (`WorkOrderInvoicer`, concept vanzelf bij Gereed), urenstaat (`Timesheet`, xlsx). Offertekoppeling via poort `QuoteSource` (adapter volgt met de offertes). MCP-tools `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, status werkorder, recente werkorders en rapport urenstaat terug met hetzelfde contract. Overname `werkorders:import-oud --auto`. SPA-schermen Werkorders, Werkorder en Urenstaat. Geen nieuwe dependencies.
