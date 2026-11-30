#!/usr/bin/env bash
# Update van Aquatech op apps01. Start op twee manieren (dezelfde systemd-service aquatech-update.service):
#   - de timer aquatech-update.timer, elke 15 minuten: kijkt welke versie :latest in GHCR heeft en installeert die
#     zelf als "automatisch bijwerken" aan staat (Beheer > Systeem > Updates; standaard aan);
#   - de path-unit aquatech-update.path, meteen zodra de app een aanvraag neerzet (knop "Nu updaten").
#
# Koppeling met de app (zie hub/backend/src/platform/system-update.js):
#   update/status/   alleen dit script schrijft hier (root); in de container alleen-lezen.
#     status.json       draaiende en beschikbare versie, laatst gecontroleerd
#     run.json          stand van de laatste uitrol (bezig/geslaagd/mislukt/geweigerd, stap, melding)
#     releases.json     releasenotes van de beschikbare versie, uit het nieuwe image (tools/release-info.js)
#     maintenance.json  bestaat zolang de uitrol loopt: de app weigert dan schrijfverzoeken (onderhoudsmodus)
#   update/request/  de app (uid 1000) schrijft hier; dit script vertrouwt de inhoud niet.
#     request.json      "installeer versie X" (of {"check":true}: alleen controleren, niets installeren): alleen geldig als X precies de versie is die dit script uit GHCR haalde
#     policy.json       {"auto":false} zet automatisch bijwerken uit; {"windowEnabled":true,"windowStart":"22:00","windowEnd":"06:00"}
#                       is het uitrolvenster (Europe/Amsterdam): een automatische uitrol start alleen daarbinnen (H-02);
#                       "Nu updaten" in de app is de uitzondering en gaat altijd meteen
#
# Uitrol: proefrun van de migraties op een kopie van de dump → onderhoudsmodus aan → even wachten tot lopende verzoeken klaar zijn → back-up → container vervangen →
# wachten op healthy én de nieuwe versie op /api/health → onderhoudsmodus uit. Lukt dat niet, dan terug naar de vorige
# versie en wordt die versie overgeslagen tot er een nieuwere is of iemand hem in de app
# opnieuw aanvraagt.
#
# Database (PostgreSQL via DATABASE_URL_FILE in compose.yml): vooraf een versleutelde app-back-up in data/backups en,
# met de eigen PostgreSQL (pg-backup.sh aanwezig), ook een verse pg_dump in backups/postgres. Terugvallen zet alleen de
# image terug; heeft de nieuwe versie al gemigreerd, dan start de vorige niet meer (schema nieuwer dan de code) en
# is `db-local.sh restore` met die dump van vlak vóór de update het herstel (README, Noodherstel).
#
# GHCR krijgt alleen images die de tests en smoketest in release.yml doorstaan.
set -euo pipefail

# APP_DIR, DRAIN_SECONDS, HEALTH_TRIES en MIGRATION_POLL_SECONDS zijn alleen voor de test (backend/test/update-script.test.js) te wijzigen.
APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
IMAGE="ghcr.io/danieldh00/aquatech"
STATUS_DIR="$APP_DIR/update/status"
REQUEST_DIR="$APP_DIR/update/request"
DRAIN_SECONDS="${DRAIN_SECONDS:-10}"
HEALTH_TRIES="${HEALTH_TRIES:-40}"
VERSION_RE='^[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}$'

cd "$APP_DIR"
log() { echo "[$(date '+%F %T')] $*"; }
now() { date -u '+%Y-%m-%dT%H:%M:%SZ'; }
env_get() { sed -n "s/^$1=//p" .env | tail -n1; }
env_set() {
  if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}
newer() { [[ "$1" != "$2" && "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -n1)" == "$1" ]]; }

