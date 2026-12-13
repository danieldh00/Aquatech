---
titel: Boekhoudexport en Visma gelijk aan de oude app
---

## Nieuws
- [facturen] De Excel-export voor de boekhouding heeft weer vier tabbladen: omzetregels, facturen, totalen per omzetcategorie en debiteuren.
- [facturen] Aanbetalingen boeken weer op de omzetcategorie Overig, zoals in de oude app.

## Changelog
- `InvoiceExport`: werkboek met de vier bladen van de oude export (`Omzetregels`, `Facturen`, `Totalen per categorie`, `Debiteuren`); de nieuwe export had alleen de omzetregels.
- `QuoteInvoicer`: aanbetalingsfactuur en aftrekregel op de eindfactuur in omzetgroep `overig` (oud `invoice-core` `fromQuoteDeposit`/`fromWorkOrder`); nieuw boekte ze op `producten`, dus op een andere grootboekrekening.
- `VismaPayload::invoice`: kortingsfractie per regel is korting / gewoon subtotaal met teken; op een creditfactuur werd hij negatief (oud `visma.js` positief).
- Tests: `tests/Unit/Pariteit/VismaFactuurTest.php`, uitbreiding `QuotesTest` en `InvoicesTest`.
