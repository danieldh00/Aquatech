# Ops: de nieuwe stack (Laravel + Vue achter nginx)

AquaTech Hub wordt stap voor stap omgezet van de Node-app in `hub/` naar een Laravel-API (`backend/`) en een
Vue-SPA (`frontend/`). Deze map bevat de Docker-inrichting en het serverwerk voor die nieuwe stack.

**Stand: live sinds 2026-12-14.** De nieuwe stack draait op apps01 achter de tunnel naar `web`; de oude app blijft als
terugval draaien vanuit `deploy/apps01/` (frozen, zie `docs/hub-verwijderen-blokkades.md`). Updates, back-ups,
herstel en schijfruimte lopen via de servertaken in `ops/servertaken/`.

## Opbouw

```
tunnel ── web (nginx :8080) ─┬─ app (PHP-FPM :9000) ── PostgreSQL, schema `hub`
                             │   queue, scheduler ────┘
                             └─ oude app (Node :3300) ─ PostgreSQL, schema `aquatech`
app, queue, scheduler ── uitgang (nginx, TLS-doorgifte) ── internet: alleen de hosts in egress.conf
```

| Service | Image | Taak |
|---|---|---|
| `web` | `ghcr.io/danieldh00/aquatech-web` | nginx: serveert de SPA en verdeelt de verzoeken (de brug) |
| `app` | `ghcr.io/danieldh00/aquatech-app` | Laravel via PHP-FPM 8.5 |
| `queue` | zelfde image | twee `php artisan queue:work`-workers: `database` (mail en korte taken) en `database_long` (Drive, AI, Visma; TAK-0190); de enige die mail verstuurt |
| `scheduler` | zelfde image | `php artisan schedule:work` |
| `uitgang` | image van `web` | de enige weg naar internet: geeft TLS door naar de hosts in `docker/web/egress.conf` (ADR 0059) |
| `migrate` | zelfde image | draait bij elke start één keer de migraties en stopt |
| `db` | `postgres:17` | alleen bij `DB_MODE=eigen` (lokaal, CI, losse teststack) |

Het bestaande image `ghcr.io/danieldh00/aquatech` is en blijft de oude app.

### De brug (nginx)

Eén adres voor alles. nginx beslist per pad (`docker/web/nginx.conf`):

| Pad | Gaat naar |
|---|---|
| `/api/…` (ook `/api/health`), `/sanctum/csrf-cookie`, `/up` | Laravel |
| `/app/spa-assets/…`, `/app/fonts/…`, `/app/huisstijl.css`, `/app/app-shell.css` | bestanden uit de SPA-build |
| schermpaden uit `docker/web/spa-routes.conf` (sinds de overstap alle schermen van de nieuwe app, ook `/app/`) | `index.html` van de SPA |
| webshoppagina's en -formulieren op `/` | Laravel (eigen locations, ADR 0154) |
| elk ander adres op `/` (onbekend, zonder slash, andere methode) | Laravel `@shop_fallback`: 404-pagina, redirects, `/sw.js` (TAK-0183) |
| `@old_shop` (alleen noodschakelaar uit of voorbeeldweergave, via `X-Accel-Redirect`) | oude storefront; elk verzoek geteld voor Bewaking (`oude-winkel-verkeer`) |
| al het andere onder `/app/…` | oude Node-container, ongewijzigd |

- **Een scherm overzetten** = één regel in `docker/web/spa-routes.conf` (uitleg staat in dat bestand).
  Terugdraaien = de regel weghalen.
- Antwoorden van de oude app krijgen geen extra koppen en worden niet gewijzigd; `Host` en `X-Forwarded-*`
  gaan mee zoals ze binnenkomen.
- SPA-antwoorden krijgen de beveiligingskoppen (CSP, nosniff, `Referrer-Policy: same-origin`: Sanctum herkent een API-aanroep van de SPA alleen aan Referer of Origin) en
  `X-Robots-Tag: noindex` (niet live). Bestanden met een hash in de naam worden een jaar gecachet
  (`immutable`), lettertypes 30 dagen, de twee vaste css-bestanden 5 minuten, `index.html` nooit.
