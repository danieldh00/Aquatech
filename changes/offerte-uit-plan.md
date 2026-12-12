---
titel: Offerte maken uit een beregeningsplan
---

## Nieuws
- [offertes] In de Beregeningsplanner maakt de knop *Offerte maken van dit plan* weer meteen een concept-offerte: materiaal uit de stuklijst met jullie prijzen, arbeid en voorrijkosten. De offerte opent direct.
- [offertes] Via de AI-koppeling kun je een plan weer laten omzetten naar een concept-offerte of een werkorder.

## Changelog
Nieuwe stack: `POST /api/quotes/from-plan` (recht `offertes` + `plannen`, alleen een goedgekeurd plan dat de gebruiker mag zien) en MCP-tool `plan_omzetten` (offerte of werkorder, zelfde invoer en antwoord als de oude app). Regels via `Quotes\QuoteFromPlan`: de plannerkern (`quoteLinesFromPlan`, omzetting van `QuoteCore.fromPlan` in `frontend/src/planner/kern/quote-from-plan.js`) geeft aantallen en omschrijvingen, de bedragen komen in centen uit PHP (artikelprijs, uurtarief, voorrijkosten). `ToolRegistry::WAITING` vervalt: alle tools van de oude app zijn er. Geen migratie, geen nieuwe dependencies.
