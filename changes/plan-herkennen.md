---
titel: Plan herkennen en tekening indienen in de nieuwe versie
---

## Nieuws
- [plannen] In de nieuwe versie leest de planner een tuintekening ook weer met AI, met de eigen AI-sleutel van de organisatie. Dezelfde tekening een tweede keer kost niets.
- [beheer] Klanten kunnen in de nieuwe versie een tekening indienen zonder account, als je dat aanzet onder Beheer > Modules. Je krijgt een mail en het plan staat klaar ter controle.

## Changelog
Nieuwe stack (ADR 0078): `/api/plan/status|analyze|learned|learn` met de eigen sleutel `anthropicApiKey`, daglimiet `aiDailyLimit`, vaste uitkomst per afbeelding (`plan_recognitions`, migratie 0573) en leren van kleurvakjes. Aanroep van de Messages API via de Laravel-HTTP-client (geen nieuwe dependency), met fallback bij weigering. `api.anthropic.com` in de uitgang; 240 s nginx-timeout alleen voor `/api/plan/analyze`. Tekening indienen zonder account: `/api/public/drawing` en `/api/public/planner-catalog`, contactgegevens apart (`plan_drawing_contacts`, migratie 0574), mail aan het bedrijf, honingpot en plafonds, wissen na 60 dagen.
