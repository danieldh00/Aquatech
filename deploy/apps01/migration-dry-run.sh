#!/usr/bin/env bash
# Proefrun van de migraties van een nieuw image op een wegwerpkopie van de nieuwste PostgreSQL-dump (structurele hiaten H-03).
# Wordt door update.sh aangeroepen vóór de onderhoudsmodus, met het nieuwe image als argument:
#   migration-dry-run.sh ghcr.io/danieldh00/aquatech:<versie>
#
# Wat het doet: nieuwste dump (backups/postgres) ontsleutelen als stroom → wegwerp-postgres (zelfde image als productie,
# geheugenlimiet, intern netwerk zonder uitgang, anonieme opslag) → het nieuwe image één keer laten migreren op die kopie
# (`node -e`, zelfde code als de app bij het starten) → alles opruimen. Zo valt een migratie die op echte gegevens faalt of
# lang duurt op vóór er een onderhoudsmodus is.
#
# Uitgang (exitcode): 0 = de migraties slaagden (uitleg op de laatste regel), 1 = ze faalden of duurden te lang
# (update.sh stopt dan, de huidige versie blijft draaien), 2 = niet uit te voeren (geen dump, geen sleutel, docker-fout,
# dump niet terug te zetten): update.sh gaat door met een waarschuwing, want dit bestond vóór deze controle ook niet.
# De uitkomst staat altijd als laatste regel op stdout, zonder geheimen.
set -uo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
PG_CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
BACKUP_DIR="$APP_DIR/backups/postgres"
KEY_FILE="$APP_DIR/secrets/master-key"
TEST_MEMORY="${TEST_MEMORY:-768m}"
APP_MEMORY="${APP_MEMORY:-512m}"
# Langer dan dit op een kopie van productie telt als falen: in productie zou de onderhoudsmodus even lang duren.
MAX_SECONDS="${MIGRATION_DRYRUN_MAX_SECONDS:-600}"
IMAGE_NEW="${1:-}"
SUFFIX="$$"
TEST_CONTAINER="aquatech-migrate-db-$SUFFIX"
TEST_NETWORK="aquatech-migrate-net-$SUFFIX"
WORK_DIR=""

result() { echo "$2"; exit "$1"; }
cleanup() {
  docker rm -f -v "$TEST_CONTAINER" >/dev/null 2>&1 || true
  docker network rm "$TEST_NETWORK" >/dev/null 2>&1 || true
  [[ -n "$WORK_DIR" ]] && rm -rf "$WORK_DIR"
}
trap cleanup EXIT
# Bij een time-out of afbreken (SIGTERM/SIGINT) toch opruimen: anders blijft de wegwerpcontainer achter.
trap 'exit 143' TERM INT

[[ -n "$IMAGE_NEW" ]] || result 2 "Geen image opgegeven."
[[ -s "$KEY_FILE" ]] || result 2 "Geen hoofdsleutel; proefrun overgeslagen."
[[ "$(docker inspect -f '{{.State.Health.Status}}' "$PG_CONTAINER" 2>/dev/null || true)" == "healthy" ]] \
  || result 2 "Geen draaiende eigen PostgreSQL (healthy); proefrun overgeslagen."

BACKUP_FILE="$(ls -1t "$BACKUP_DIR"/aquatech-*.dump.enc 2>/dev/null | head -n1 || true)"
[[ -n "$BACKUP_FILE" && -f "$BACKUP_FILE" && ! -L "$BACKUP_FILE" ]] || result 2 "Geen PostgreSQL-dump gevonden; proefrun overgeslagen."
# Een dump van meer dan een week oud zegt weinig over de gegevens van nu.
(( ($(date +%s) - $(stat -c %Y "$BACKUP_FILE")) / 3600 <= 168 )) || result 2 "De nieuwste dump is ouder dan een week; proefrun overgeslagen."
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE" < "$BACKUP_FILE"; }
decrypt >/dev/null 2>&1 || result 2 "De dump is niet te ontsleutelen; proefrun overgeslagen."

