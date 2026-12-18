# Architectuur van de nieuwe stack

Doelarchitectuur van de omzetting (ADR 0010). De oude app in `hub/` staat beschreven in `CLAUDE.md`; dit document gaat alleen over `backend/`, `frontend/` en `ops/`. Regels per map: `backend/CLAUDE.md` en `frontend/CLAUDE.md`. Besluiten: `docs/adr/0010` tot en met `0019`.

## Overzicht

```
Browser
  └─ web (nginx)
       ├─ /api/ (behalve /api/health), /sanctum/csrf-cookie, /up  → app (Laravel, php-fpm)
       ├─ app-schermen onder /app/                                  → SPA (frontend/dist)
       ├─ webshop (/, product, categorie, account, kassa)           → Laravel + Inertia SSR (ssr)
       └─ noodschakelaar `@old_shop` (alleen terugval)              → oude Node-app (hub/), zie docs/hub-verwijderen-blokkades.md

queue      verwerkt jobs uit de database-queue (onder andere mail)
scheduler  start geplande taken
PostgreSQL één server: schema `aquatech` (oud) en een eigen schema voor Laravel
```

| Container | Taak |
|---|---|
| web | nginx: levert de SPA en routeert per pad (ADR 0012) |
| app | Laravel onder php-fpm, pure JSON-API |
| queue | queue-worker, database-queue (ADR 0019) |
| scheduler | geplande taken |
| PostgreSQL | dezelfde server als de oude app, eigen schema |

De inrichting van de containers staat in `ops/compose.yaml` (app, queue, scheduler, web, ssr, migrate) en `ops/compose.db.yaml`; de stack is sinds 2026-12-14 live. Wat nog van `hub/` afhangt: `docs/hub-verwijderen-blokkades.md`.

## Backend

Laravel 13 op PHP 8.5. Geen Blade en geen webroutes.

```
backend/
  app/
    Domains/<Onderwerp>/        één map per domein
      <onderwerp>-routes.php    routes van het domein
      ...Controller.php         invokable controller, één per route
      ...Request.php            FormRequest bij invoer
      ...Resource.php           API Resource: alleen gekozen velden
      models, services, policies, Console/
    Models/User.php             standaardplek, Laravel-auth verwacht hem daar
    Support/Tenancy/            Tenant, Tenancy, BelongsToTenant (ADR 0011)
    Providers/
  routes/api.php                laadt alleen de routebestanden van de domeinen
  database/migrations/          NNNN_<omschrijving>.php
  tests/Feature/Domains/<Onderwerp>/
  tests/Feature/Fundament/      conventietests
```

Domeinen in het fundament: `Account` (`/api/me`, overal elders uitloggen), `Auth` (Fortify-acties, 2FA-eis, noodopdrachten), `Audit` (auditlog), `Mail` (Graph-mailer, `mail:test`) en `Status`. Fase 1 voegt `Team` toe (rechten, rollen, gebruikersbeheer, uitnodiging; ADR 0020).

Regels:
- `routes/api.php` laadt elk `app/Domains/*/*-routes.php`; het bestand groeit niet mee met nieuwe functies. Alles krijgt het voorvoegsel `/api`.
- Elke route heeft `auth:sanctum` (tenzij bewust openbaar), een `throttle`-limiet en bij invoer een FormRequest (body, query en padparameters).
- Een antwoord bevat alleen expliciet gekozen velden, nooit een heel model.
- Een domein gebruikt een ander domein alleen via een expliciete service, niet via diens modellen.
- Elk domeinmodel gebruikt `BelongsToTenant`; elke domeintabel heeft `tenant_id` (ADR 0011).
- Geldkernen staan alleen hier, in hele centen als integer (ADR 0016).

### Datamodel
- Id's als uuid, tijden als timestamptz in UTC, geld in centen als integer.
- Migraties zijn positioneel genummerd (`NNNN_...`). Een migratie die op `master` staat wordt niet meer gewijzigd.
- Uitbreiden, dan inkrimpen: eerst toevoegen, de code omzetten, en pas in een latere migratie verwijderen.
- Het auditlog is alleen-toevoegen, afgedwongen met een databasetrigger (ADR 0013).

### Tests
- Tests draaien op PostgreSQL, nooit op SQLite.
- Elke route heeft tests op 401 (niet ingelogd), 403 (geen recht), 404 (bestaat niet of andere organisatie), 422 (ongeldige invoer) en het geslaagde geval.
- Conventietests in `tests/Feature/Fundament/` en `tests/Unit/`: PostgreSQL, uuid en timestamptz (`DatabaseConventionsTest`), `tenant_id` op elke domeintabel (`TenantColumnTest`), migratienummering (`MigrationNumberingTest`).
- PHPStan op level max en Pint moeten schoon zijn. Dekking minstens 80%.

## Frontend

Vue 3, TypeScript strict en Vite. De SPA draait onder `/app/` en staat alleen achter de login (ADR 0014).

```
frontend/
  index.html                schil (kopbalk) die direct in beeld staat
  public/huisstijl.css      kleuren, lettertype en maten (ADR 0015)
  public/app-shell.css      opmaak van de schil
  src/
    api/http.ts             enige plek met fetch: CSRF, cookies, 401 en 403
    api/<onderwerp>.ts      client per domein, elk antwoord met een Zod-schema
    api/errors.ts           ApiError, ApiValidationError, ApiContractError
    session.ts              ingelogde gebruiker
    router/                 routes (lazy) en de guard
    views/                  één scherm per route
    components/             herbruikbare onderdelen
    composables/
  e2e/                      Playwright: e2e, layout en axe
```

Regels:
- Alleen `src/api/http.ts` roept `fetch` aan. Typen komen uit `z.infer` van het Zod-schema, nooit los ernaast.
- Routes zijn standaard privé; een openbaar scherm krijgt `meta: { public: true }`. De guard is gemak, de API dwingt af.
- Componenten gebruiken alleen de variabelen uit `public/huisstijl.css`, nooit een letterlijke kleur.
- De bouwregels voor snelheid uit ADR 0014 gelden voor elk scherm.
- De SPA rekent geen geldtotalen; die komen uit de API. De plannerkern staat wel in de browser (ADR 0016).
- Unit-tests (Vitest) naast de code in `__tests__/`; Playwright op 1440 en 375 px met een gemockte API. `vue-tsc` en ESLint moeten schoon zijn. Dekking minstens 80%.

## Kernbestanden

Alleen de kernthread wijzigt deze (ADR 0018):

- `backend/bootstrap/app.php`, `backend/routes/api.php`, `backend/config/*`, `backend/app/Providers/*`
- `backend/database/migrations/*`
- `frontend/vite.config.ts`, `frontend/src/main.ts`, `frontend/src/router/index.ts`
- `.github/workflows/*`
