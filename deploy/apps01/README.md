# Deploy: apps01 (Proxmox-VM)

Productie draait op de VM `apps01` (Debian 13, Docker) in `/opt/apps/aquatech`:

| Pad | Inhoud |
|---|---|
| `compose.yml` | kopie van `deploy/apps01/compose.yml` |
| `update.sh` | kopie van `deploy/apps01/update.sh` |
| `.env` | `AQUATECH_TAG`, `TZ`, `TUNNEL_TOKEN`, `COMPOSE_PROFILES=tunnel` (niet in git) |
| `data/` | `/data` van de container (sessiesleutel, hoofdsleutel, back-ups) |
| `secrets/master-key` | hoofdsleutel (uid 1000, mode 400; kopie in wachtwoordkluis) |
| `secrets/database-url` | terugvaloptie: verbindings-URL van Supabase met wachtwoord (uid 1000, mode 400); productie gebruikt `database-url-local` |
| `compose.localdb.yml` | alleen met eigen PostgreSQL: de database-container naast de app (`.env`: `COMPOSE_FILE=compose.yml:compose.localdb.yml`) |
| `pgdata/` | alleen met eigen PostgreSQL: de databasebestanden (root/uid 999) |
| `secrets/database-url-local` | alleen met eigen PostgreSQL: verbindings-URL van de app naar de eigen database (uid 1000, mode 400) |
| `secrets/postgres-password` | alleen met eigen PostgreSQL: wachtwoord van de databasebeheerder (root, mode 400; de app gebruikt dit niet) |
| `pg-backup.sh`, `backups/postgres/` | alleen met eigen PostgreSQL: dagelijkse versleutelde back-ups (zie hieronder) |
| `update/status/` | root, in de container alleen-lezen: `status.json`, `run.json`, `releases.json`, `maintenance.json` (zie `update.sh`) |
| `update/request/` | uid 1000, mode 700: hier zet de app `request.json` (Nu updaten) en `policy.json` (automatisch aan/uit) |

## CI/CD

1. Merge naar `master` met een versie-bump in `hub/`.
2. `.github/workflows/release.yml`: tests → image bouwen → smoketest →
   push naar `ghcr.io/danieldh00/aquatech:<versie>` en `:latest`.
3. Op de VM draait `aquatech-update.timer` elke 15 minuten `update.sh`:
   nieuwere versie op `:latest` → back-up (`backup.js create` naar
   `data/backups`) → container vervangen →
   wachten op healthy, anders automatisch terug naar de vorige versie.

   Staat *Automatisch bijwerken* in Beheer uit, dan kijkt de timer alleen (en meldt de versie aan de app).
4. **Nu updaten** in Beheer → Systeem → Updates: de app zet `update/request/request.json` neer;
   `aquatech-update.path` start `update.sh` meteen. Die controleert dat de gevraagde versie precies de versie op
   `:latest` is, zet de onderhoudsmodus aan (`update/status/maintenance.json`: de app weigert schrijfverzoeken),
   wacht 10 s, maakt een back-up, wisselt de container en wacht op healthy én de nieuwe versie op `/api/health`.
   Daarna gaat de onderhoudsmodus uit; mislukt het, dan terug naar de vorige versie. De stand staat in
   `update/status/run.json` en komt in het auditlog.

### Updaten vanuit de app inrichten (eenmalig)

Nodig zodra de versie met Beheer → Systeem → Updates draait (de timer installeert die zelf). Vanaf de Proxmox-host:

```sh
ssh -t root@apps01 'curl -fsSL https://raw.githubusercontent.com/danieldh00/Aquatech/master/deploy/apps01/setup-app-update.sh -o /tmp/aquatech-app-update.sh && bash /tmp/aquatech-app-update.sh'
```

Het script haalt `update.sh`, `compose.yml` en `systemd/aquatech-update.{path,service,timer}` uit master (oude
bestanden blijven als `*.bak-<datum>`, het verschil wordt getoond), maakt `update/status` en `update/request`,
zet `aquatech-update.path` aan en maakt de container opnieuw met de twee mappen (lukt dat niet, dan terug naar de
oude `compose.yml`). Controle: `systemctl status aquatech-update.path` en in Beheer → Systeem → Updates staat de
versie. Handmatig hetzelfde: zie de stappen in `setup-app-update.sh`.