# Uitrolvenster (policy.json): zonder windowEnabled:true mag een automatische uitrol altijd. Tijden zijn HH:MM in
# Europe/Amsterdam; een venster over middernacht (22:00-06:00) kan, begin = eind betekent altijd open.
# UPDATE_NOW_HHMM is alleen voor de test (backend/test/update-script.test.js).
window_open() {
  local policy start end current
  policy="$(request_read policy.json || true)"
  grep -qE '"windowEnabled"[[:space:]]*:[[:space:]]*true' <<<"$policy" || return 0
  start="$(grep -oE '"windowStart"[[:space:]]*:[[:space:]]*"[0-2][0-9]:[0-5][0-9]"' <<<"$policy" | head -n1 | grep -oE '[0-2][0-9]:[0-5][0-9]' || true)"
  end="$(grep -oE '"windowEnd"[[:space:]]*:[[:space:]]*"[0-2][0-9]:[0-5][0-9]"' <<<"$policy" | head -n1 | grep -oE '[0-2][0-9]:[0-5][0-9]' || true)"
  [[ -n "$start" && -n "$end" ]] || return 0
  current="${UPDATE_NOW_HHMM:-$(TZ=Europe/Amsterdam date +%H:%M)}"
  if [[ "$start" == "$end" ]]; then return 0; fi
  if [[ "$start" < "$end" ]]; then
    [[ ! "$current" < "$start" && "$current" < "$end" ]]
  else
    [[ ! "$current" < "$start" || "$current" < "$end" ]]
  fi
}

# Eén update tegelijk (timer, path-unit en handmatig starten delen deze service, maar voor de zekerheid).
exec 9>"$APP_DIR/.update.lock"
flock -n 9 || { log "Er loopt al een update; overslaan."; exit 0; }

mkdir -p "$STATUS_DIR" "$REQUEST_DIR"

# Schrijft een bestand in de statusmap in één keer (tijdelijk bestand + mv: de app leest nooit een half bestand, en
# mv vervangt een eventuele symlink zelf in plaats van zijn doel).
status_put() {
  local tmp
  tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '%s\n' "$2" > "$tmp"
  chmod 644 "$tmp"
  mv -f "$tmp" "$STATUS_DIR/$1"
}

# Leest een klein bestand uit de aanvraagmap van de app: geen symlink, gewoon bestand, hoogstens 4 kB.
request_read() {
  local file="$REQUEST_DIR/$1"
  [[ -f "$file" && ! -L "$file" ]] || return 0
  (( $(stat -c %s "$file") <= 4096 )) || return 0
  head -c 4096 "$file"
}

# Stand van de uitrol naar run.json. Alleen vaste teksten, gecontroleerde versies en een UUID gaan erin.
RUN_STATE=""; RUN_STEP=""; RUN_MESSAGE=""; RUN_STARTED=""; RUN_FINISHED=""; RUN_VERSION=""; REQ_ID=""; AUTOMATIC=false
run_put() {
  RUN_STATE="$1"; RUN_STEP="$2"; RUN_MESSAGE="$3"
  [[ "$1" == "bezig" ]] && RUN_FINISHED="" || RUN_FINISHED="$(now)"
  status_put run.json "{\"state\":\"$RUN_STATE\",\"step\":\"$RUN_STEP\",\"version\":\"$RUN_VERSION\",\"requestId\":\"$REQ_ID\",\"automatic\":$AUTOMATIC,\"startedAt\":\"$RUN_STARTED\",\"finishedAt\":\"$RUN_FINISHED\",\"message\":\"$RUN_MESSAGE\"}"
}

# Altijd bij het stoppen: onderhoudsmodus uit, en een onderbroken uitrol als mislukt melden.
on_exit() {
  rm -f "$STATUS_DIR/maintenance.json"
  if [[ "$RUN_STATE" == "bezig" ]]; then run_put mislukt klaar "De update is onderbroken. Controleer de server."; fi
}
trap on_exit EXIT

