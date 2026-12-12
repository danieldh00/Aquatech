# Webshop: restpunten vóór de overstap, deel 1 (2026-12-12)

## Wat
- `Idempotency-Key` bij `POST /api/shop/orders` (migratie 0476), afrekenformulier van de shop stuurt hem mee (ADR 0080).
- Bestelhistorie gepagineerd in de API (`page`, `per_page`, `meta`); de shop vraagt per pagina.
- Retourmails (`ReturnMails`, `ReturnStatusMail`) bij aanvraag, besluit en afronden.
- SPA: `/app/retouren`, `/app/retouren/:id`, blok Terugbetalingen + knop Terugbetalen bij een bestelling.
- Import oude bestellingen: reserveringen van overgeslagen bestellingen vrij, waarschuwing in de uitvoer, test op niet-uuid klant-id.

## Keuzes van de bouwer
In ADR 0080. Geen filter op bestelling in de retourlijst (de bestelling toont terugbetalingen, geen retouren).

## Handwerk voor de eigenaar
Geen. Retouradres en meldadres komen uit het bedrijfsprofiel (Beheer > Instellingen).