Ontwerp en beveiliging: de app krijgt geen Docker-socket en geen root. Ze kan alleen een bestand in
`update/request/` zetten; het script leest daar geen symlinks, maximaal 4 kB, en installeert nooit iets anders dan
wat het zelf uit GHCR haalde. De statusmap is voor de app alleen-lezen. Alleen de beheerder van de hoofdorganisatie
(met multitenancy: een hoofdbeheerder) kan de aanvraag doen, met zijn wachtwoord, hoogstens 5 pogingen per kwartier,
en alles komt in het auditlog.

Handmatig: `sudo systemctl start aquatech-update.service` en
`journalctl -u aquatech-update.service -n 20`.

Een specifieke versie terugzetten: `AQUATECH_TAG=<versie>` in `.env`,
`sudo docker compose up -d aquatech`, en `<nieuwere versie>` in
`.failed-version` zetten zodat de timer die niet direct weer uitrolt.

## Vaste servertaken vanaf de Proxmox-host

Eén script voor het dagelijkse beheer, te draaien als root op de Proxmox-host (het zoekt `apps01` zoals `db-local.sh`:
LXC via `pct exec`, VM of gewone host via ssh; er wordt niets op de server geïnstalleerd en er gaan geen geheimen over de
verbinding of in de uitvoer).

```sh
curl -fsSL https://raw.githubusercontent.com/danieldh00/Aquatech/master/deploy/apps01/pve/servertaken.sh -o /tmp/servertaken.sh
bash /tmp/servertaken.sh status          # alleen lezen, met samenvatting
bash /tmp/servertaken.sh logs 48         # alle [traag]/[stilstand]-regels van de laatste 48 uur
bash /tmp/servertaken.sh migraties       # database achter? dan back-up + app herstarten (de app migreert bij het starten)
bash /tmp/servertaken.sh update          # nu updaten naar :latest (zelfde pad als de timer, met terugval)
```

| Opdracht | Wat het doet | Herstart de app? |
|---|---|---|
| `status` (standaard) | containers (status, health, herstarts), `/api/health` en versie, beschikbare update en laatste uitrol, update-timer, databaseversie tegenover wat de app verwacht, schijf en geheugen, leeftijd van de laatste database- en app-back-up, aantal en laatste `[traag]`/`[stilstand]`-regels; eindigt met een samenvatting (afsluitcode 1 bij een fout) | nee |
| `logs [uren]` | alle `[traag]`- en `[stilstand]`-regels (standaard 24 uur) | nee |
| `migraties` | toont databaseversie en verwachte versie; alleen als de database achterloopt: back-up, `docker compose restart aquatech`, wachten op healthy, versie opnieuw controleren | ja, na bevestiging |
| `update` | haalt `:latest` op en toont draaiend/beschikbaar; alleen bij een nieuwere versie: `aquatech-update.service` starten (onderhoudsmodus, back-up, wisselen, healthcheck, terugval). Staat automatisch bijwerken uit, dan een aanvraag zoals de app die doet (`update/request/request.json`, alleen voor de versie op `:latest`, nooit een eerder mislukte zonder melding) | ja, na bevestiging |

**Openstaande servertaken** gaan via een vaste starter op de Proxmox-host, `/usr/local/sbin/aquatech-servertaken`
(bron `pve/aquatech-servertaken.sh`). Het commando in de app installeert die eenmalig vanaf de nieuwste master-commit; daarna
verandert hij niet meer vanzelf. De starter haalt `servertaken.sh` op de nieuwste master-commit op, controleert alleen de
syntaxis en voert het bestand uitsluitend via ssh op apps01 uit (`sudo -n bash -s`), nooit op de host zelf. Een kwaadaardige
commit raakt daardoor hoogstens apps01, niet de hypervisor. De starter bijwerken gaat bewust met de hand: verwijder
`/usr/local/sbin/aquatech-servertaken` en draai het commando uit de app opnieuw.

Opties: `--yes` (of `YES=1`) slaat de bevestigingsvraag over (voor automatisering); `APPS01_NAME`, `APPS01_CTID`,
`APPS01_VMID`, `APPS01_SSH`, `APP_DIR` en `LOG_SINCE` (standaard `24h`) als bij `db-local.sh`. Zonder verbinding of
zonder terminal én zonder `--yes` breekt het af zonder iets te wijzigen. Het script is idempotent: opnieuw draaien bij
een bijgewerkte server doet niets.