- De SPA moet gebouwd zijn met base `/app/` en assets in `spa-assets/`; de bouw van het web-image stopt anders.

### De edge (`hub-edge`, ADR 0155)

De tunnel wijst naar `hub-edge` (alias `hub-web`, :8080), niet rechtstreeks naar `web`. De edge is een kleine nginx die
`web` (alias `hub-origin`) doorstuurt en die een update nooit herstart. Is `web` er even niet, dan krijgt de bezoeker een
onderhoudspagina met status 503 (`Retry-After`, `noindex`, niet gecachet) en API-aanroepen dezelfde 503 als JSON, in
plaats van Cloudflare's 502. Config: `docker/edge/` (via compose `configs`). Een wijziging daar herstart de edge bij de
volgende update even: houd die bestanden stabiel.

### Database

Dezelfde PostgreSQL-server en database als de oude app, maar een **eigen schema** voor Laravel (`hub`,
instelbaar met `DB_SCHEMA`) naast het bestaande schema `aquatech`. Twee rollen (`docker/db/10-roles.sh`):

| Rol | Mag | Gebruikt door |
|---|---|---|
| `app_migrate` | eigenaar van schema `hub`, migraties (DDL) | alleen `migrate` |
| `app` | alleen rijen lezen en schrijven in `hub` (geen DDL) | `app`, `queue`, `scheduler` |

Geen van beide kan bij het schema `aquatech`. De service `migrate` weigert te draaien als Laravel niet op
het schema uit `DB_SCHEMA` staat, zodat er nooit iets in `public` of in het schema van de oude app belandt.

Twee standen, gekozen met `DB_MODE` in de `.env` van de stack:

| `DB_MODE` | Compose-bestanden | Wanneer |
|---|---|---|
| `eigen` | `compose.yaml` + `compose.db.yaml` | lokaal, CI-rooktest, losse teststack: eigen `postgres:17`, rollen en schema bij de eerste start |
| `bestaand` | `compose.yaml` + `compose.naast-oud.yaml` | naast de oude app: bestaande PostgreSQL (`DB_HOST`, `DB_NETWORK`) en het netwerk van de oude app (`OLD_APP_NETWORK`) |

Er worden nergens poorten op de host opengezet.

### Straks: `web` vóór de oude app

Nu wijst de tunnel naar de oude container. Bij de overstap (nog niet, zie *Nog niet*):

1. De stack draait met `DB_MODE=bestaand`; `web` hangt dan in het Docker-netwerk van de oude app en is daar
   bereikbaar als `hub-web:8080`. Het stuurt alles wat niet is omgezet door naar `OLD_APP_UPSTREAM`
   (standaard `aquatech:3300`).
2. De tunnel krijgt als doel `http://hub-web:8080` in plaats van de oude container. Meer verandert er niet:
   de oude app, haar compose en haar updatescript blijven zoals ze zijn.
3. Terug = de tunnel weer naar de oude container laten wijzen.

Let op bij gedeelde Docker-netwerken: elke servicenaam is daar ook een alias. De nieuwe stack heet daarom
`hub-test`/`hub-prod` en gebruikt nooit de namen `aquatech` of `postgres`.

## Lokaal bouwen en rooktesten

Vanuit de root van de repo (Docker nodig):

```sh
docker build -f ops/docker/app/Dockerfile -t aquatech-app:lokaal .
docker build -f ops/docker/web/Dockerfile -t aquatech-web:lokaal .
ops/smoke-test.sh aquatech-app:lokaal aquatech-web:lokaal
```

De rooktest start de hele stack met wegwerpgeheimen, een eigen database en een nep-oude-app, en controleert:
`/up` en `/api/status` via nginx en PHP-FPM; dat de SPA-paden de SPA geven; dat `/app/…` en `/` (schakelaar uit)
ongewijzigd bij de oude-app-upstream aankomen en elk ander winkeladres en `/api/health` door Laravel beantwoord worden; de beveiligings- en cachekoppen; de databaserollen
en dat alle tabellen in schema `hub` staan. Daarna ruimt hij alles op.

