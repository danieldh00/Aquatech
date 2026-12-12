---
titel: AI-koppeling (MCP-server) in de nieuwe stack
---

## Nieuws
- [beheer] De AI-koppeling (bijvoorbeeld Claude) werkt na de overstap gewoon door: bestaande koppelingen gaan vanzelf mee. Klanten zoeken en aanmaken, artikelen en prijzen opzoeken, openstaande facturen en Excel-rapporten werken meteen; offertes, werkorders, uren en de planner via de AI volgen later.

## Changelog
Nieuwe stack: domein `Mcp` met `POST /api/mcp` (zelfde JSON-RPC-contract en toolnamen als de oude app, ADR 0065), tools `zoek_klant`, `maak_klant`, `klant_details`, `zoek_artikelen`, `prijs_voor_klant`, `status_opvragen`, `openstaande_debiteuren`, `maak_rapport_excel`; tools van golf 4 geven een leesbare melding. Excel-download via SPA-pagina `/app/ai-rapport/<token>` en `GET /api/mcp-download/{token}`. Overzicht `GET /api/admin/ai-connector/tools`. Overname van bestaande koppelingen met `ai-koppeling:import-oud --auto` (alleen hashes), migratie 0091 `oauth_grants.imported_at`. Geen nieuwe dependencies.