wait_healthy() {
  local st=""
  for _ in $(seq 1 "$HEALTH_TRIES"); do
    st="$(docker inspect -f '{{.State.Health.Status}}' aquatech 2>/dev/null || true)"
    [[ "$st" == "healthy" ]] && return 0
    sleep 3
  done
  # Een zware migratie kan langer dan de gewone wachttijd duren (TE-05): zolang de app meldt dat ze migreert, nog wachten (hoogstens MIGRATION_WAIT_SECONDS).
  local waited=0
  while [[ "$waited" -lt "${MIGRATION_WAIT_SECONDS:-1800}" ]] && migration_running; do
    st="$(docker inspect -f '{{.State.Health.Status}}' aquatech 2>/dev/null || true)"
    [[ "$st" == "healthy" ]] && return 0
    sleep "${MIGRATION_POLL_SECONDS:-10}"
    waited=$((waited + ${MIGRATION_POLL_SECONDS:-10}))
  done
  [[ "$st" == "healthy" ]]
}

# Waar als de laatste migratieregel in het log van de app "bezig" is en de container draait.
migration_running() {
  [[ "$(docker inspect -f '{{.State.Running}}' aquatech 2>/dev/null || true)" == "true" ]] || return 1
  local last
  last="$(docker logs --tail 200 aquatech 2>&1 | grep -F '[migratie]' | tail -n 1 || true)"
  [[ "$last" == *"bezig"* ]]
}
# De container meldt zich met de verwachte versie op /api/health.
health_version_is() {
  docker exec aquatech node -e "fetch('http://127.0.0.1:3300/api/health').then((r)=>r.json()).then((j)=>process.exit(j.ok===true&&j.version===process.argv[1]?0:1)).catch(()=>process.exit(1))" "$1"
}

[[ -s secrets/master-key ]] || { log "Geen hoofdsleutel; overslaan."; exit 0; }

# ---------- Aanvraag uit de app (wordt altijd weggehaald, ook als hij ongeldig is) ----------
REQ_BODY="$(request_read request.json || true)"
REQ_PRESENT=0
if [[ -e "$REQUEST_DIR/request.json" || -L "$REQUEST_DIR/request.json" ]]; then REQ_PRESENT=1; rm -f "$REQUEST_DIR/request.json"; fi
REQ_VER="$(grep -oE '"version":"[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}"' <<<"$REQ_BODY" | head -n1 | cut -d'"' -f4 || true)"
REQ_ID="$(grep -oE '"id":"[0-9a-f-]{36}"' <<<"$REQ_BODY" | head -n1 | cut -d'"' -f4 || true)"
# Een aanvraag met "check":true is alleen "kijk nu of er een nieuwe versie is" (knop Nu controleren): niets installeren.
CHECK_ONLY=0
grep -qE '"check"[[:space:]]*:[[:space:]]*true' <<<"$REQ_BODY" && CHECK_ONLY=1
AUTO=1
grep -qE '"auto"[[:space:]]*:[[:space:]]*false' <<<"$(request_read policy.json || true)" && AUTO=0
# Meteen laten zien dat de aanvraag binnen is (ophalen en de releasenotes kunnen even duren).
if [[ "$REQ_PRESENT" == 1 && "$CHECK_ONLY" == 0 ]]; then
  RUN_STARTED="$(now)"; [[ "$REQ_VER" =~ $VERSION_RE ]] && RUN_VERSION="$REQ_VER"
  run_put bezig ophalen "Aanvraag ontvangen."
fi

# ---------- Wat staat er klaar? ----------
docker pull -q "$IMAGE:latest" >/dev/null
NEW_VER="$(docker image inspect -f '{{index .Config.Labels "org.opencontainers.image.version"}}' "$IMAGE:latest")"
CUR_VER="$(env_get AQUATECH_TAG)"
FAILED_VER="$(cat .failed-version 2>/dev/null || true)"
[[ "$NEW_VER" =~ $VERSION_RE ]] || { log "Geen (geldig) versielabel op $IMAGE:latest; overslaan."; exit 1; }
[[ "$CUR_VER" =~ $VERSION_RE ]] || CUR_VER=""

status_put status.json "{\"current\":\"$CUR_VER\",\"available\":\"$NEW_VER\",\"checkedAt\":\"$(now)\",\"auto\":$([[ $AUTO == 1 ]] && echo true || echo false)}"