Servertaken testen (geen Docker nodig, nagebootste `docker` en `git`):

```sh
bash ops/servertaken/tests/0001.test.sh
bash ops/servertaken/tests/0002.test.sh
bash ops/servertaken/tests/0003.test.sh
bash ops/servertaken/tests/0004.test.sh
bash ops/servertaken/tests/0005.test.sh
bash ops/servertaken/tests/0006.test.sh
bash ops/servertaken/tests/0007.test.sh
bash ops/servertaken/tests/0008.test.sh
bash ops/servertaken/tests/0009.test.sh
bash ops/servertaken/tests/0010.test.sh
bash ops/servertaken/tests/lib-images.test.sh
```

## Servertaken

Serverwerk is nooit een los commando. Elke handeling is een genummerd, idempotent script in `servertaken/`,
dat de beheerder draait vanaf een vaste commit-SHA.

| Taak | Doel |
|---|---|
| `0001-stack-aanmaken.sh <stack> <sha>` | mappen, repo op de commit, geheimen en `.env`. Vraagt niets; weigert zonder de vereiste omgevingsvariabelen. Opnieuw draaien met een nieuwe SHA zet alleen de repo (compose, servertaken) op die commit. |
| `0002-stack-bijwerken.sh <stack> [--force\|--controleren]` | nieuwste images van het kanaal ophalen, migreren, herstarten, gezondheid controleren; bij falen terug naar de vorige images. Een gestopte `hub-proef` blijft uit. Productie (`DB_MODE=bestaand`, TAK-0187): bij een nieuw app-image eerst een back-up (of de dump van het afgelopen uur) en een migratie-proefdraai op een wegwerpkopie (intern netwerk, `php artisan migrate` van het nieuwe image, max 600 s); mislukt dat, dan stopt de update vóór er iets verandert en meldt Beheer > Systeem > Updates de reden. `MIGRATION_DRYRUN=off` in `.env` slaat alleen de proefdraai over. |
| `0003-proef-verversen.sh hub-proef [--installeren\|--aanvraag]` | alleen de proefomgeving (ADR 0095): verse kopie van de productiedatabase (alleen lezen), koppelingsgeheimen en sessies eruit, geheugen controleren, stack opnieuw starten zodat de overname opnieuw draait, inlogkoppelingen afdrukken. `--installeren` zet de systemd-units (knop in de oude app + bijwerk-timer) en ververst één keer. |

