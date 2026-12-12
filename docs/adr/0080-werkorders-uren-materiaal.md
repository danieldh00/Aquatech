# ADR 0080: Werkorders, uren en materiaal in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0016 (rekenkernen), ADR 0050 (facturen), ADR 0065 (MCP-server)

## Besluit
- **Domein `WorkOrders`** (migratie 0350): `work_orders` (zelfde nummers `WO-<jaar>-0001`, document met stappen, gepland materiaal, zones en opleverrapport als jsonb in `data`), `work_order_hours` en `work_order_materials`. Hoeveelheden materiaal in honderdsten (`quantity_hundredths`), nooit als kommagetal. Verwijderen zet `deleted_at` (nummer komt nooit terug, terugzetten met recht `planning`).
- **Wijzigen met een revisienummer** (`revision`, int) in plaats van `updated_at`: de seconde-resolutie van een tijdstempel liet twee snelle wijzigingen elkaar overschrijven. Een PUT met een oude revisie geeft 409 `conflict`; het scherm biedt *Opnieuw laden*.
- **Rechten** zoals de oude app: `werkorders` (lijst, wijzigen, eigen uren/materiaal), `planning` (inplannen, uitvoerder kiezen, boeken voor collega's en na Gereed, terugzetten), `uitvoerder` (komt in de keuzelijst), `facturen` voor de factuur. Module `werkorders` zet alles dicht (409 `module_off` bij schrijven).
- **Voorraad via `Stock`**: materiaal met een bekende artikelcode boekt af via `StockLedger::book` (bron `verbruik:<regel>`, idempotent: `stock_booked` onthoudt wat al afging); reserveringen voor open werkorders via `Reservations::replace`. Gereed boekt het restant van het geplande materiaal af als er geen verbruik is geboekt.
- **Factuur uit een werkorder** (`WorkOrderInvoicer`, via `InvoiceBook::create` met `links`): met offerte de offerteregels plus "Meerwerk:" voor extra materiaal; zonder offerte het geboekte materiaal (anders het geplande) tegen de verkoopprijs uit `ArticleDirectory` en de uren per kwartier tegen het uurtarief uit `quoteProfile`. Hoogstens één niet-gecrediteerde factuur per werkorder (advisory lock). Op Gereed maakt de server vanzelf een concept als de module facturen aan staat.
- **Koppeling met offertes via een poort** (`QuoteSource`, standaard `NoQuotes`): de thread Offertes liep tegelijk. Geen FK van `work_orders.quote_id` naar `quotes`; na de merge van de offertes komt een adapter en een listener op `QuoteAccepted` (module `werkorder-automatisch`).
- **Urenstaat** (`Timesheet`): periode tot 400 dagen, bladen Uren, Materiaal en Per medewerker, Excel via de eigen xlsx-schrijver; zonder `planning` alleen de eigen regels. Ook als MCP-rapport `urenstaat`.
- **MCP-tools** terug met hetzelfde contract als `hub/backend/src/mcp/mcp-tools.js`: `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, `status_opvragen` (werkorder), `klant_details` (recente werkorders) en `maak_rapport_excel` (urenstaat). Boeken alleen voor de gebruiker zelf; een gelijke boeking binnen 10 minuten vraagt terug.
- **Overname** met `werkorders:import-oud --auto` (stap `werkorders` in de eerste-start-keten, na klanten en voorraad): id's blijven gelijk (voorraadmutaties, reserveringen en facturen wijzen ernaar); materiaal dat de oude app al afboekte telt als afgeboekt.

## Niet in deze stap
Afspraaklink voor de klant (delen, versturen, openbare pagina), foto's, nacalculatie, *Mijn dag*, offline wachtrij, uitbesteden, zones en sproeiers uit het plan opnieuw afleiden, het agendascherm Planning. Die komen in golf 4 (nawerk).
