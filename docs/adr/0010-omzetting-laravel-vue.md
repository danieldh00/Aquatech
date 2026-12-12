# ADR 0010: Omzetting naar Laravel-API en Vue-SPA, stap voor stap

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12 · **Vervangt:** ADR 0001

## Besluit
AquaTech Hub wordt omgezet naar Laravel 13 (PHP 8.5) als pure JSON-API in `backend/` en een Vue 3-SPA met TypeScript strict in `frontend/`, met `ops/` voor de serverinrichting. De nieuwe code staat in dezelfde repository naast `hub/`. De omzetting gaat stap voor stap (strangler): de oude app blijft draaien en verliest per domein werk aan de nieuwe.

Fases:

| Fase | Inhoud |
|---|---|
| 0 | Fundament: inloggen, 2FA, auditlog, mail, tests, hooks. Komt uit een eerder project met dezelfde stack. |
| 1 | Auth en gebruikers. |
| 2 | Domein voor domein, in vier golven: (1) platform, (2) stamgegevens, (3) verkoop en uitvoering, (4) webshopbestellingen, orderpick, planner en beheer. |
| 3 | Achtergrondtaken, mail en koppelingen. |
| 4 | Cutover, samen met de VPS-verhuizing. |
| 5 | Oude code opruimen. |

Vaste eisen: PostgreSQL (ADR 0002), PHPStan op level max, Pint, en een testdekking van minstens 80% in backend en frontend.

## Reden
- Eén stack over alle projecten van de eigenaar.
- Typecontrole in backend en frontend.
- Een standaard framework in plaats van een eigen bouwwerk.
- Nu is het goedkoopste moment: de webshop is niet live en er is weinig data.

## Risico's
- Een eerdere Vue-poging is op 2026-11-25 teruggedraaid omdat de app er trager van werd (ADR 0001). De bouwregels in ADR 0014 zijn daarop het antwoord.
- De ongeveer 1.860 bestaande tests moeten opnieuw geschreven worden.
- Tijdens de overgang is er dubbel werk: twee stacks, twee sets workflows, en een brug ertussen (ADR 0012).

## Gevolg
- `backend/` en `frontend/` krijgen eigen workflows met padfilters; de workflows van `hub/` blijven. Renovate blijft.
- ADR 0001 is vervangen; de tekst blijft staan.
- De regels uit `CLAUDE.md` blijven gelden voor `hub/`. Voor de nieuwe stack gelden `backend/CLAUDE.md` en `frontend/CLAUDE.md`.
- Uitwerking: ADR 0011 tot en met 0019, `docs/ARCHITECTUUR-NIEUW.md` en `docs/OMZETTING.md`.
