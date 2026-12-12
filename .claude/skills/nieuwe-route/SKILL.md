---
name: nieuwe-route
description: NIEUWE stack (backend/, Laravel JSON-API). Voeg een API-route toe in een domeinmap met auth, tenant, limiet, FormRequest, expliciete velden en tests op 401/403/404/422. Voor hub/ gebruik je /route-toevoegen.
---

# Nieuwe API-route (nieuwe stack)

Alleen voor `backend/` (Laravel). Een route in de bestaande Express-app (`hub/`) gaat via `/route-toevoegen`.

1. Beslisladder: moet het endpoint bestaan, bestaat er al een, kan Laravel het al?
2. Domeinmap: `backend/app/Domains/<Onderwerp>/`. Bestaat die nog niet, maak dan `<onderwerp>-routes.php`
   aan (wordt automatisch geladen door `routes/api.php`).
3. Route: altijd `auth:sanctum` (tenzij bewust openbaar, dan uitleggen in de PR) en een `throttle:`-limiet.
4. Tenant: het model gebruikt `BelongsToTenant`, dus queries blijven binnen de organisatie van de gebruiker.
   Een id uit de URL zoek je altijd binnen de tenant op; een record van een andere organisatie geeft 404.
   Werk nooit om de tenant-scope heen zonder dat in de PR uit te leggen.
5. Invoer: een FormRequest per actie (`<Actie><Onderwerp>Request.php`) die body, query en routeparameters
   valideert. Autorisatie via een Policy, aangeroepen in `authorize()` of de controller.
6. Controller: één kleine invokable controller per actie. Queries met `select([...])` op alleen de benodigde
   kolommen, relaties met `with()` (strict mode vangt N+1 en lazy loading). Geen `SELECT *`.
7. Antwoord: alleen expliciet gekozen velden (API Resource of array), nooit een heel model. Tijden als
   ISO 8601 in UTC; de frontend toont ze in Europe/Amsterdam. Geld in centen (integer).
8. Tests in `backend/tests/Feature/Domains/<Onderwerp>/`: 401 zonder login, 403 zonder recht, 404 bij een
   onbekend id **en bij een id van een andere tenant**, 422 bij foute invoer, en het goede pad.
9. Draai `php artisan test --filter=<Onderwerp>`, `vendor/bin/phpstan analyse` en `vendor/bin/pint --test`.
10. De frontend gebruikt het endpoint via `frontend/src/api/<onderwerp>.ts` met Zod-validatie van het antwoord
    (zie `/nieuw-scherm`).