| `0004-overstap.sh hub-prod [--terugval]` | overstap op dezelfde server (ADR 0095, `docs/omzetting/cutover.md`): back-up, proef stoppen, rollen + schema `hub` op de bestaande server, leesrecht op het oude schema voor de overname, images + overname, oude webshop op de nieuwe API. `--terugval` draait de oude-app-kant terug. |
| `0005-back-ups-zichtbaar.sh hub-prod [--installeren]` | serverback-ups zichtbaar in de nieuwe app (ADR 0114): spiegelt (als hard links: geen tweede kopie op schijf) de versleutelde dumps van `pg-backup.sh` naar `/opt/aquatech-hub/hub-prod/backups` (root:82, 0750/0640), die app, queue en scheduler alleen-lezen als `/backups` mounten (`compose.naast-oud.yaml`, `BACKUP_HOST_DIR`). `--installeren` zet de units (na elke geslaagde back-up + elk uur). Controle: Beheer > Systeem > Back-ups toont de dumps. |
| `0006-updaten-vanuit-de-app.sh <hub-proef\|hub-prod> [--installeren\|--aanvraag\|--timer]` | updaten vanuit de app (ADR 0147): `update/status/` (host schrijft `status.json`, `run.json`) en `update/request/` (app schrijft `request.json`, `policy.json`). `--installeren` zet de mappen, een pad-unit (knoppen Nu controleren / Nu updaten) en de kwartiertimer die het schakelaartje en het uitrolvenster respecteert (vervangt de timer van 0003) en draait meteen één keer. `0002 --controleren` kijkt alleen en schrijft de status. Controle: Beheer > Systeem > Updates. |
| `0007-hersteltest-back-up.sh hub-prod [--installeren]` | wekelijkse hersteltest van de back-up (TAK-0059, ADR 0114): zet de nieuwste `hub-*.dump.enc` terug in een wegwerp-postgres zonder netwerk, vergelijkt tabellen, migraties en rijtellingen met productie, start een wegwerp-app (`php artisan migrate:status`) en schrijft `/opt/aquatech-hub/hub-prod/backups/hersteltest.json` (alleen-lezen in de app). `--installeren` zet de zondagtimer (03:30) en draait één keer. Controle: Beheer > Systeem > Back-ups toont de uitslag; Bewaking waarschuwt bij mislukt, waarschuwing of ouder dan 9 dagen. |
| `0008-schijfgebruik.sh <stack> [--opruimen\|--installeren]` | schijfgebruik in kaart brengen: Docker, `/opt/aquatech-hub`, de oude app (back-ups, WAL, pgdata), logs. Schrijft `backups/schijf.json` (alleen-lezen in de app: Beheer > Systeem > Back-ups, kaart *Schijfruimte van de server*). `--installeren` zet de dagelijkse timer (06:15). `--opruimen` haalt alleen ongebruikte hub-images (niet huidig/vorig/`prev-`) en journal boven 200M weg; geen host-brede prune, nooit back-ups, WAL, databases of de oude app. |
| `0009-back-ups-beheren.sh hub-prod [--installeren\|--aanvraag\|--timer\|--diagnose\|--noodherstel <bestand>]` | back-upschema, Nu back-up maken, volledig en per record terugzetten vanuit de app (ADR 0156). Slaat een back-up over (*overgeslagen*) als de schijf te vol zou raken (TAK-0186). `--noodherstel <bestand>` zet op een herbouwde server een opgehaalde dump terug in de eigen database (`docs/noodherstel-nieuwe-stack.md`, TAK-0187). |
| `0010-schijfruimte-vrijmaken.sh hub-prod [--uitvoeren\|--installeren]` | schijfruimte vrijmaken met een vaste bewaartermijn (TAK-0186), doel minstens 30% vrij. Bewaart altijd: de nieuwste 7 nachtelijke dumps van de nieuwe stack, de nieuwste 3 dumps en 3 app-back-ups van de oude app (terugval), de nieuwste basisback-up van de oude app met de WAL vanaf zijn begin; de fysieke ketens (0009), hoofdsleutel, geheimen en pgdata nooit. Verder alleen ongebruikte hub-images, geen host-brede prune. Zonder optie een proefdraai (lijst + verwachte vrije ruimte); `--uitvoeren` ruimt op en ververst `schijf.json`; `--installeren` zet een dagelijkse timer (05:45). Back-ups (0009) en de hersteltest (0007) slaan zichzelf over (*overgeslagen*, Bewaking waarschuwt) als de schijf te vol zou raken. |
| `0011-github-toegang.sh [--wizard\|--installeren\|--vervangen\|--status]` | read-only tokens for the private repository (ADR 0159): netrc for curl, git credential helper, `docker login ghcr.io`. `--wizard` asks for both tokens once and installs them on the Proxmox host and (over ssh) on apps01; without it run once per machine from your own checkout (needs no stack). Check: `--status` on both. Tests: `tests/0011.test.sh`. |
| `0012-runner-vm.sh [--wizard\|--aanmaken\|--opruimen\|--status]` | CI runner VM on the Proxmox host (ADR 0159), label `aquatech`; `--wizard` does it all interactively (prompts, prerequisites, create, wait, `--opruimen`, `--status`); otherwise needs `RUNNER_TOKEN` and `/etc/aquatech/runner-vm.env`. Then set the repository variable `RUNS_ON` to `["self-hosted","aquatech"]`. Tests: `tests/0012.test.sh`. |

`<stack>` is `hub-test` (volgt `master`), `hub-prod` (volgt releases, tag `stable`) of `hub-proef` (volgt `master`, eigen database met een kopie van productie, `DB_MODE=proef`, `compose.proef.yaml`).

Mappen op de server:

