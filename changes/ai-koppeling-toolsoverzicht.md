---
titel: Overzicht van AI-tools in Beheer
---

## Nieuws
- [beheer] Beheer > Instellingen > AI-koppeling toont nu alle tools die de AI mag gebruiken, met per tool wat hij doet, of hij alleen leest of ook iets aanmaakt, en welk recht nodig is.

## Changelog
`GET /api/admin/ai-connector/tools` (recht `beheer`) geeft `createMcpTools().catalog()`: naam, titel, korte omschrijving, soort (`TOOL_KINDS`: lezen, concept, schrijft), scopes en rechten. Tabel in Beheer onder de AI-koppeling. Een nieuwe tool moet in `TOOL_KINDS` (test bewaakt dat).