## Eigen PostgreSQL (in plaats van Supabase)

De database draait als container `aquatech-postgres` naast de app (PostgreSQL 17, volume `pgdata/`, alleen bereikbaar
via het interne Docker-netwerk, geen gepubliceerde poort). Reden: Supabase telt het dataverkeer naar de app (egress;
gratis plan 5 GB), en de database ernaast kost niets en is sneller. De app merkt geen verschil: dezelfde PostgreSQL,
hetzelfde schema `aquatech`, dezelfde RLS per organisatie (rol `aquatech_app`). De app gebruikt van Supabase alleen de
database (geen auth, storage of realtime).

**Alles wordt bediend vanaf de Proxmox-host** met één script dat de bestanden naar de server kopieert en daar uitvoert
(LXC via `pct exec`, VM via ssh; de server wordt op naam `apps01` gezocht met `pct list`/`qm list`). Er gaan geen
wachtwoorden over de verbinding: de Supabase-URL staat al in `secrets/database-url`, de nieuwe wachtwoorden worden op de
server aangemaakt.

```sh
# Op de Proxmox-host (als root):
curl -fsSL https://raw.githubusercontent.com/danieldh00/Aquatech/master/deploy/apps01/pve/db-local.sh -o /tmp/db-local.sh
bash /tmp/db-local.sh migrate          # Supabase -> eigen PostgreSQL
bash /tmp/db-local.sh status           # waar draait de database, back-ups
bash /tmp/db-local.sh backup           # nu een back-up maken
bash /tmp/db-local.sh restore <bestand>   # een back-up terugzetten
bash /tmp/db-local.sh rollback         # terug naar Supabase (met de nieuwe gegevens)
```

Andere naam of id: `APPS01_NAME`, `APPS01_CTID` (LXC), `APPS01_VMID` (VM) of `APPS01_SSH=root@<ip>` (of `daniel@apps01` als root-ssh uitstaat: dan draait alles met `sudo -n`, sudo zonder wachtwoord nodig); verder `POSTGRES_TAG`
(standaard 17), `SKIP_HASH=1` (alleen aantallen controleren), `YES=1` (geen bevestigingsvraag), `SRC_DIR` (map
`deploy/apps01` van een lokale checkout in plaats van GitHub).

**Wat `migrate` doet** (de app is ca. 2-10 minuten uit, afhankelijk van de omvang):

1. Installeert `compose.localdb.yml`, `pg-backup.sh` en `aquatech-pg-backup.{service,timer}`, maakt de wachtwoorden en
   start de container (de app blijft intussen gewoon op Supabase draaien).
2. Test de verbinding met Supabase (TLS met controle), controleert de PostgreSQL-versie en maakt een back-up met de app.
3. Zet de onderhoudsmodus aan en stopt de app: vanaf nu wordt er niets meer naar Supabase geschreven.
4. `pg_dump` van schema `aquatech` uit Supabase → `pg_restore` in de eigen database, alles of niets
   (één transactie). Supabase wordt alleen gelezen.
5. Controleert per tabel het aantal rijen én een controlegetal over de inhoud, plus het aantal policies, indexen en tabellen
   met RLS, aan beide kanten. Bij een verschil stopt het.
6. Bewaart een versleutelde laatste momentopname van Supabase (`backups/postgres/supabase-laatste-*.dump.enc`).
7. Zet `COMPOSE_FILE` in `.env` (kopie: `.env.voor-localdb-<datum>`), start de app en controleert: healthy, PostgreSQL,
   RLS actief, de app is echt met de eigen database verbonden.
8. Zet de back-uptimer aan en maakt meteen de eerste back-up.

Gaat in stap 1-7 iets mis, dan zet het script zelf alles terug en start de app weer op Supabase (er is dan niets naar
Supabase geschreven, dus zonder verlies). Wordt de verbinding van de host verbroken, dan loopt het script op de server
door (`systemd-run`); de stand zie je met `status` of `journalctl -u 'aquatech-localdb-*'`.

`update.sh` (de update-timer en *Nu updaten*) blijft werken: het leest `.env` en maakt de back-up vóór een update ook met
`backup.js create`. Alleen de app wordt vervangen, de database-container blijft draaien.