```
/opt/aquatech-hub/<stack>/
├─ repo/            checkout van deze repo op een vaste commit
├─ .env             stack-instellingen (0600), geschreven door 0001 uit ops/stack.env.example
├─ images.env       vastgezette image-digests (schrijft 0002)
├─ images.prev.env  vorige digests, voor terugrollen
└─ secrets/         0700; bestanden 0444: app_key, db_migrate_password, db_app_password,
                    graph_client_secret (mag leeg), db_superuser_password (alleen DB_MODE=eigen)
```

### Afvinklijst (pas uitvoeren als de overstap is afgesproken)

`<sha>` is de volledige commit op `master` die je wilt draaien; `<host>` de hostnaam van de stack.

Losse teststack met eigen database (raakt de oude app niet):

- [ ] De images `aquatech-app` en `aquatech-web` staan in GHCR en de server mag ze ophalen.
- [ ] `sudo git clone https://github.com/danieldh00/Aquatech.git /tmp/hub && sudo git -C /tmp/hub checkout <sha>`
- [ ] `sudo APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=eigen /tmp/hub/ops/servertaken/0001-stack-aanmaken.sh hub-test <sha>`
- [ ] `sudo /opt/aquatech-hub/hub-test/repo/ops/servertaken/0002-stack-bijwerken.sh hub-test`
- [ ] Controle: `sudo docker compose -p hub-test ps` toont `app`, `queue`, `scheduler`, `uitgang` en `web` als *healthy*.

Naast de oude app (bij de overstap; eerst de rollen en het schema op de bestaande server, zie *Nog niet*):

- [ ] `sudo APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=bestaand DB_HOST=<postgres-service> DB_NETWORK=<netwerk> OLD_APP_NETWORK=<netwerk> /tmp/hub/ops/servertaken/0001-stack-aanmaken.sh hub-prod <sha>`
- [ ] `sudo /opt/aquatech-hub/hub-prod/repo/ops/servertaken/0002-stack-bijwerken.sh hub-prod`
- [ ] Tunnel omzetten naar `http://hub-web:8080` (zie *Straks*).

Proefomgeving naast de oude app (ADR 0095; draait via oude servertaak `025`, dus het vaste servertaken-commando):

- [ ] Workflow-PR met GHCR-push van `aquatech-app` en `aquatech-web` gemerged; packages leesbaar voor de server.
- [ ] Cloudflare: public hostname `aquatech-proef.<domein>` naar `http://hub-proef-web:8080`, met een Access-regel.
- [ ] Vaste servertaken-commando draaien; taak `025` maakt `hub-proef` en ververst één keer.
- [ ] Inloggen met de afgedrukte wachtwoordlink. Verversen daarna met de knop in Beheer > Systeem > Updates.

Een wijziging in `ops/` doorvoeren: `0001` opnieuw met de nieuwe SHA, daarna `0002 <stack> --force`.

## Nog niet

Bewust buiten fase 0 gehouden; komt terug bij de overstap / VPS-verhuizing, elk als eigen servertaak:

- **Back-ups, hersteltest en gezondheidscontrole** van de nieuwe stack. De bestaande productie regelt nu de
  back-ups van de hele database (dus ook van schema `hub` zodra dat op dezelfde server staat); de nieuwe app
  toont ze alleen-lezen en kopieert ze naar Google Drive (servertaak 0005, ADR 0114/0115).
- **Rollen en schema op de bestaande PostgreSQL-server** aanmaken: `docker/db/10-roles.sh` is daarvoor al
  herhaalbaar en laat de bestaande database en haar rechten met rust, maar de servertaak die het daar draait
  (met de wachtwoorden uit `secrets/`) is er nog niet.
- **Automatisch bijwerken** (timer) en het omzetten van de tunnel naar `web`.
- **Images bouwen en de rooktest in CI** (workflow buiten deze map).
- **Mail aanzetten** (`MAIL_MAILER=graph` met een app-registratie); tot dan gaat mail naar de containerlog.
- Controleren of de oude app het echte klantadres nog goed ziet als nginx ervoor staat (`TRUSTED_PROXIES`
  van de oude app; nginx geeft `CF-Connecting-IP` en `X-Forwarded-For` door).
