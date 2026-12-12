# backend/CLAUDE.md

Backend van AquaTech Hub in de nieuwe stack (ADR 0010): Laravel 13 (PHP 8.5) als pure JSON-API. Geen Blade, geen webroutes.
Alles onder `/api`, plus `/sanctum/csrf-cookie` en `/up`. De oude app in `hub/` draait ernaast (ADR 0012); voor `hub/` geldt de `CLAUDE.md` in de root.

Architectuur: `docs/ARCHITECTUUR-NIEUW.md`. Hoe een domein verhuist: `docs/OMZETTING.md`.

## Structuur

- `app/Domains/<Onderwerp>/` per domein:
  - `<onderwerp>-routes.php` met de routes (automatisch geladen door `routes/api.php`)
  - invokable controllers, FormRequests, Resources, models, services en policies van dat domein, elk in een klein bestand
- `app/Models/User.php` blijft op de standaardplek (Laravel-auth verwacht hem daar).
- `app/Support/Tenancy/`: `Tenant`, `Tenancy` en de trait `BelongsToTenant`.
- Een domein gebruikt een ander domein alleen via een expliciete service, niet via diens models.

## Regels

- **Tenancy (ADR 0011):** elk domeinmodel gebruikt `BelongsToTenant`, elke domeintabel heeft `tenant_id`.
  Er is precies één organisatie. Een query buiten de modellen om filtert zelf op `tenant_id`.
  `tests/Feature/Fundament/TenantColumnTest.php` bewaakt de kolom.
- Elke route: `auth:sanctum` (tenzij bewust publiek), een `throttle`-limiet, en een FormRequest bij invoer.
- Antwoorden bevatten alleen expliciet gekozen velden (API Resources of arrays), nooit een heel model.
- Tests per route: 401, 403, 404, 422 en het geslaagde geval.
- Datamodel: id's als uuid, tijden als timestamptz in UTC, geld in hele centen als integer (ADR 0016).
- Geldkernen (offerte, factuur, prijzen, korting, btw) staan alleen hier, niet in de frontend (ADR 0016).
- Migraties: nieuw bestand `NNNN_<omschrijving>.php` uit het blok van je domein (geen aparte markerfile).
  `tests/Unit/MigrationNumberingTest.php` bewaakt dit. Nummers worden vooraf per domein uitgedeeld (ADR 0018).
  Een migratie die op `master` staat wordt niet meer gewijzigd; eerst uitbreiden, later pas inkrimpen.
- `tests/Feature/Fundament/DatabaseConventionsTest.php` bewaakt PostgreSQL, uuid en timestamptz.
- Tests draaien op PostgreSQL (`app_test`), nooit SQLite; stel `DB_*` of `DB_URL` in via de omgeving.
- Inloggen en 2FA: Fortify headless onder `/api/auth` (ADR 0013). Het auditlog is alleen-toevoegen.
- Rechten (ADR 0020): de lijst staat in `app/Domains/Team/Rights.php`, rollen zijn rijen in `roles`.
  Een route met een recht krijgt de middleware `right:<sleutel>` (bijv. `right:beheer`); in code `$user->hasRight('<sleutel>')`.
  Bij meerdere gebruikers de rol vooraf laden (`with('role')`). 2FA is verplicht voor wie `beheer` heeft.
  Een ander domein zoekt een rol via `Team\RoleLookup`, niet via het model.
- Tests: `User::factory()->admin()` (beheerder met 2FA), `->withRole('<sleutel>')`, `->disabled()`, `->invited()`.
- Mail gaat via de mailer `graph` en altijd via de queue (ADR 0019). Controle: `php artisan mail:test`.
- PHPStan level max en Pint moeten schoon zijn; dekking minstens 80%.
- Kernbestanden (`bootstrap/app.php`, `routes/api.php`, `config/*`, `app/Providers/*`, migraties) wijzigt alleen de kernthread (ADR 0018).

## Commando's

```sh
composer install && php artisan test
vendor/bin/phpstan analyse && vendor/bin/pint --test
```

In een cloudsessie (Ubuntu 24.04 heeft PHP 8.3) zet `bash scripts/php85-installeren.sh` PHP 8.5 en `vendor/` klaar:
uit archieven in de projectbestanden (`/mnt/project-files/tools/`, ongeveer 20 seconden), anders gebouwd en daarna
bewaard (eerste keer ongeveer 15 minuten). De SessionStart-hook `session-start-nieuw.sh` doet dit vanzelf als de archieven
er zijn. Daarna draaien `php artisan test` en PHPStan lokaal; reken niet meer op een extra CI-ronde.
