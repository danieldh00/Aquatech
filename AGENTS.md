# AGENTS.md — AquaTech Hub

Korte ingang voor AI-agents. Details: `CLAUDE.md` (volledig werkgeheugen per onderdeel), `README.md` (overzicht), `hub/DOCS.md`.
**Eén bron voor de regels:** staat iets in beide, dan geldt `CLAUDE.md`; dit bestand is de snelle kaart.

## Wat is dit
AquaTech Hub: multitenant SaaS voor beregeningsexperts, opgebouwd uit modules (dashboard → modules, o.a. Beregeningsplanner, offertes, werkorders, planning, facturen, artikelen/voorraad/inkoop, klanten, portaal, orderpick, webshop).
Webshop = `/` (hoofdmap), de app = `/app/` (dashboard, modules, `/app/api`). Draait als gewone webserver in Docker (poort 3300), niets hangt van Home Assistant af. UI-teksten, commentaar en docs in het **Nederlands**.

## Kaart van de codebase
| Pad | Inhoud |
|---|---|
| `hub/backend/src/server.js` | Express-app, routes samenstellen, `identify()`, CSP (hoofdbeheerroutes `/api/platform` staan in `platform/platform-routes.js`) |
| `hub/backend/src/<onderwerp>/` | `database/` (db.js, migraties in pgschema.js `PG_MIGRATIONS`), `beveiliging/`, `platform/` (store, instellingen, rollen, mail, nieuws, bewaking, back-ups), `beregening/`, `verkoop/` (offertes, facturen, klanten, Visma), `webshop/`, `uitvoering/` (werkorders, planning, portaal), `artikelen/` (voorraad, inkoop, prijsfactor), `mcp/` (AI-koppeling), `paginas/` (HTML door de server gevuld) |
| `hub/backend/test/` | `node --test`; gedeelde hulp in `test/helpers/` (`http-client.js`, fakes voor Mollie/PDOK/VIES/captcha/Google) |
| `hub/backend/tools/` | `codestyle.js`, `tenant-filter.js`, `release-notes.js`, baselines |
| `hub/frontend/<module>/` | één map per module met eigen `index.html`; gedeeld in `shared/`; moduleregister `dashboard/modules.js`; rechten `shared/roles.js` |
| `deploy/apps01/` | serverscripts (update.sh, systemd-timers, `pve/db-local.sh`, compose-bestanden) |
| `changes/` | releasenotes-fragmenten (zie `changes/README.md`) |
| `.github/workflows/` | `ci.yml`, `version.yml`, `release.yml`, `claude-review.yml` |

Per onderdeel staat een korte `CLAUDE.md` met alleen de regels van die map (`hub/backend/src/{webshop,artikelen,verkoop,uitvoering,beregening,platform,mcp}/` en `hub/frontend/`); lees die van de map waarin je werkt in plaats van het grote root-`CLAUDE.md`.

Nieuwe migratie: alleen toevoegen in `PG_MIGRATIONS` (pgschema.js); migraties zijn positioneel, dus neem het eerstvolgende vrije nummer op `master`. Een nieuwe module: map onder `frontend/`, regel in `modules.js`, laadt `dashboard/modules.js` en daarna `shared/sidebar.js`.

## Commando's
```sh
cd hub/backend && npm install
DATABASE_URL=postgres://… DATA_DIR=/tmp/bp PORT=3300 node src/server.js   # http://localhost:3300/app/ → eerste beheerder
TEST_DATABASE_URL=postgres://… npm test            # node --test tegen PostgreSQL (verplicht; CI: test-postgres)
npm run codestyle                                  # namen + doc-blokken
npm run tenant-filter                              # tenant_id-filter in queries
npm run typecheck                                  # // @ts-check + tsc --noEmit (stapsgewijs; lijst in tools/typecheck-baseline.json)
npm run row-types                                  # src/database/row-types.js opnieuw genereren na een migratie (TEST_DATABASE_URL)
kill $(lsof -ti tcp:3300)                          # testserver stoppen (nooit pkill -f)
cd tests/layout && npm ci && node layout-check.js  # uitlijning van alle schermen op 1440 en 375 px (CI: layout.yml; TEST_DATABASE_URL nodig)
```
Docker is niet beschikbaar in de cloud-sandbox. Er is geen aparte linter; `codestyle`, `tenant-filter` en de typecontrole zijn onderdeel van `npm test`; nieuwe backendbestanden krijgen meteen `// @ts-check` (zie CLAUDE.md, *Typecontrole*).

