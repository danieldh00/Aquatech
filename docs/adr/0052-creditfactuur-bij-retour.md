# 0052 Creditfactuur bij een afgeronde webshopretour

Datum: 2026-12-12 · Status: aangenomen

## Context
Een afgeronde retour (ADR 0057) stuurt het event `WebReturnCompleted`; de webshop crediteert zelf niet. De oude app maakte bij het afronden een creditnota tegen de factuur van de bestelling (`verkoop/web-order-invoices.js` `creditReturn`): alleen de goedgekeurde stuks, verzendkosten erbij als een consument (met eerdere retouren samen) alles terugstuurt, en definitief zoals de webshopfacturen. Facturen staan in ADR 0050.

## Besluit
- **Listener** `Invoices\Listeners\CreditCompletedWebReturn` (queue, 5 pogingen) roept `WebReturnCreditor::credit` aan. Afronden van de retour wacht er nooit op.
- **Eén creditnota per retour**: kolom `invoices.web_return_id` (migratie 0411) met unieke index `invoices_web_return_once`. Een gewone uuid-kolom zonder foreign key: `web_returns` komt later in de volgorde van migraties (blok 0480), net als de andere koppelingen in ADR 0050.
- **Regels**: per factuurregel met dezelfde code (de wagencode van de bestelregel) zoveel stuks als goedgekeurd, nooit meer dan na eerdere credits over is. De verzendregel (geen code, omzetgroep `overig`) gaat mee als de klant geen zakelijke klant is en er na deze creditnota geen stuk meer op de factuur staat (herroepingsrecht). Zelfde prijs, btw en weergave (incl./excl.) als de factuur.
- **Gedeelde kern**: `InvoiceLifecycle::creditPart` (zelfde rijslot en grenzen als crediteren in het scherm, met een keuze per regel). Een open concept-credit van de factuur wordt hier niet hergebruikt; dat blijft van het scherm.
- **Definitief** als `web_orders_finalize` aan staat, anders een concept; een volgende ronde maakt een concept dat bleef staan alsnog definitief. Niet op betaald: de terugbetaling loopt apart (ADR 0058). Geen voorraadboeking: de retour boekte al terug, en een credit van een webshopfactuur boekt alleen terug wat die factuur boekte (niets).
- **Geen creditnota** (stil, alleen een logregel) als facturen voor webshopbestellingen uit staan, de retour niet is afgerond, de bestelling geen definitieve factuur heeft of niets van de retour nog op de factuur staat. De beheerder crediteert dan zelf in Facturen.

## Gevolgen
- Geen mail bij de creditnota, net als bij de webshopfactuur in de nieuwe stack; versturen gaat vanuit Facturen.
- Nog niet omgezet: creditnota al bij goedkeuren (oude instelling) en een knop *Creditnota maken* bij de retour (oude route `POST /api/admin/web-returns/:id/credit`); die komen met het retourscherm.
