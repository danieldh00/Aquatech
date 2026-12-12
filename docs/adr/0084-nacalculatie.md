# ADR 0084: Nacalculatie per werkorder

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0080, ADR 0070

## Besluit
- **Rekenkern in PHP** (`WorkOrders\WorkOrderCosting::calculate`, geldkern hoort in de backend, ADR 0016): port van de oude `costing-core.js`, in centen en honderdsten. Begroting = de geaccordeerde offerte (tellende regels, met korting), zonder offerte de werkstappen en het geplande materiaal van de werkorder. Werkelijk = geboekte uren tegen het gemiddelde uurtarief van de urenregels uit de offerte (anders het uurtarief uit Offertes > Instellingen) plus vaste arbeidsposten, en verbruikt materiaal tegen de offerteprijs (anders de verkoopprijs). Kosten = uren × kostprijs per uur + verbruik × inkoopprijs; onbekend telt niet mee en geeft een waarschuwing.
- **Opbrengst**: definitieve en betaalde facturen van de werkorder (creditnota's negatief), plus de aanbetalingsfacturen van de offerte zodra de werkorder zelf een definitieve factuur heeft; daarvoor de offerte (netto), zonder offerte een schatting.
- **Offertes levert de gegevens** via `QuoteSource::forCosting` (zelfde grens als ADR 0080); Werkorders leest de offertetabellen niet.
- **Routes** `GET /api/workorders/{id}/costing` en `…/costing.xlsx` met rechten `werkorders` + `nacalculatie`, limiet 60/min, `no-store`. Omdat er inkoopprijzen in staan sluit de module Nacalculatie ook lezen af (409 `module_off`). Excel komt van de server (`XlsxWriter`), export in het auditlog (`nacalculatie_export`).
- **Uurtarief van de werkorderfactuur**: `WorkOrderInvoicer` leest het uurtarief nu uit `quoting.hourly_rate_cents` (Offertes > Instellingen) in plaats van het oude `quoteProfile.hourlyRate`, zodat factuur en nacalculatie hetzelfde tarief gebruiken. Alleen een ingevuld tarief telt (`QuoteSettings::hourlyRateIfSet`): niet ingevuld = € 0 met een waarschuwing, nooit stil de standaard van de offerte-editor (€ 55).
- **Artikelprijzen** in de nacalculatie via `ArticleDirectory::byCodes` (code in elke schrijfwijze en oude nummers), verkoopprijs daarna per artikel-id.
- **Scherm**: kaart *Nacalculatie* op de werkorder, eigen chunk (`defineAsyncComponent`), alleen met recht en module, niet in de offline kopie.

## Niet in deze stap
Marge in de offerte-editor (oude `/api/quote-costs`): hoort bij Offertes.
