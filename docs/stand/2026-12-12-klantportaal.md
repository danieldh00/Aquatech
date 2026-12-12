# Stand 2026-12-12: klantportaal (ADR 0083)

## Wat
- Domein `Portal`: `/api/portal` (overzicht), werkorder met afspraak, stappen, rapport en klantfoto's, afspraak bevestigen, offerte bekijken en akkoord geven (zelfde flow als de openbare link), factuur-PDF.
- Schermen `/app/portaal`, `/app/portaal/werkorders/:id`, `/app/portaal/offertes/:id`; menu *Mijn portaal* (recht `portaal`).
- `QuoteFlow::respond` neemt `via` en `user_id` mee in het bewijs.

## Volgt
- Nacalculatie per werkorder. Later: factuur online betalen, meldingen, seizoensherinneringen, installatiedossier.

## Handwerk voor de eigenaar
Geen.
