# Stand 2026-12-12: nacalculatie per werkorder (ADR 0084)

## Wat
- `WorkOrderCosting` (rekenkern in centen), `QuoteSource::forCosting`, routes `/api/workorders/{id}/costing` en `.xlsx` (recht `nacalculatie`).
- Kaart *Nacalculatie* op de werkorder met begroot/werkelijk, kosten, opbrengst, marge, materiaal en waarschuwingen; Excel-knop.
- Werkorderfactuur gebruikt het uurtarief uit Offertes > Instellingen.

## Volgt
- Golf 4 nawerk voor deze thread is hiermee rond. Later: factuur online betalen in het portaal, meldingen, seizoensherinneringen, installatiedossier, marge in de offerte-editor.

## Handwerk voor de eigenaar
Geen.