# Releasenotes van de nieuwe versie, één keer per versie: uit het image zelf, zonder netwerk en als gewone gebruiker.
if [[ "$(cat "$STATUS_DIR/.releases-version" 2>/dev/null || true)" != "$NEW_VER|$CUR_VER" ]]; then
  NOTES="$(docker run --rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges -u 1000 \
    --entrypoint node "$IMAGE:latest" tools/release-info.js "$CUR_VER" 2>/dev/null | head -c 262144 || true)"
  [[ "$NOTES" == "{"* ]] || NOTES="{\"version\":\"$NEW_VER\",\"releases\":[]}"
  status_put releases.json "$NOTES"
  printf '%s' "$NEW_VER|$CUR_VER" > "$STATUS_DIR/.releases-version"
fi

# Alleen controleren (knop in de app): status.json en releases.json zijn bijgewerkt, klaar.
if [[ "$CHECK_ONLY" == 1 ]]; then log "Controle op verzoek: beschikbaar $NEW_VER, draaiend ${CUR_VER:-onbekend}"; exit 0; fi

# ---------- Moet er geïnstalleerd worden? ----------
RUN_VERSION="$NEW_VER"
if [[ "$REQ_PRESENT" == 1 ]]; then
  if [[ -z "$REQ_VER" ]]; then run_put geweigerd klaar "De aanvraag was onleesbaar."; log "Onleesbare aanvraag genegeerd."; exit 0; fi
  if [[ "$REQ_VER" != "$NEW_VER" ]]; then
    RUN_VERSION="$REQ_VER"; run_put geweigerd klaar "Versie $REQ_VER staat niet (meer) klaar; beschikbaar is $NEW_VER."
    log "Aanvraag voor $REQ_VER geweigerd: beschikbaar is $NEW_VER"; exit 0
  fi
  if [[ -n "$CUR_VER" ]] && ! newer "$NEW_VER" "$CUR_VER"; then
    run_put geweigerd klaar "Versie $NEW_VER is niet nieuwer dan wat er draait ($CUR_VER)."; exit 0
  fi
  log "Update naar $NEW_VER aangevraagd vanuit de app"
else
  REQ_ID=""
  [[ "$AUTO" == 1 ]] || exit 0
  [[ "$NEW_VER" == "$CUR_VER" ]] && exit 0
  [[ "$NEW_VER" == "$FAILED_VER" ]] && { log "Versie $NEW_VER faalde eerder; overslaan."; exit 0; }
  # Buiten het uitrolvenster wacht een automatische uitrol (alle merges van de dag gaan dan in één keer mee).
  if ! window_open; then
    log "Versie $NEW_VER staat klaar; buiten het uitrolvenster, wacht."
    exit 0
  fi
  # Alleen vooruit: een oudere :latest (bijv. na handmatig terugzetten) negeren.
  if [[ -n "$CUR_VER" ]] && ! newer "$NEW_VER" "$CUR_VER"; then
    log "GHCR-versie $NEW_VER is ouder dan $CUR_VER; overslaan."
    exit 0
  fi
  # Na een mislukte back-up niet elke 15 minuten opnieuw in onderhoudsmodus gaan: minstens een uur wachten
  # (Nu updaten vanuit de app negeert dit).
  BACKUP_FAILED_AT="$(cat .backup-failed-at 2>/dev/null || true)"
  # Alleen een leeftijd tussen 0 en een uur telt (een klok die terugspringt mag het niet urenlang blokkeren).
  if [[ "$BACKUP_FAILED_AT" =~ ^[0-9]+$ ]] && (( $(date +%s) - BACKUP_FAILED_AT >= 0 && $(date +%s) - BACKUP_FAILED_AT < 3600 )); then
    log "Back-up vóór de update mislukte kort geleden; update naar $NEW_VER wacht."
    exit 0
  fi
  AUTOMATIC=true
  RUN_STARTED="$(now)"
fi

