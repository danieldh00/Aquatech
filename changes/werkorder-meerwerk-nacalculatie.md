---
titel: Werkorder uit bestelling, meerwerk en nacalculatie
bump: minor
---

## Nieuws
- [werkorders.inzien] Maak een werkorder vanuit een offerte, een verkooporder of leeg (+ Nieuwe werkorder). Op een bestelling staat de knop Werkorder maken.
- [werkorders.inzien] Meerwerk: voeg op de werkorder of in de mobiele app extra artikelen en uren toe en stuur ze naar kantoor. Na goedkeuring staan ze apart op de factuur.
- [werkorders.inzien] Materiaal registreren en Gereed melden boekt geen voorraad meer af; het materiaal blijft gereserveerd.
- [gegevens.nacalculatie] Nacalculatie: gepland naast werkelijk, met kosten en marge. Pas Definitief maken boekt het werkelijke materiaal af van de voorraad.
- [gegevens.nacalculatie] Nieuw overzicht Resultaat per project, met filters en Excel.

## Changelog
- Werkorder uit offerte, bestelling of leeg; overige kosten en losse materiaalregels met prijs (Melding: TAK-0353). Bestelstatus `werkorder`.
- Meerwerk met goedkeuring (`work_order_extras`), één keer op de factuur (Melding: TAK-0354).
- Nacalculatie (`work_order_costings`) is de enige afboeking van werkordermateriaal (ADR 0170, Melding: TAK-0356).
- Resultaat per project, `GET /api/workorders-results` met xlsx (Melding: TAK-0357).
- Migratie 0656.