WORK_DIR="$(mktemp -d)"
PG_IMAGE="$(docker inspect -f '{{.Config.Image}}' "$PG_CONTAINER" 2>/dev/null || echo postgres:17)"
docker network create --internal "$TEST_NETWORK" >/dev/null 2>&1 || result 2 "Het wegwerpnetwerk kon niet worden gemaakt; proefrun overgeslagen."
docker run -d --name "$TEST_CONTAINER" --memory "$TEST_MEMORY" --memory-swap "$TEST_MEMORY" --network "$TEST_NETWORK" --network-alias db --cpus 1 \
  -e POSTGRES_PASSWORD=wegwerp -e POSTGRES_HOST_AUTH_METHOD=trust \
  "$PG_IMAGE" postgres -c shared_buffers=64MB -c fsync=off -c synchronous_commit=off -c full_page_writes=off -c max_connections=10 >/dev/null 2>&1 \
  || result 2 "De wegwerpdatabase kon niet starten; proefrun overgeslagen."
ready=0
for _ in $(seq 1 60); do
  docker exec "$TEST_CONTAINER" pg_isready -U postgres -h 127.0.0.1 >/dev/null 2>&1 && { ready=1; break; }
  sleep 2
done
(( ready == 1 )) || result 2 "De wegwerpdatabase werd niet gereed; proefrun overgeslagen."
docker exec -i "$TEST_CONTAINER" psql -U postgres -d postgres -X -q -c "CREATE ROLE aquatech_app NOLOGIN; CREATE ROLE aquatech NOLOGIN;" >/dev/null 2>&1 || true

decrypt | docker exec -i "$TEST_CONTAINER" pg_restore -U postgres -d postgres --no-owner --no-acl 2>"$WORK_DIR/restore.err" >/dev/null
if (( $(grep -c 'pg_restore: error' "$WORK_DIR/restore.err" || true) > 0 )); then
  result 2 "De dump liet zich niet terugzetten (de hersteltest meldt dat apart); proefrun overgeslagen."
fi

# Het nieuwe image migreert één keer op de kopie: dezelfde code als bij het starten van de app, als eigenaar van het schema.
START="$(date +%s)"
OUT="$(timeout "$MAX_SECONDS" docker run --rm --network "$TEST_NETWORK" --memory "$APP_MEMORY" --memory-swap "$APP_MEMORY" --cpus 1 \
  --read-only --tmpfs /tmp:rw,size=32m --tmpfs /data:rw,size=64m --security-opt no-new-privileges:true --cap-drop ALL \
  -u 1000 -v "$KEY_FILE:/run/secrets/master-key:ro" \
  -e DATA_DIR=/data -e AQUATECH_MASTER_KEY_FILE=/run/secrets/master-key -e "DATABASE_URL=postgres://postgres@db:5432/postgres?sslmode=disable" \
  --entrypoint node "$IMAGE_NEW" -e "
    const { openDatabase, schemaVersion } = require('./src/database/db');
    const database = openDatabase(process.env, { owner: true });
    console.log('SCHEMAVERSIE ' + schemaVersion(database));
    process.exit(0);" 2>&1)"
CODE=$?
SECONDS_USED=$(( $(date +%s) - START ))
if (( CODE == 124 )); then
  result 1 "De migraties duurden langer dan ${MAX_SECONDS} seconden op een kopie van de gegevens; niet uitgerold. Plan deze versie bewust (Nu updaten) of maak de migratie lichter."
fi
if (( CODE != 0 )); then
  # De dump kan nieuwer zijn dan dit image (terugzetten naar een oudere versie): dat is geen fout van de migraties.
  if grep -q 'database nieuwer dan de code' <<<"$OUT"; then
    result 2 "De dump is nieuwer dan het nieuwe image; proefrun overgeslagen."
  fi
  result 1 "De migraties faalden op een kopie van de gegevens: $(printf '%s' "$OUT" | grep -v '^\[migratie\]' | tail -n 2 | tr -cd '[:print:] ' | head -c 250)"
fi
VERSION="$(grep -oE 'SCHEMAVERSIE [0-9]+' <<<"$OUT" | tail -n1 | grep -oE '[0-9]+$' || true)"
result 0 "Migraties geslaagd op een kopie van de dump ($(basename "$BACKUP_FILE")): schemaversie ${VERSION:-onbekend}, ${SECONDS_USED} seconden."
