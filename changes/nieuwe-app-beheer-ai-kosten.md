---
titel: Nieuwe app: AI-kosten in Beheer
---

## Nieuws
- Beheerders zien weer de AI-kosten per periode, functie, model en gebruiker, met de losse verzoeken en een Excel-export.

## Changelog
- Migratie 0601 `ai_usage`; elk AI-verzoek (plan herkennen, inkoopdocument inlezen) wordt met tokens en kosten vastgelegd (`AiUsageRecorder`, prijzen in `AiModels::PRICES`).
- `GET /api/admin/ai-usage` en `/export` (recht `beheer`), scherm `AiKostenView` onder Beheer > Systeem.
