# Werkorders, uren en materiaal (2026-12-12)

## Wat
- Domein `backend/app/Domains/WorkOrders` (ADR 0080, migratie 0350): werkorders, uren, materiaalverbruik met voorraad, factuur uit een werkorder, urenstaat met Excel.
- MCP-tools uit `ToolRegistry::WAITING` gehaald: `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, `status_opvragen` werkorder, `klant_details` recente werkorders, rapport `urenstaat`. Wachten nog: `maak_concept_offerte`, `plan_omzetten`, status offerte.
- `werkorders:import-oud --auto` in de eerste-start-keten (`Takeover::STEPS`, `entrypoint.sh`).
- SPA: `/app/werkorders`, `/app/werkorders/:id` (ook `nieuw`), `/app/werkorders/urenstaat`; menugroep Werk.
- Bevroren domein `werkorders` in `hub/`.

## Volgt
- Koppeling offertes (`QuoteSource`-adapter, werkorder bij akkoord) na de merge van de offertes.
- Afspraaklink, foto's, nacalculatie, Mijn dag, offline, agenda Planning (golf 4).

## Handwerk voor de eigenaar
Geen.