**Back-ups**: elke nacht 02:30 (`aquatech-pg-backup.timer`, `Persistent` = inhalen na een uitgevallen server) maakt
`pg-backup.sh` een `pg_dump` van schema `aquatech`, versleuteld met AES-256 (PBKDF2) met `secrets/master-key` als
wachtwoord, in `backups/postgres/aquatech-<datum>-<tijd>.dump.enc` (map alleen voor root). Elke back-up wordt direct
gecontroleerd (ontsleutelen + inhoudsopgave lezen). Bewaartermijn: dagelijks 14 dagen, de back-ups van zondag 8 weken, de
nieuwste 3 altijd (`KEEP_DAILY_DAYS`, `KEEP_WEEKLY_DAYS`). Plus de back-up van de app zelf in `data/backups`.
**Kopieer `backups/postgres/` ook buiten de server** (bijv. naar de Proxmox-host of een NAS; een back-up op dezelfde schijf
beschermt niet tegen een kapotte schijf) en bewaar `secrets/master-key` in de wachtwoordkluis: zonder die sleutel zijn de
back-ups niet te openen. Voorbeeld vanaf de host: `rsync -a root@apps01:/opt/apps/aquatech/backups/postgres/ /var/backups/aquatech/`.

**Terugdraaien naar Supabase** (`db-local.sh rollback`): maakt eerst een back-up, stopt de app, kopieert de eigen database
naar Supabase (vervangt daar schema `aquatech`, alles of niets, met dezelfde controle per tabel), haalt `COMPOSE_FILE` uit
`.env` en start de app weer op Supabase. Met `rollback --no-copy` alleen de instelling (dan staan de gegevens van na de
overstap alleen in de eigen database). Supabase moet daarvoor nog bestaan: pauzeer of verwijder dat project dus pas na een
paar weken. Handmatig zonder script: `COMPOSE_FILE` uit `.env` halen en `docker compose up -d aquatech`
(`secrets/database-url` is nooit aangepast).

**Opnieuw migreren** na een `rollback`: de eigen database bevat dan al tabellen; het script weigert dat uit voorzorg en
noemt de regel waarmee je bewust opnieuw begint.

**Wachtwoord van de app-rol wijzigen**: `migrate` maakt het eenmalig aan (willekeurig, 64 tekens, alleen in
`secrets/database-url-local`). Nieuw wachtwoord: `ALTER ROLE aquatech PASSWORD '…'` in de container
(`docker exec -it aquatech-postgres psql -U postgres -d aquatech`), dezelfde waarde in `secrets/database-url-local`, en
`docker compose up -d --force-recreate aquatech`.

**Nieuwe hoofdversie van PostgreSQL**: niet automatisch (de image staat op `postgres:17`). Dump met `backup`, zet
`POSTGRES_TAG` in `.env`, verplaats `pgdata/`, start een lege container en `restore` de back-up.

**Mislukte update na een migratie**: `update.sh` maakt vóór het wisselen ook een verse `pg_dump` (`backups/postgres`). Start de
vorige versie niet meer omdat de database al nieuwer is (melding *database nieuwer dan de code*), dan zet je op de PVE-host de dump van vlak
vóór de update terug met `db-local.sh restore` (de gegevens van na de dump gaan verloren). De hersteltest meldt een dump ouder dan 36 uur
als waarschuwing en ouder dan een week als mislukt.

**Back-up van een oudere schemaversie terugzetten**: `restoreAll` zet de rijen in de nieuwste database en speelt de gegevensmigraties tussen de versie van de back-up en de huidige versie niet na voor die rijen; het logt dan een regel `[terugzetten] Waarschuwing … gegevensmigraties …`. Zie je die regel, controleer de gegevens of start het herstel met de app-versie (AQUATECH_TAG) die bij de back-up hoort.

**Noodherstel na verlies van apps01** (de enige kopie buiten de server is de app-back-up op Google Drive; de `pg_dump`-bestanden
staan op dezelfde VM). Draaiboek, op de PVE-host als root:
1. Nieuwe VM met Docker zoals bij *Verhuizen naar een VPS* (map `/opt/apps/aquatech` met `compose.yml`, `.env` met `AQUATECH_TAG`;
   zie `setup-app-update.sh`). Zet **`secrets/master-key` uit de wachtwoordkluis** terug (root, mode 400): zonder die sleutel is
   elke back-up onleesbaar. De Drive-koppeling zelf staat in de verloren database, dus de back-up haal je met de hand op.