# Controleert de handtekening (cosign, keyless) van het gepulde image tegen de identiteit van release.yml in deze repo.
# Beleid in .env: IMAGE_SIGNATURE=auto (standaard: alleen controleren als cosign op de server staat), required (zonder
# cosign of zonder geldige handtekening geen uitrol) of off. Een mislukte controle stopt vóór de onderhoudsmodus; de
# versie wordt overgeslagen tot er een nieuwere is of iemand hem in de app opnieuw aanvraagt.
SIGNER_IDENTITY_RE='^https://github\.com/danieldh00/[Aa]quatech/\.github/workflows/release\.yml@refs/heads/master$'
SIGNER_ISSUER='https://token.actions.githubusercontent.com'
verify_signature() {
  local policy digest
  policy="$(env_get IMAGE_SIGNATURE)"; policy="${policy:-auto}"
  if [[ "$policy" == off ]]; then return 0; fi
  if ! command -v cosign >/dev/null 2>&1; then
    if [[ "$policy" == required ]]; then
      echo "$NEW_VER" > .failed-version
      log "Handtekening vereist (IMAGE_SIGNATURE=required) maar cosign ontbreekt; $NEW_VER niet uitgerold."
      run_put mislukt klaar "Handtekeningcontrole vereist, maar cosign staat niet op de server (servertaak 011). Er is niets bijgewerkt."
      exit 1
    fi
    log "Waarschuwing: cosign ontbreekt, de handtekening van $IMAGE:$NEW_VER is niet gecontroleerd (servertaak 011)."
    return 0
  fi
  digest="$(docker image inspect -f '{{index .RepoDigests 0}}' "$IMAGE:$NEW_VER" 2>/dev/null || true)"
  if [[ ! "$digest" =~ ^${IMAGE//./\\.}@sha256:[0-9a-f]{64}$ ]]; then
    echo "$NEW_VER" > .failed-version
    log "Geen digest van $IMAGE:$NEW_VER; niet uitgerold."
    run_put mislukt klaar "De digest van het nieuwe image is niet vast te stellen. Er is niets bijgewerkt."
    exit 1
  fi
  local output attempt ok=0
  for attempt in 1 2; do
    if output="$(cosign verify --certificate-identity-regexp "$SIGNER_IDENTITY_RE" --certificate-oidc-issuer "$SIGNER_ISSUER" "$digest" 2>&1 >/dev/null)"; then ok=1; break; fi
    [[ "$attempt" == 1 ]] && sleep "${VERIFY_RETRY_SECONDS:-10}"
  done
  if [[ "$ok" != 1 ]]; then
    log "cosign verify mislukte: $(tail -n 3 <<<"$output" | tr '\n' ' ')"
    # Een storing bij Sigstore of het netwerk is geen afwijzing: de versie niet overslaan, de volgende ronde probeert opnieuw.
    if grep -qiE 'dial tcp|no such host|i/o timeout|context deadline exceeded|connection (refused|reset)|TLS handshake timeout|unexpected EOF|temporary failure|status (502|503|504)|service unavailable' <<<"$output"; then
      log "Handtekeningcontrole van $NEW_VER kon niet worden uitgevoerd (netwerk of Sigstore); niet uitgerold, volgende ronde probeert opnieuw."
      run_put mislukt klaar "De handtekening van versie $NEW_VER kon niet worden gecontroleerd (netwerk of Sigstore). Er is niets bijgewerkt; later opnieuw proberen."
      exit 1
    fi
    echo "$NEW_VER" > .failed-version
    log "Handtekening van $digest ongeldig of ontbreekt; $NEW_VER niet uitgerold."
    run_put mislukt klaar "De handtekening van versie $NEW_VER klopt niet of ontbreekt. Er is niets bijgewerkt."
    exit 1
  fi
  log "Handtekening van $digest gecontroleerd."
}

# ---------- Uitrol ----------
log "Update ${CUR_VER:-geen} -> $NEW_VER"
run_put bezig ophalen "Nieuwe versie ophalen."
docker pull -q "$IMAGE:$NEW_VER" >/dev/null
verify_signature

# Proefrun van de migraties op een wegwerpkopie van de nieuwste dump (migration-dry-run.sh, H-03), vóór de onderhoudsmodus:
# een migratie die op echte gegevens faalt of te lang duurt stopt hier, zodat de huidige versie gewoon blijft draaien. Kan de
# proefrun niet draaien (geen dump, docker-fout), dan gaat de update door met een waarschuwing. MIGRATION_DRYRUN=off in .env zet hem uit.
if [[ -f migration-dry-run.sh && ! -L migration-dry-run.sh && "$(env_get MIGRATION_DRYRUN)" != off ]]; then
  run_put bezig ophalen "Migraties proberen op een kopie van de gegevens."
  DRY_CODE=0
  DRY_OUTPUT="$(APP_DIR="$APP_DIR" timeout "${DRYRUN_TIMEOUT_SECONDS:-1800}" bash ./migration-dry-run.sh "$IMAGE:$NEW_VER")" || DRY_CODE=$?
  # Eerst in een variabele, dan opschonen: een pijp met `head -c` kan onder pipefail de exitcode van de proefrun overschrijven (SIGPIPE).
  DRY_MESSAGE="$(printf '%s' "$DRY_OUTPUT" | tail -n 1 | tr -d '"\\' | tr '[:cntrl:]' ' ' | head -c 280 || true)"
  case "$DRY_CODE" in
    0) log "Proefrun migraties: $DRY_MESSAGE" ;;
    1)
      echo "$NEW_VER" > .failed-version
      log "Proefrun migraties mislukt voor $NEW_VER: $DRY_MESSAGE"
      run_put mislukt klaar "Versie $NEW_VER is niet uitgerold: ${DRY_MESSAGE:-de proefrun van de migraties mislukte}. De huidige versie blijft draaien."
      exit 1 ;;
    *) log "Waarschuwing: proefrun migraties niet uitgevoerd (code $DRY_CODE): $DRY_MESSAGE" ;;
  esac
