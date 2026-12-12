# ADR 0070: Offertes in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Golf:** 4

## Besluit
- **Eigen domein `Quotes`** (`backend/app/Domains/Quotes`), tabellen `quotes` en `quote_lines` (migratie 0320, blok 0320-0349). Bedragen in centen, aantallen in honderdsten, percentages in basispunten. API-contract: `docs/omzetting/offertes-api.md`.
- **Eén rekenkern voor offerte en factuur.** `QuoteMath` gebruikt `InvoiceMath` (btw per tarief, korting over de tarieven, afronding per tarief), zodat een factuur uit een offerte op de cent hetzelfde totaal heeft. Totalen komen altijd van de server, nooit uit de browser of de AI.
- **Nummer bij het aanmaken** (`<voorvoegsel><jaar>-0001`, per organisatie, zonder gaten binnen een jaar, zoals de oude app). Verwijderen is zacht: het nummer komt nooit terug. Een offerte met een reactie van de klant is vergrendeld; verwijderen vraagt dan het offertenummer als bevestiging.
- **Btw verlegd alleen via de klant.** Verleggen kan alleen met een klant waarvan VIES het (niet-Nederlandse) btw-nummer geldig noemde; het nummer op de offerte komt altijd van de klant, nooit uit de invoer.
- **Openbare link = SPA-route `/app/offerte`.** Het token staat alleen in het fragment (`#t=`) en gaat als kop `X-Offerte-Token` naar `/api/public/quote`; opgeslagen wordt alleen de SHA-256 (plus het token versleuteld voor de mail). Oude links (`/app/openbaar/offerte.html#t=…`) blijven werken: nginx stuurt het pad naar de SPA, de router zet het om en de hash uit de oude app is overgenomen.
- **Versturen via de queue.** `QuoteMail` (ShouldQueue, na de commit) met de PDF als bijlage; zonder openbaar webadres geen verzending. De PDF tekent kop en voet met `DocumentFrames` (opmaak van de organisatie), met handtekening en bewijs na akkoord.
- **Factuur uit de offerte** via `InvoiceBook::create` met `links` (`quote_id`), geen FK van `invoices.quote_id` (de factuurtabel komt uit een eerder blok). **Aanbetaling**: bij akkoord maakt een luisteraar op `QuoteAccepted` (in de queue) één aanbetalingsfactuur, definitief en per mail; de eindfactuur trekt de aanbetaling per btw-tarief af. Werkorders lezen een offerte alleen via `QuoteWorkOrderSource` (implementatie van `WorkOrders\QuoteSource`, ADR 0080): de geaccepteerde offerte met regels en werkadres, en de eindfactuur als concept (`QuoteInvoicer::finalInvoiceDraft`). `QuoteAccepted` blijft het aanknopingspunt voor een automatische werkorder bij akkoord.
- **Import oude offertes** met `offertes:import-oud --auto` bij de eerste start (stap in `Status\Takeover`, na de facturen). Id's, nummers, regels, reacties en de linkhash blijven gelijk. Het token wordt alleen opnieuw versleuteld als de oude hoofdsleutel het kan openen en de hash klopt; anders blijft de link werken maar kan hij niet opnieuw gemaild worden (opnieuw delen maakt een nieuwe). Bij een beantwoorde offerte blijven de oude totalen staan als die afwijken. De eigenaar is leeg zolang zijn gebruiker hier nog niet bestaat. `quoteProfile` en de offerte-instellingen komen mee als ze hier nog niet staan.
- **AI-koppeling**: `maak_concept_offerte` (zelfde naam, invoer en antwoord als de oude app) maakt via `QuoteDrafts` alleen een concept. Prijzen, btw en eenheden komen uit de artikellijst; arbeid krijgt het uurtarief; twijfel wordt een interne notitie; bij onduidelijkheid geeft de tool `terugvragen` en maakt niets aan.

## Reden
Golf 4 (Daniël 2026-12-12): offertes moeten met alles wat erbij hoort naar de nieuwe stack, zonder dat klanten met een verstuurde link of een gekoppelde AI-app iets merken, en zonder servercommando's bij de overstap.

## Gevolg
- Domein `offertes` staat in `bevroren.json`; de oude schermen en API blijven draaien tot de cutover.
- Nog niet omgezet (later): sjablonen, automatische opvolging, margeweergave, bulk versturen, offerte naar webshopbestelling, reactie via het klantportaal, offerte uit een plan (`plan_omzetten`), online betalen van de aanbetaling.
