---
titel: Claude-werkwijze en hulpmiddelen
---

## Changelog
Claude-configuratie: skills `pariteit-check` en `adr-toevoegen`, subagent `tenancy-reviewer`, stap in `pr-afronden` die voor elke push stil origin/master inmerget en een ontbrekend changes-fragment zelf toevoegt, dubbele skill `claude-automation-recommender` verwijderd. `laravel/boost` als dev-afhankelijkheid van `backend/` (alleen-lezen MCP-hulpmiddelen voor versiegebonden Laravel-documentatie, database-schema en routes; `tinker`, `database-query` en `application-info` geweigerd in `.claude/settings.json`). Geen gedrag van de app verandert.