fi

# Onderhoudsmodus aan; de app weigert vanaf nu schrijfverzoeken. Even wachten tot lopende verzoeken klaar zijn.
run_put bezig onderhoud "Onderhoudsmodus aan."
status_put maintenance.json "{\"since\":\"$(now)\",\"version\":\"$NEW_VER\"}"
sleep "$DRAIN_SECONDS"

run_put bezig back-up "Back-up maken."
# Terwijl de app nog draait (consistente momentopname). Zonder verse back-up gaat er nooit een migratie van start:
# elke fout stopt de update vóór het vervangen van de container. Alleen een oude versie die 'create' nog niet kent
# (gebruiksmelding, exitcode 2) of een eerste installatie zonder draaiende versie mag door met een waarschuwing.
BACKUP_CODE=0
docker compose exec -T -u 1000 aquatech node src/backup.js create || BACKUP_CODE=$?
# Mislukt exec omdat de huidige versie niet draait (herstartlus)? Dan zou de update met de oplossing nooit uitrollen (audit TE-13):
# maak de back-up met een eenmalige container van het huidige image (de database wordt zo nodig meegestart).
if [[ "$BACKUP_CODE" != 0 && "$BACKUP_CODE" != 2 && -n "$CUR_VER" ]]; then
  log "Back-up in de draaiende app mislukte (exitcode $BACKUP_CODE); nieuwe poging met een eenmalige container."
  BACKUP_CODE=0
  docker compose run --rm -T -u 1000 aquatech node src/backup.js create || BACKUP_CODE=$?
fi
if [[ "$BACKUP_CODE" != 0 ]]; then
  if [[ -z "$CUR_VER" ]]; then
    log "Waarschuwing: geen back-up vóór de eerste installatie (geen draaiende versie bekend)."
  elif [[ "$BACKUP_CODE" == 2 ]]; then
    log "Waarschuwing: geen back-up vóór de update (versie $CUR_VER kent 'backup.js create' nog niet)."
  else
    date +%s > .backup-failed-at
    log "Back-up vóór de update mislukt (exitcode $BACKUP_CODE); update naar $NEW_VER gestopt, de huidige versie blijft draaien."
    run_put mislukt klaar "De back-up vóór de update mislukte; er is niets bijgewerkt. Controleer schijfruimte en sleutel."
    exit 1
  fi
