---
titel: Creditfactuur bij een afgeronde retour
---

## Nieuws
- [facturen] Rondt u in de nieuwe app een webshopretour af, dan komt er vanzelf een creditfactuur voor de teruggestuurde artikelen. Stuurt een particuliere klant alles terug, dan staan de verzendkosten er ook op.

## Changelog
Nieuwe stack (ADR 0052): listener `CreditCompletedWebReturn` op `WebReturnCompleted` maakt via `WebReturnCreditor` één creditnota per retour (kolom `invoices.web_return_id`, migratie 0411, unieke index) met de goedgekeurde stuks per code en, voor niet-zakelijke klanten die alles terugsturen, de verzendregel; definitief zoals de webshopfacturen. Kern `InvoiceLifecycle::creditPart` (zelfde slot en grenzen als crediteren). Geen nieuwe dependencies.