## Nieuwe stack (omzetting)
AquaTech Hub wordt stap voor stap omgezet van `hub/` (Node/Express) naar een nieuwe stack in dezelfde repo. Plan en regels: `docs/OMZETTING.md`; besluiten: `docs/adr/0010` t/m `0019`.

| Pad | Inhoud |
|---|---|
| `backend/` | Laravel JSON-API, één map per domein in `app/Domains/<Onderwerp>/`; regels in `backend/CLAUDE.md` |
| `frontend/` | Vue 3 + TypeScript SPA (`src/api/`, `src/views/`, `src/components/`, `src/router/`); regels in `frontend/CLAUDE.md` |
| `ops/` | uitrol en servertaken van de nieuwe stack (`ops/servertaken/`) |
| `docs/omzetting/` | `migratienummers.md` (nummerreeks per domein), `bevroren.json` (domeinen die in `hub/` niet meer wijzigen) |
| `docs/stand/` | per PR één standbestand |
| `scripts/omzetting/` | hulpscripts van de omzetting |

Werk je in `hub/` en voeg je een route of tabel toe of haal je er een weg, draai dan `node scripts/omzetting/inventaris.mjs --update` en commit `docs/omzetting/inventaris.json` (CI controleert dit).

```sh
cd backend && php artisan test && vendor/bin/phpstan analyse && vendor/bin/pint --test
cd frontend && npm test && npm run type-check && npm run lint
node --test ".claude/hooks/*.test.mjs" ".claude/hooks/__tests__/*.test.mjs"   # alle vangrail-tests
```