fi

# Met de eigen PostgreSQL ook een verse pg_dump: de vorige versie start niet meer op een al gemigreerde database, en
# `db-local.sh restore` zet alleen zo'n dump terug (de app-back-up hierboven niet). Mislukt dat, dan gaat er niets van start.
if [[ -f pg-backup.sh && ! -L pg-backup.sh ]]; then
  run_put bezig back-up "PostgreSQL-dump maken."
  if ! timeout 900 bash ./pg-backup.sh; then
    date +%s > .backup-failed-at
    log "PostgreSQL-dump vóór de update mislukt; update naar $NEW_VER gestopt, de huidige versie blijft draaien."
    run_put mislukt klaar "De PostgreSQL-dump vóór de update mislukte; er is niets bijgewerkt. Controleer schijfruimte en sleutel."
    exit 1
  fi
fi

rm -f .backup-failed-at
run_put bezig herstarten "Nieuwe versie starten."
docker compose stop aquatech

env_set AQUATECH_TAG "$NEW_VER"
docker compose up -d aquatech

run_put bezig controleren "Controleren of de nieuwe versie goed draait."
if ! wait_healthy || ! health_version_is "$NEW_VER"; then
  log "Niet healthy na update naar $NEW_VER; terug naar $CUR_VER"
  run_put bezig terugzetten "De nieuwe versie start niet goed; terug naar $CUR_VER."
  docker compose logs --tail 40 aquatech || true
  docker compose stop aquatech
  env_set AQUATECH_TAG "$CUR_VER"
  docker compose up -d aquatech
  echo "$NEW_VER" > .failed-version
  if wait_healthy; then
    run_put mislukt klaar "Versie $NEW_VER startte niet goed; $CUR_VER draait weer."
  elif logs_tail=$(docker compose logs --tail 80 aquatech 2>/dev/null || true); grep -q 'database nieuwer dan de code' <<<"$logs_tail"; then
    # De vorige versie weigert te starten op een database die de nieuwe versie al heeft gemigreerd (migraties zijn niet altijd terugwaarts compatibel).
    run_put mislukt klaar "Database nieuwer dan versie $CUR_VER: herstel nodig met db-local.sh restore vanaf de Proxmox-host (kies de dump van vlak vóór deze update in backups/postgres). Beheer is niet bereikbaar; de app staat uit en niets is stil beschadigd."
  else
    run_put mislukt klaar "Versie $NEW_VER startte niet goed en de vorige versie start ook niet. Controleer de server."
  fi
  status_put status.json "{\"current\":\"$CUR_VER\",\"available\":\"$NEW_VER\",\"checkedAt\":\"$(now)\",\"auto\":$([[ $AUTO == 1 ]] && echo true || echo false)}"
  exit 1
fi

rm -f .failed-version
status_put status.json "{\"current\":\"$NEW_VER\",\"available\":\"$NEW_VER\",\"checkedAt\":\"$(now)\",\"auto\":$([[ $AUTO == 1 ]] && echo true || echo false)}"
run_put geslaagd klaar "Versie $NEW_VER draait."
docker image prune -f >/dev/null
# Oude versies opruimen: alleen de nieuwe en de vorige (voor de terugval) blijven; elke uitrol laat anders een image van
# enkele honderden MB achter. Een image dat nog in gebruik is wordt door docker geweigerd en blijft dus staan.
# Zonder bekende vorige versie (leeg) wordt niets verwijderd: dan is de terugvalversie niet te bepalen.
if [[ "$CUR_VER" =~ $VERSION_RE ]]; then
  for old_tag in $(docker image ls --format '{{.Tag}}' "$IMAGE" 2>/dev/null | grep -E "$VERSION_RE" || true); do
    [[ "$old_tag" == "$NEW_VER" || "$old_tag" == "$CUR_VER" ]] && continue
    docker rmi "$IMAGE:$old_tag" >/dev/null 2>&1 || true
  done
fi
log "Update naar $NEW_VER geslaagd"
