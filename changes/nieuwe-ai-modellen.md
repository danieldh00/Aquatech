---
titel: Nieuwste AI-modellen en betere planherkenning
bump: minor
---

## Nieuws
- [beheer] Bij Beheer > Koppelingen > AI-sleutel kun je de nieuwste AI-modellen kiezen. Heb je zelf geen model gekozen, dan gebruikt de app voortaan het nieuwste standaardmodel. Een eigen keuze blijft staan.
- [plannen.bewerken] Automatisch herkennen in de planner werkt met een nieuwe opdracht aan de AI: vlakken in vlakken, legenda's en maten worden beter uitgelegd. Staat er geen maat op de tekening, dan verzint de AI er geen en vraagt de planner erom.

## Changelog
New AI models with prices (also a higher price for long prompts), new defaults for organisations without an own choice, rewritten prompt and
schema of plan recognition (scale may be empty, ratio 1:N is passed on), effort set on every AI call, answers that do not follow the schema are
refused with a readable message, more room for long answers. "Sleutel testen" now tests the chosen model instead of always the default.
Instruction files for Claude (CLAUDE.md, AGENTS.md, skills, agents, working method) rewritten: outdated and double rules removed.
Melding: TAK-0497.
