---
titel: Facturen in de nieuwe app
---

## Nieuws
- [facturen] Facturen maken, definitief maken, crediteren, als betaald markeren, als PDF bekijken en mailen kan nu ook in de nieuwe app.
- [facturen] Een betaalde webshopbestelling krijgt in de nieuwe app vanzelf een factuur.

## Changelog
Nieuwe stack, domein Facturen (ADR 0050): tabellen `invoices` en `invoice_lines` (migratie 0410), nummering zonder gaten per voorvoegsel en jaar (advisory lock), rekenkern `InvoiceMath` (centen, korting verdeeld over omzetcategorieën, btw per tarief, prijzen incl. btw voor webshopfacturen, btw verlegd alleen met een door VIES goedgekeurd buitenlands nummer), crediteren met grens per bedrag en aantal, voorraadboeking bij losse verkoop, PDF via de gedeelde schrijver (`App\Support\Pdf`) met kop en voet uit `DocumentFrames`, mail via de queue, Excel-export voor de boekhouding, instelling `invoicing`, bedrijfsgegevens in `quoteProfile`. Listener op `WebOrderPaid` maakt de factuur van een betaalde webshopbestelling. Import `facturen:import-oud --dry-run`, en vanzelf bij de eerste start (`--auto`, na de klanten). Schermen Facturen, Factuur en Factuurinstellingen in de SPA. Geen nieuwe dependencies.
