---
titel: Tweede stap overlaten aan Microsoft
---

## Nieuws
- [beheer] Bij Beheer > Koppelingen > Microsoft (inloggen) kun je de tweede stap overlaten aan Microsoft. Wie met Microsoft inlogt, hoeft dan geen code uit de app meer in te vullen. Zet dit alleen aan als Microsoft voor al je accounts een tweede stap verplicht.

## Changelog
- Instelling `microsoftLoginTrustMfa` (standaard uit, alleen Beheerder, ADR 0183): na inloggen met Microsoft geen eigen code, ook als Microsoft geen tweede stap meldt. Een andere tenant zet hem weer uit (Melding: TAK-0576).
- Auditlog toont welke inlogmethoden Microsoft meldde.