2. Download in Google Drive (map van de app-back-ups, bestanden `aquatech-JJJJMMDD-UUMMSS.db.enc`) de **nieuwste** back-up en zet
   hem op de PVE-host. Draai daar: `bash db-local.sh restore-app /pad/naar/aquatech-JJJJMMDD-UUMMSS.db.enc` (de gewone aanroep
   van dit script, zie boven; `APPS01_SSH=daniel@apps01` + sudo).
3. Het script richt een lege eigen PostgreSQL in, zet de hele back-up terug (`node src/backup.js noodherstel`, alles of niets in
   één transactie) en start pas daarna de app. Het weigert in een database waar al accounts of andere gegevens in staan, en bij
   een mislukking blijft de app uit (een app op een lege database toont het scherm voor de eerste beheerder).
4. Controleer: inloggen, Beheer > Systeem > *Back-ups naar Google Drive* (de koppeling komt met de gegevens mee), maak een verse
   back-up (`db-local.sh backup`) en zet het Cloudflare-tunneltoken terug in `.env`. Gegevens van na de laatste Drive-back-up
   zijn verloren (hoogstens de leeftijd van die kopie; de hersteltest van de Drive-back-up waarschuwt na 36 uur).
Het terugzetten zelf wordt wekelijks getest door *Hersteltest Google Drive* (zelfde `restoreAll`, zelfde back-up, in een
wegwerpdatabase met een wegwerp-app).

**Aparte databaserol voor de app** (aanvalsanalyse 1.50.4, AV-11; servertaak `021-aparte-databaserol`, `runtime-role.sh`):
de draaiende app verbindt als `aquatech_runtime` (alleen gegevens lezen en schrijven, wachtwoord in `secrets/database-url-runtime`);
de eigenaar `aquatech` (`secrets/database-url-local`) migreert alleen bij de start (`DATABASE_MIGRATE_URL_FILE`) en heeft geen
`CREATEROLE` meer. Actief via `compose.runtime-role.yml` in `COMPOSE_FILE` in `.env`. **Terugdraaien**: haal
`:compose.runtime-role.yml` uit `COMPOSE_FILE` en start de app opnieuw met `docker compose up -d --force-recreate aquatech`
(sudo); dan verbindt de app weer als eigenaar. Na een noodherstel (stap 3 hierboven) draait de app als eigenaar; richt de
runtimerol daarna opnieuw in door `runtime-role.sh` met de hand te draaien (`OVERRIDE_SOURCE=compose.runtime-role.yml`).

**WAL-archivering en herstel tot op een moment** (structurele hiaten H-04; servertaak `024-wal-archivering-inrichten`, scripts in `wal/`):
naast de nachtelijke dump schrijft PostgreSQL elk WAL-segment (en minstens elke 5 minuten, `archive_timeout=300`) gecomprimeerd naar
`wal-archive/` (`archive_command`, ingesteld met `ALTER SYSTEM`; `compose.wal.yml` levert de map). Elke nacht om 03:15 maakt
`wal-backup.sh base` een versleutelde basisback-up (`backups/basebackup/base-<tijd>.tar.gz.enc` met `.hmac` en `.startwal`, 7 dagen
bewaard) en ruimt de WAL op die de bewaarde basisback-ups niet meer nodig hebben; `wal-backup.sh status` (elke 10 minuten) schrijft
`update/status/wal-archive.json` voor de bewaking (controle *WAL-archivering*: archiveren faalt = fout, basisback-up ouder dan
36 uur = waarschuwing). Het herstelpunt is zo ~5 minuten in plaats van tot 24 uur. **Beperking**: het archief staat op dezelfde schijf als
de database (net als de dumps in `backups/postgres`); het helpt bij een kapotte database of een fout (bijv. een foute migratie of een
verwijderde tabel), niet bij verlies van de hele server. Een versleutelde kopie buiten de server hoort bij de VPS-verhuizing.
Schijfgebruik: de lege segmenten van `archive_timeout` comprimeren tot enkele kB; reken op 2 tot 4 GB voor 7 dagen.
Elke zondag 05:00 doet `pitr-restore.sh test` een proefherstel in een wegwerpdatabase zonder netwerk (nieuwste basisback-up + alle WAL;
uitslag in `update/status/pitr-test.json`, ook bewaakt). **Echt herstellen** (vanaf de Proxmox-host): `bash db-local.sh restore-pitr
"2026-11-30 14:35"` (Nederlandse tijd; zonder tijd tot het laatste archief). Dat stopt de app en de database, zet de huidige
`pgdata` weg als `pgdata.voor-pitr-<tijd>`, plaatst de herstelde database en start alles; bij een mislukking gaat de oude stand terug.
Kies het moment vlak vóór de fout; alles daarna in de database gaat verloren (Mollie-betalingen zijn opnieuw af te stemmen).
**Terugdraaien van het archiveren**: haal `:compose.wal.yml` uit `COMPOSE_FILE`, zet `archive_mode` terug
(`ALTER SYSTEM RESET archive_mode; ALTER SYSTEM RESET archive_command;`) en herstart `aquatech-postgres`; zet de drie
`aquatech-wal-*.timer` uit. Een mislukte inrichting draait zichzelf terug.

