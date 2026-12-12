# Stand 2026-12-12: MCP-server (AI-koppeling)

## Wat er staat
- Domein `Mcp` (`backend/app/Domains/Mcp`): `POST /api/mcp` met het contract van de oude app (ADR 0065), tools `zoek_klant`, `maak_klant`, `klant_details`, `zoek_artikelen`, `prijs_voor_klant`, `status_opvragen` (factuur, bestelling), `openstaande_debiteuren`, `maak_rapport_excel` (openstaande facturen, voorraadlijst), overzicht `GET /api/admin/ai-connector/tools` (recht `beheer`).
- Downloadpagina `/app/ai-rapport/<token>` (SPA) met `GET /api/mcp-download/{token}`; pad staat in `spa-routes.conf`.
- Overname bestaande koppelingen: `ai-koppeling:import-oud --auto` in `entrypoint.sh` en `Status\Takeover` (stap "AI-koppelingen", instelling `aiConnectorImport`), migratie 0091 `oauth_grants.imported_at`.
- Omzetlijst: `/mcp`, `/api/mcp-download/:token` en `/api/admin/ai-connector/tools` op `omgezet`.

## Wat nog niet
- Golf 4: `maak_concept_offerte`, `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, `plan_maken`, `plan_details`, `plan_omzetten`; in `status_opvragen` offerte en werkorder; in `klant_details` recente offertes en werkorders; rapport `urenstaat`. Tot dan een leesbare melding.
- nginx-omzetting `/app/mcp` → `/api/mcp` gebeurt bij de cutover (`docs/omzetting/cutover.md`).

## Keuzes van de bouwer
- ADR 0065: zelfde contract, tokens overnemen (alleen hashes), Excel via SPA-pagina wegens `SameSite=Strict`.

## Handwerk voor de eigenaar
- Geen. Na de cutover één vraag in Claude die `zoek_klant` gebruikt.
