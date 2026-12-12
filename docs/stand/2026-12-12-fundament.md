# Stand 2026-12-12: fundament (fase 0)

## Wat er staat
- **Besluiten:** ADR 0010 tot en met 0019, `docs/ARCHITECTUUR-NIEUW.md`, `docs/OMZETTING.md`.
- **Backend** (`backend/`): Laravel 13 als JSON-API met de domeinen `Account`, `Auth`, `Audit`, `Mail` en `Status`.
  - Inloggen met Sanctum en Fortify headless, 2FA met herstelcodes (nu verplicht voor elk account), wachtwoordregels, "Ingelogd blijven" en "Overal elders uitloggen" (ADR 0013).
  - Auditlog, alleen-toevoegen met een databasetrigger.
  - Mail via Microsoft Graph over de database-queue, beveiligingsmail, `mail:test` (ADR 0019).
  - Tenancy: `tenants`, `BelongsToTenant` en de test op `tenant_id` (ADR 0011).
  - Migraties 0001 tot en met 0006; conventietests voor PostgreSQL, uuid, timestamptz en nummering.
- **Frontend** (`frontend/`): Vue 3-SPA met de schermen inloggen, beveiliging en een startscherm; API-client met Zod, router-guard, schil in `index.html`, huisstijl in `public/huisstijl.css`; Vitest en Playwright (e2e, layout, axe).
- **Ops** (`ops/`): containers (nginx, php-fpm, queue-worker, scheduler), nginx met de routering per pad en de include met schermpaden (ADR 0012), servertaken 0001 en 0002 met tests.
- **Workflows** `nieuw-ci`, `nieuw-e2e`, `nieuw-guards`, `nieuw-semgrep` en `nieuw-images`.
- **Hooks en vangrails** voor de nieuwe stack, waaronder de vangrail die een domein in omzetting bevriest (de lijst met bevroren domeinen volgt).

## Wat nog niet
- De inventaris onder `docs/omzetting/` en de CI-vergelijking.
- De lijst met bevroren domeinen en de vooraf uitgedeelde migratienummers per domein.
- Het eigen schema voor Laravel op de productiedatabase, en elke import.
- Rollen en rechten, gebruikersbeheer en de mail "wachtwoord instellen" (fase 1).
- `docs/beveiliging/` voor de nieuwe stack.
- Geen enkel domein van AquaTech is omgezet; in productie verandert niets.

## Handwerk voor de eigenaar
- De fundament-PR mergen: hij bevat workflows en wacht daarom op de eigenaar (ADR 0018).
- Daarna de verplichte controles van de nieuwe stack aan de ruleset toevoegen: pas als de nieuwe workflows op `master` staan, anders blokkeert een controle die nog nooit heeft gedraaid elke PR. Afvinklijst: `docs/GITHUB-INSTELLINGEN-NIEUW.md`.
