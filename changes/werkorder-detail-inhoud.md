---
titel: Werkorder-scherm: werkstappen en materialen bewerkbaar per fase
---

## Nieuws
- [werkorders] Op het werkorderscherm staan de werkstappen per fase (voorbereiding, uitvoering, oplevering) met toelichting, geplande en werkelijke uren, en de materialen als afvinklijst met aantal en eenheid. Stappen en materialen kun je toevoegen en weghalen. Een blok Voorraad toont per artikel gepland, afgeboekt, gereserveerd en op voorraad, met Afboeken en Retour.

## Changelog
- Frontend: werkstappen en gepland materiaal zijn bewerkbaar en worden met Opslaan (of bij afvinken) in `data` bewaard.
- Nieuw: `GET /api/workorders/{id}/stock` (recht werkorders).
