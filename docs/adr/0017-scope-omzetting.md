# ADR 0017: Wat wel en niet meegaat in de omzetting

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit

| Onderdeel | Besluit |
|---|---|
| WooCommerce-synchronisatie | Niet mee. De producten staan al in de database; de gegevens gaan mee. |
| Terugzetten per record uit een back-up | Niet mee. Back-ups worden serverback-ups met een kopie naar Google Drive. |
| Gast per browser en toegangscode | Niet mee (ADR 0013). |
| Hoofdbeheer, testomgevingen, Uitbesteden | Niet mee (ADR 0011). |
| WordPress-orderhistorie | Alleen de gegevens. |
| Offline/PWA | Mee, laat in het plan. |
| AI-rondes voor artikelen | Mee, laat in het plan. De gegevens gaan direct mee. |
| AI-koppeling (MCP) | Mee, per domein. De OAuth-inlog voor de koppeling al in golf 1. |
| Plan herkennen | Mee, samen met de planner. |

Alles wat hier niet staat gaat mee met zijn domein (ADR 0010).

## Reden
Wat tijdelijk was (WooCommerce, ADR 0006), alleen bij multitenancy hoort of zelden wordt gebruikt, kost bij een omzetting evenveel als de rest en levert het minste op.

## Gevolg
- De inventaris onder `docs/omzetting/` volgt deze lijst; een onderdeel dat niet meegaat staat daar met dit besluit als reden.
- Wat niet meegaat blijft in de oude app werken tot de cutover.
