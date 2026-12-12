---
titel: Offertes in de nieuwe stack
---

## Nieuws
- [offertes] Offertes werken na de overstap zoals je gewend bent: maken, versturen per mail, de klant accordeert online en je maakt er met één klik een factuur van. Bestaande offertes en links die klanten al hebben gaan vanzelf mee.
- [offertes] Via de AI-koppeling (bijvoorbeeld Claude) kun je weer een concept-offerte laten maken.

## Changelog
Nieuwe stack: domein `Quotes` (ADR 0070, migratie 0320 `quotes`/`quote_lines`) met `/api/quotes` (lijst, CRUD, voorbeeld, status, kopiëren, archiveren, PDF, delen, mail via de queue, factuur en aanbetalingsfactuur, instellingen, klant- en artikelkeuze) en `/api/public/quote` (token alleen via kop `X-Offerte-Token`). Totalen via `InvoiceMath`. Aanbetalingsfactuur bij akkoord via luisteraar op `QuoteAccepted`. SPA-schermen `/app/offertes`, `/app/offertes/:id`, `/app/offertes/instellingen` en openbare pagina `/app/offerte`. Import oude offertes met `offertes:import-oud --auto` (eerste-start-keten, na facturen). MCP-tool `maak_concept_offerte` via `QuoteDrafts`. Geen nieuwe dependencies.
