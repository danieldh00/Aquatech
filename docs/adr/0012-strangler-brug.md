# ADR 0012: Brug tussen oud en nieuw: routering per pad, eigen schema, bevriezen per domein

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
**Eén origin.** nginx routeert per pad:

| Pad | Gaat naar |
|---|---|
| `/api/` (behalve `/api/health`), `/sanctum/csrf-cookie`, `/up` | Laravel |
| Omgezette schermpaden onder `/app/` | de SPA |
| Al het andere | de oude Node-app |

De lijst met omgezette schermpaden staat in één nginx-include. De SPA wordt gebouwd met base `/app/`.

**Eén databaseserver.** Laravel krijgt een eigen schema op dezelfde PostgreSQL-server, naast het schema `aquatech` van de oude app.

**Per domein:**
1. Een idempotente import (artisan-opdracht) zet de gegevens over, met een droogloop en tellingen.
2. Daarna leest de oude code het verhuisde domein via alleen-lezen views.

**Bevriezen.** Een domein in omzetting is bevroren in de oude code: een vangrail blokkeert wijzigingen daar. De rest van de oude app wordt gewoon doorontwikkeld. Nieuwe functies in de oude app komen automatisch op de omzetlijst: CI vergelijkt de inventaris.

**Samen verhuizen.** Schrijvers van samenhangende domeinen verhuizen samen, per golf (ADR 0010).

## Reden
Zo is er op elk moment één werkende app voor de gebruiker, heeft elk gegeven één plek waar het geschreven wordt, en kan de omzetting per domein worden uitgerold en teruggedraaid.

## Gevolg
- Een scherm omzetten eindigt met één regel in de nginx-include; terugdraaien is die regel weghalen.
- De oude code schrijft nooit meer naar een verhuisd domein.
- De import moet meer dan één keer kunnen lopen zonder dubbele rijen.
- Stappen per domein: `docs/OMZETTING.md`.
