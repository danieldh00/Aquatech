# ADR 0016: Rekenkernen: geld in PHP, planner in TypeScript

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
- **Geldkernen** (offerte, factuur, prijzen, korting, btw) staan alleen in PHP op de server.
- **De plannerkern** (beregening, canvas) staat in TypeScript in de browser.
- De tool "plan maken" van de AI-koppeling vervalt tijdelijk.

Datamodel:
- Geld in hele centen als integer. Sluit aan op ADR 0009.
- Id's als uuid.
- Tijden als timestamptz in UTC, getoond in Europe/Amsterdam.

## Reden
In de oude app draait dezelfde rekenkern in de browser en op de server, omdat beide JavaScript zijn. Met PHP op de server zou dat twee kopieën van de geldregels betekenen; één plek voorkomt centenverschillen. De planner rekent tijdens het tekenen en hoort daarom in de browser. "Plan maken" gebruikt de plannerkern op de server en heeft na de omzetting geen kern meer om aan te roepen.

## Gevolg
- De SPA toont bedragen die de API heeft berekend en rekent zelf geen totalen.
- De afrondings- en verdeelregel uit ADR 0009 wordt in PHP opnieuw gebouwd en getest op dezelfde uitkomsten.
- "Plan maken" komt terug zodra er een besluit is over hoe de server de plannerkern aanroept.
