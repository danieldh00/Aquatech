---
titel: Debiteuren, Visma-status en offerteadres gelijk aan de oude app
---

## Nieuws
- [facturen] Debiteuren toont weer het aantal facturen, het openstaande bedrag en de laatste factuur per debiteur.
- [facturen] Facturen > Visma toont alleen de stand, Nu doorsturen en het logboek; de instellingen staan in Beheer > Koppelingen > Visma.

## Changelog
Debiteurenlijst met `invoice_count`, `open_cents` en `last_invoice`; Visma-scherm met `view` status of settings (routes `visma` en `visma-settings`); indexen op de sorteerkolommen van facturen en offertes (migraties 0414 en 0321); offerteadressen worden bij opslaan tegen de BAG gecontroleerd (`SaveQuoteRequest`).