- **Skills per stack**: nieuwe stack = `/nieuwe-migratie`, `/nieuwe-route`, `/nieuw-scherm`, `/servertaak`, `/pr-afronden` en subagent `design`; `hub/` = `/migratie-toevoegen`, `/route-toevoegen`, `/servertaak-toevoegen`, `/pr-voorbereiden`, `/layout-controleren`. De subagents `map`, `callers` en `tests` kennen beide.
- **Extra vangrails** (`.claude/hooks/rules/`, één regel per bestand met test in `.claude/hooks/__tests__/`): `frozen-domain` (een domein in `docs/omzetting/bevroren.json` wijzigt niet meer in `hub/`: bouw het in `backend/`/`frontend/` of stem af), `applied-migrations` (een migratie in `backend/database/migrations/` die op `master` staat wijzigt niet meer), `version-files-new-stack` (geen handmatige versie, tag, release, `VERSION` of `CHANGELOG.md`) en `server-commands` (geen losse servercommando's). `lint-file.mjs` draait na een wijziging ESLint (`frontend/`) of Pint (`backend/`) op dat ene bestand en blokkeert nooit.
- In de nieuwe stack: elke domeintabel heeft `tenant_id` en het model gebruikt `BelongsToTenant`; id's `uuid`, tijden `timestamptz`, geld in centen. De regels "geen Vue" en "gewone script-tags" gelden alleen voor `hub/`.
- `.githooks/pre-push` (weigert een push naar `master`, draait snel ESLint/Pint op gewijzigde bestanden) staat niet vanzelf aan: `git config core.hooksPath .githooks`.

## Werkwijze en PR
- Algemene werkwijze: `docs/WERKWIJZE.md` (projectonafhankelijk); AquaTech-context: `docs/AQUATECH-CONTEXT.md`. **Wie de werkwijze verandert, werkt `docs/WERKWIJZE.md` bij in dezelfde PR** (de kopie in de projectbestanden, `werkwijze/WERKWIJZE.md`, wordt door de coördinator gelijkgehouden).
- Nooit rechtstreeks op `master`. Branch vers vanaf `origin/master` (`feature/<naam>` of `claude/<naam>`), kleine PR's, één onderwerp per PR.
- Volgorde: wijzigen → `npm test` → `changes/<naam>.md` (als `hub/` wijzigt) → `README.md` bijwerken bij features/setup → push → PR → CI groen + verplichte **Claude code review** en **Claude security review** → bevindingen oplossen vóór auto-merge.
- **Versie, `CHANGELOG.md` en `frontend/nieuws/releases.js` nooit zelf aanraken**; `release.yml` doet dat na de merge. Alleen docs/CI zonder effect: PR-label `geen-releasenotes`. Enige uitzondering: een vergeten doelgroep (`for: [...]`) toevoegen aan een bestaand punt in `releases.js` mag in een PR (`audienceOnlyChange`); bestaande doelgroepen, tekst, versies en nieuwe punten blijven geweigerd.
- Geen modelnamen/-ID's in commits, PR's, code of docs. Geen secrets in repo of chat.
- **Vangrails (hooks)**: `.claude/settings.json` + `.claude/hooks/guard.mjs` blokkeren o.a. versie/CHANGELOG/releases.js aanraken, SQLite, Vue, `SELECT *`, CDN, admin-merge, `pkill -f`, werken op `master`, force-push, raw-GitHub-URL zonder SHA, secrets en modelnamen. Een melding van de hook is geen storing: pas je aanpak aan. Regels: `.claude/hooks/rules.mjs`; test: `node --test .claude/hooks/*.test.mjs`. `post-edit.mjs` draait na elke wijziging de codestijlcontrole op dat ene bestand. Vaste procedures staan als skill in `.claude/skills/` (`servertaak-toevoegen`, `migratie-toevoegen`, `pr-voorbereiden`).

## Servertaken (hosttaken)
Moet Daniël na een PR iets op de server doen (een serverscript opnieuw draaien, een unit installeren), geef hem dan **nooit een los commando in de chat**. Voeg een genummerde taak toe:
1. `HOST_TASKS` in `hub/backend/src/platform/host-tasks.js`: nieuwe id `NNN-korte-naam` (volgnummer erachter, een bestaande id verandert nooit), titel, uitleg, `addedAt`.
2. In `deploy/apps01/pve/servertaken.sh`: dezelfde id in `HOST_TASK_IDS` en een functie `hosttask_NNN_korte_naam` (idempotent; haal bestanden op `$TASKS_REF` op via `fetch_task_file`).
3. Klaar: de taak staat in Beheer > Systeem > Updates (afvinklijst, ook in het dashboardblok Openstaande taken) en Daniël voert het ene vaste commando uit (`HOST_COMMAND`, op de PVE-host als root; hij gebruikt `APPS01_SSH=daniel@apps01` + sudo). Gelukte taken worden door de server afgevinkt (`update/status/host-tasks.json`). `test/host-tasks.test.js` bewaakt dat app-lijst en script gelijk blijven.

## Codeconventies
- Beschrijvende namen (geen namen van één letter behalve `i`/`j`/`x`/`y`, geen cryptische afkortingen) en een `/** … */`-blok in het Nederlands bij elke functie; bestand begint met een kopcommentaar. Bewaakt door `test/codestyle.test.js`.
- Backend: geen `SELECT *`/`t.*`, geen N+1, elke query op een tabel met `tenant_id` filtert daarop, parameters altijd via `?`. SQL is PostgreSQL (er is geen andere database).
- Frontend: gewone `<script>`-tags, alle URL's **relatief**, geen CDN (vendor lokaal), kleuren via `--at-*`-variabelen, scripts/CSS met `?v=<versie>`.
- Rechten op de server met `requireRight(recht)`; tests voor elke nieuwe route: andere tenant → 404, ontbrekend recht → 403. Elk openbaar of duur endpoint krijgt een limiet (`createRateLimiter`).
- Tests verplicht, ook voor randgevallen; unit + PostgreSQL.
- UI netjes uitgelijnd op 1440 en 375 px (gedeelde klassen in `shared/layout.css`); controleer via DOM/CSS, geen schermafbeeldingen.
- Exports altijd **Excel (.xlsx)**, nooit CSV tenzij expliciet gevraagd.

## Bedrijfsregels om te onthouden
- **Prijsvolgorde**: prijsfactor artikel > voorkeursleverancier > diepste categorie > standaard, daarna afronding. Zakelijke categoriekorting komt erbovenop; groothandel = hoogste van staffel, klant en categorie (niet opgeteld); particulier nooit categoriekorting. Gebruik `PriceFactor.priceFrom`/`roundPrice`, `priceBusiness`/`priceCart`.
- Voorraad wijzigen alleen via `stock.book`; inkoopontvangst via `purchaseOrders.receive`.
- Elke tenant gebruikt een **eigen AI-sleutel**; nooit een Claude-abonnement of setup-token voor AI in de app.
- De webshop is nog **niet live**: niet laten indexeren (noindex/geen webadres/sitemap) tot go-live. Geen verborgen tekst voor bots (cloaking).
- Een instelling die een extern systeem aanstuurt krijgt `liveOnly: true`. Een nieuw openbaar formulier krijgt een captcha-actie en limiet.
- Nooit tokens of geheimen in logs, audit of frontend.

- **Graphify**: voor zoeken in de code (`graphify def|callers|importers|outline|query`) bouwt de SessionStart-hook `graphify-out/` (niet committen) en wijst `graphify-guard.sh` je bij Grep/Read naar de graph; docs: `graphify section "<kopje>"`; zie `CLAUDE.md`, sectie Graphify.

## Deploy in het kort
`release.yml` bouwt na een merge met fragment het image `ghcr.io/danieldh00/aquatech:<versie>` (+ `:latest`); op de server rolt een timer (`deploy/apps01/update.sh`, ~15 min, met rollback) het uit. Database: eigen PostgreSQL-container naast de app (`deploy/apps01/pve/db-local.sh`), Supabase alleen als terugval. PostgreSQL is de enige database. Scripts voor de beheerder draaien **vanaf de Proxmox-host** (via `pct exec`/`qm guest exec`/ssh naar de gast). Tijdzone Europe/Amsterdam.

## Zuinig werken (vaste werkwijze, besluit Daniël 2026-11-16)
1. **Gerichte opdracht**: lees alleen de genoemde bestanden en hun directe afhankelijkheden; geen brede greps; subagents en parallelle agents mogen op verschillende bestanden (zie punt 8). `CLAUDE.md` is groot: zoek er gericht in (bijv. "Prijsfactor", "Orderpick") in plaats van het hele bestand te lezen.
2. **Reviews kosten per run**: elke PR naar `master` krijgt een volledige Claude code review en security review; er is geen skip voor docs, tests of versie-bumps. Concept-PR's worden niet gereviewd: werk in een **draft-PR** en zet hem pas op *ready for review* als het werk klaar is, zodat de reviews niet bij elke push draaien. Een nieuwe push annuleert een lopende review (`cancel-in-progress`).
3. **Lokaal eerst alleen de geraakte tests** (`node --test test/<bestand>.test.js`), pas daarna pushen naar CI; dat scheelt rondes van push, falen en fixen.
4. **Kleine PR's**: één afgebakend onderdeel per PR; grote items worden opgesplitst.
5. **Na de merge direct stoppen**: geen extra samenvattingen of verificatierondes, tenzij Daniël erom vraagt.
6. **Simpele klussen** (tekst, releasenotes, kleine fixes) mogen op een lichter model.
7. Projectgeheugen compact houden: geen lijsten met afgeronde PR-nummers.
8. **Verkenners voor zoeken en testen** (`.claude/agents/`, model Haiku): breed zoeken in de repo (`map`), aanroepen vinden (`callers`) en tests draaien (`tests`) gaan via deze subagents, zodat de hoofdsessie klein blijft. De hoofdsessie schrijft de code; kwaliteitsoordelen en de uiteindelijke beslissing blijven daar. Gerichte opzoekingen van één bestand doe je gewoon zelf.
