---
titel: Visma-koppeling in de nieuwe app
---

## Nieuws
- [facturen] De koppeling met Visma eAccounting staat in de nieuwe app onder Beheer > Koppelingen > Visma: verbinden, artikel per omzetcategorie kiezen, facturen doorsturen en het logboek bekijken.

## Changelog
Nieuwe stack, Visma eAccounting (ADR 0051): tabellen `visma_invoices`, `visma_customers` en `visma_log` (migratie 0420), OAuth met een eigen app-registratie per installatie (geheimen versleuteld in `vismaSecrets`, terugkeer via de SPA-pagina `/app/beheer/koppelingen/visma/terug`), versturen van facturen, creditfacturen en klanten met pauze en onderdelen, automatisch via event `InvoiceFinalized` en `visma:sync` (elke 10 minuten), logboek met teller voor herhaalde fouten, scherm Beheer > Koppelingen > Visma, overname uit de oude app met `visma:import-oud` (vanzelf bij de eerste start, na de facturen). Geen nieuwe dependencies.