**Verhuizen naar een VPS**: het afvinkbare draaiboek staat in de app (Beheer > Systeem > *Draaiboek VPS-verhuizing*).

**Op de nieuwe webserver**: kopieer `/opt/apps/aquatech` (of zet een back-up terug met `restore`) en draai `db-local.sh status`
om te controleren; er is niets aan het adres van Supabase of de host gebonden.

## Supabase (PostgreSQL, terugvaloptie)

Productie draaide van 2026-10-20 tot de overstap naar de eigen PostgreSQL-container op Supabase (schema `aquatech`, Session
pooler); dit blijft een terugvaloptie (zie *Eigen PostgreSQL* hierboven). `compose.yml` heeft `DATABASE_URL_FILE`.

De app heeft geen andere database: zonder `DATABASE_URL_FILE` (of `DATABASE_URL`) start hij niet. Back-ups: dagelijks en vóór elke update
versleuteld in `data/backups` (alle rijen, gecomprimeerd; losse records zet je terug in de app), plus de `pg_dump`-back-ups van de
eigen database (hele database terugzetten met `db-local.sh restore`). Back-ups in het oude SQLite-formaat (van vóór deze wijziging)
leest de app niet meer.

**Wachtwoord van de database gewijzigd**: nieuwe URL in `secrets/database-url`
(uid 1000, mode 400) en `docker compose up -d --force-recreate aquatech`.

## Publiek bereikbaar

Cloudflare-tunnel `apps01` (remote-managed, token in `.env`), route
`aquatech.den-hollander.com` → `http://aquatech:3300`.

### Cloudflare-cacheregel voor foto's (eenmalig, in het Cloudflare-dashboard)

Cloudflare cachet standaard alleen adressen met een bestandsextensie. Artikelfoto's (`/artikelfoto/<id>` en de miniatuur
`/artikelfoto/<id>/klein`) en bestanden uit de paginabewerker (`/media/…`) hebben er geen en komen daardoor elke keer van de server
(`cf-cache-status: DYNAMIC`). De server stuurt al `Cache-Control: public, max-age=31536000, immutable`; de id's zijn onraadbaar en een
afbeelding verandert nooit onder hetzelfde id, dus cachen is veilig.

1. Cloudflare → het domein → *Caching* → *Cache Rules* → *Create rule*.
2. Naam: `Artikelfoto's en media`. Voorwaarde (*Custom filter expression*), zonder `matches` (reguliere expressies vragen een
   Business-plan; `starts_with` werkt op het gratis plan):
   `(starts_with(http.request.uri.path, "/artikelfoto/")) or (starts_with(http.request.uri.path, "/media/"))`.
   In de editor zonder code: *URI Path* *starts with* `/artikelfoto/`, dan *Or* en *URI Path* *starts with* `/media/`.
3. *Cache eligibility*: *Eligible for cache*. *Edge TTL*: *Use cache-control header if present* (anders 1 jaar). *Browser TTL*: *Respect origin*.
4. Opslaan en controleren: `curl -sI https://<webadres>/artikelfoto/<id>/klein | grep -i cf-cache-status` geeft bij de tweede aanroep `HIT`.

Niet voor HTML of `/app/…`: daar staan sessies en prijzen per klant in.
