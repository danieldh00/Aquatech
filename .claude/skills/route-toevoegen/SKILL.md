---
name: route-toevoegen
description: Een nieuwe API-route toevoegen (rechten, tenantfilter, limiet, captcha, db.async, tests, offline).
---

# API-route toevoegen

Loop dit af voordat je de PR maakt (details in CLAUDE.md, secties *Checklist voor elke nieuwe feature* en *Beveiliging*).

1. **Hoort het hier?** Zoek eerst een bestaande route of helper (beslisladder). Een route hoort in de map van zijn onderwerp onder `hub/backend/src/` (nieuw bestand in kebab-case, met kopcommentaar, `// @ts-check` en commentaarblok per functie).
2. **Rechten**: `requireRight(recht)` op de server (recht in `frontend/shared/roles.js`); de frontend verbergt alleen. Een klant ziet alleen eigen gegevens (`customer_id`), nooit interne velden.
3. **Tenant**: elke query filtert op `tenant_id = req.tenantId`; id's uit de URL altijd samen met de tenant opzoeken. `node tools/tenant-filter.js` mag niet falen (uitzondering alleen met reden).
4. **Queries**: geen `SELECT *`, geen query per regel, nieuwe `WHERE`/`ORDER BY` op een groeiende tabel krijgt een index (migratie: skill `migratie-toevoegen`). Zware leesroute = `db.async` en meten met `tools/load-measure.js`. Een lijst die kan groeien pagineert (`limit`/`offset`, antwoord met `total`).
5. **Invoer**: server-side saneren, parameters via `?`, eigen `express.json({ limit })` voor body-routes, `Sec-Fetch-Site`-controle niet omzeilen. Id's zijn uuid (`crypto.randomUUID()`).
6. **Openbaar of duur?** Limiet per bezoeker met `createRateLimiter` + `clientKey(req)`; openbaar formulier: captchaactie in `ACTIONS` en `captchaGate` na de limiet en vóór het werk. Uitgaande verbinding naar een door een tenant ingevulde host: `netguard.publicAddress`.
7. **Fouten**: eigen foutantwoord na `catch` met `withCause(res, error)`; nooit `error.message` van een interne fout in `message`.
8. **Instelling of module**: een niet-essentiële functie krijgt een schakelaar (zie CLAUDE.md, sectie *Modules aan/uit met onderdelen*); een instelling die een extern systeem aanstuurt is `liveOnly`; een geheim is `type: 'secret'`.
9. **Offline** (alleen als de route offline moet werken): `CACHEABLE`/`QUEUEABLE` in `offline-core.js`, `Idempotency-Key`.
10. **Tests** (PostgreSQL, `TEST_DATABASE_URL`): andere tenant geeft 404, ontbrekend recht geeft 403, ongeldige invoer geeft 400; gedeelde hulp uit `test/helpers/`. Breid `test/queries.test.js` uit voor een nieuwe route. Testdata: `platform/test-data.js` als er een tabel of status bij komt.
11. `npm run typecheck`, `npm run codestyle`, dan alleen de geraakte tests (`node --test test/<naam>.test.js`). Daarna skill `pr-voorbereiden`.
