#!/usr/bin/env bash
# Herstel tot op een moment (point-in-time recovery) uit de basisback-ups en het WAL-archief (structurele hiaten H-04).
#
#   pitr-restore.sh test [--target "JJJJ-MM-DD UU:MM"]     proefherstel in een wegwerpcontainer (productie blijft ongemoeid);
#                                                          schrijft update/status/pitr-test.json. De wekelijkse timer doet dit.
#   pitr-restore.sh apply [--target "JJJJ-MM-DD UU:MM"] --yes     ECHT herstellen: de app en de database stoppen, de huidige
#                                                          pgdata als pgdata.voor-pitr-<tijd> bewaren, de herstelde database
#                                                          neerzetten en starten. Zonder --target: tot het laatste archief.
#
# Tijden zijn Nederlandse tijd (Europe/Amsterdam). Het herstel kiest de nieuwste basisback-up van vóór het doel en speelt
# daarna WAL af (restore_command uit wal-archive). Draait als root op apps01 (vanaf de Proxmox-host: `db-local.sh restore-pitr`).
# Alleen voor de test te wijzigen: APP_DIR, PG_CONTAINER, RECOVERY_WAIT_SEC, TEST_AS_USER.
set -uo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
PG_CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
TEST_MEMORY="${TEST_MEMORY:-768m}"
RECOVERY_WAIT_SEC="${RECOVERY_WAIT_SEC:-900}"
BASE_DIR="$APP_DIR/backups/basebackup"
WAL_DIR="$APP_DIR/wal-archive"
KEY_FILE="$APP_DIR/secrets/master-key"
STATUS_DIR="$APP_DIR/update/status"
PGDATA_DIR="$APP_DIR/pgdata"
MODE="${1:-}"; shift || true
TARGET_INPUT=""; YES=0
while (( $# )); do
  case "$1" in
    --target) TARGET_INPUT="${2:-}"; shift 2 ;;
    --yes) YES=1; shift ;;
    *) echo "Onbekende optie: $1" >&2; exit 2 ;;
  esac
done
cd "$APP_DIR" 2>/dev/null || { echo "FOUT: $APP_DIR bestaat niet." >&2; exit 1; }
[[ "$MODE" == test || "$MODE" == apply ]] || { echo "Gebruik: pitr-restore.sh test|apply [--target \"JJJJ-MM-DD UU:MM\"] [--yes]" >&2; exit 2; }

log() { echo "[$(date '+%F %T')] $*"; }
now() { date -u +%Y-%m-%dT%H:%M:%SZ; }
json_text() { printf '%s' "$1" | tr -d '"\\' | tr '[:cntrl:]' ' ' | head -c 300; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE"; }

WORK_DIR=""; TEST_CONTAINER="aquatech-pitr-$$"; TEST_NETWORK="aquatech-pitr-net-$$"
STARTED_AT="$(now)"; START_EPOCH="$(date +%s)"
RESULT_STATE="mislukt"; RESULT_MESSAGE=""; BASE_NAME=""; TARGET_UTC=""; SEGMENTS=0; CHECKS=""
cleanup() {
  docker rm -f -v "$TEST_CONTAINER" >/dev/null 2>&1 || true
  docker network rm "$TEST_NETWORK" >/dev/null 2>&1 || true
  [[ -n "$WORK_DIR" ]] && rm -rf "$WORK_DIR"
}
trap cleanup EXIT

# Eén uitkomst voor de app (alleen bij test; de app saneert dit).
publish() {
  [[ "$MODE" == test ]] || return 0
  local tmp
  mkdir -p "$STATUS_DIR"
  tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '{"state":"%s","startedAt":"%s","finishedAt":"%s","durationSec":%d,"base":"%s","targetUtc":"%s","walSegments":%d,"checks":[%s],"message":"%s"}\n' \
    "$RESULT_STATE" "$STARTED_AT" "$(now)" $(( $(date +%s) - START_EPOCH )) "$(json_text "$BASE_NAME")" "$TARGET_UTC" "$SEGMENTS" "$CHECKS" "$(json_text "$RESULT_MESSAGE")" > "$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/pitr-test.json"
}
die() { RESULT_STATE="mislukt"; RESULT_MESSAGE="$1"; publish; echo "FOUT: $1" >&2; exit 1; }

# TEST_AS_USER=1 (alleen de test) slaat de rootcontrole en chown over.
[[ "$(id -u)" -eq 0 || "${TEST_AS_USER:-}" == 1 ]] || die "dit script moet als root draaien."
[[ -s "$KEY_FILE" ]] || die "Geen hoofdsleutel."
ls "$BASE_DIR"/base-*.tar.gz.enc >/dev/null 2>&1 || die "Er is nog geen basisback-up (servertaak 024)."
[[ -d "$WAL_DIR" ]] || die "Er is geen WAL-archief."

# Het doel naar UTC; zonder doel tot het einde van het archief.
if [[ -n "$TARGET_INPUT" ]]; then
  TARGET_UTC="$(TZ=Europe/Amsterdam date -u -d "$TARGET_INPUT" '+%Y-%m-%d %H:%M:%S+00' 2>/dev/null)" || die "Ongeldige tijd: '$TARGET_INPUT' (gebruik JJJJ-MM-DD UU:MM)."
  target_epoch="$(TZ=Europe/Amsterdam date -d "$TARGET_INPUT" +%s)"
  (( target_epoch <= $(date +%s) )) || die "Het doel ligt in de toekomst."
fi

# Nieuwste basisback-up van vóór het doel (zonder doel: de nieuwste). Het bestand moet door de integriteitscontrole komen.
BASE_FILE=""
while IFS= read -r file; do
  if [[ -n "$TARGET_INPUT" ]] && (( $(stat -c %Y "$file") > target_epoch )); then continue; fi
  BASE_FILE="$file"; break
done < <(ls -1t "$BASE_DIR"/base-*.tar.gz.enc)
[[ -n "$BASE_FILE" ]] || die "Er is geen basisback-up van vóór dat moment (oudste bewaarde: $(basename "$(ls -1t "$BASE_DIR"/base-*.tar.gz.enc | tail -n1)"))."
BASE_NAME="$(basename "$BASE_FILE")"
mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
[[ -f "$BASE_FILE.hmac" && "$(openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$BASE_FILE" | cut -d' ' -f1)" == "$(tr -d '[:space:]' < "$BASE_FILE.hmac")" ]] \
  || die "De integriteitscontrole van $BASE_NAME klopt niet; niet hersteld."
START_WAL="$(tr -cd '0-9A-F' < "$BASE_FILE.startwal" 2>/dev/null || true)"
[[ -z "$START_WAL" || -f "$WAL_DIR/$START_WAL.gz" ]] || die "Het WAL-archief mist het segment waar $BASE_NAME mee begint ($START_WAL); herstel is niet mogelijk."

IMAGE="$(docker inspect -f '{{.Config.Image}}' "$PG_CONTAINER" 2>/dev/null || echo postgres:17)"
PG_UID="$(docker exec "$PG_CONTAINER" id -u postgres 2>/dev/null || echo 999)"
WORK_DIR="$(mktemp -d "$APP_DIR/.pitr-work.XXXXXX")"
chmod 700 "$WORK_DIR"
DATA="$WORK_DIR/data"; mkdir -p "$DATA"

log "Basisback-up $BASE_NAME uitpakken"
decrypt < "$BASE_FILE" | gzip -dc | tar -xf - -C "$DATA" || die "Uitpakken van $BASE_NAME mislukte (schijfruimte?)."
mkdir -p "$DATA/pg_wal"
# Een basisback-up van een eerder hersteld cluster kan oude herstelinstellingen bevatten: eerst wissen, anders stopt dit herstel op het oude doel.
touch "$DATA/postgresql.auto.conf"
sed -i -E '/^[[:space:]]*(restore_command|recovery_target[a-z_]*)[[:space:]]*=/d' "$DATA/postgresql.auto.conf"
{
  echo "restore_command = 'gunzip -c /wal-archive/%f.gz > %p'"
  [[ -n "$TARGET_UTC" ]] && echo "recovery_target_time = '$TARGET_UTC'"
  echo "recovery_target_action = 'promote'"
  echo "recovery_target_timeline = 'latest'"
} >> "$DATA/postgresql.auto.conf"
touch "$DATA/recovery.signal"
[[ "${TEST_AS_USER:-}" == 1 ]] || chown -R "$PG_UID:$PG_UID" "$DATA"
chmod 700 "$DATA"

# Wacht tot een database klaar is met herstellen (niet meer in recovery en bereikbaar).
wait_recovered() { # <container>
  local waited=0
  while (( waited < RECOVERY_WAIT_SEC )); do
    if docker exec "$1" pg_isready -U postgres -h 127.0.0.1 >/dev/null 2>&1 \
       && [[ "$(docker exec "$1" psql -U postgres -d postgres -X -q -A -t -c 'SELECT pg_is_in_recovery()' 2>/dev/null | tr -d '[:space:]')" == f ]]; then return 0; fi
    [[ "$(docker inspect -f '{{.State.Running}}' "$1" 2>/dev/null || echo false)" == true ]] || return 1
    sleep 3; waited=$((waited + 3))
  done
  return 1
}

if [[ "$MODE" == test ]]; then
  docker network create --internal "$TEST_NETWORK" >/dev/null 2>&1 || die "Het wegwerpnetwerk kon niet worden gemaakt."
  docker run -d --name "$TEST_CONTAINER" --memory "$TEST_MEMORY" --memory-swap "$TEST_MEMORY" --network "$TEST_NETWORK" --cpus 1 \
    -v "$DATA:/var/lib/postgresql/data" -v "$WAL_DIR:/wal-archive:ro" -e POSTGRES_PASSWORD=wegwerp \
    "$IMAGE" postgres -c archive_mode=off -c shared_buffers=64MB -c fsync=off -c max_connections=10 >/dev/null 2>&1 || die "De wegwerpdatabase kon niet starten."
  wait_recovered "$TEST_CONTAINER" || die "Het herstel kwam niet klaar binnen $((RECOVERY_WAIT_SEC / 60)) minuten: $(docker logs --tail 3 "$TEST_CONTAINER" 2>&1 | tr -cd '[:print:]\n' | tr '\n' ' ' | head -c 200)"
  SEGMENTS="$(docker logs "$TEST_CONTAINER" 2>&1 | grep -c 'restored log file' || true)"
  check() { # <naam> <query: getal > 0>
    local value
    value="$(docker exec "$TEST_CONTAINER" psql -U postgres -d aquatech -X -q -A -t -c "$2" 2>/dev/null | head -n1 | tr -cd '0-9')"
    if [[ -n "$value" ]] && (( value > 0 )); then CHECKS+="${CHECKS:+,}{\"name\":\"$1\",\"value\":$value,\"ok\":true}"
    else CHECKS+="${CHECKS:+,}{\"name\":\"$1\",\"value\":${value:-0},\"ok\":false}"; FAILED_CHECKS=$((FAILED_CHECKS + 1)); fi
  }
  FAILED_CHECKS=0
  check "Schemaversie vastgelegd" "SELECT version FROM aquatech.schema_version"
  check "Organisaties aanwezig" "SELECT count(*) FROM aquatech.tenants"
  check "Actieve beheerder" "SELECT count(*) FROM aquatech.users WHERE role = 'beheerder' AND disabled = 0"
  if (( FAILED_CHECKS > 0 )); then die "Hersteld, maar $FAILED_CHECKS controle(s) gaven geen goed resultaat."; fi
  RESULT_STATE="geslaagd"
  RESULT_MESSAGE="Herstel uit $BASE_NAME plus $SEGMENTS WAL-segment(en) geslaagd${TARGET_UTC:+ tot $TARGET_UTC}."
  publish; log "$RESULT_MESSAGE"; exit 0
fi

# ---------- apply: echt herstellen ----------
(( YES == 1 )) || die "Zonder --yes wordt er niets hersteld (dit vervangt de huidige database)."
STAMP="$(date +%Y%m%d-%H%M%S)"
OLD="$PGDATA_DIR.voor-pitr-$STAMP"
log "Herstel tot ${TARGET_UTC:-het einde van het archief} met $BASE_NAME; de app en de database stoppen"
mkdir -p "$STATUS_DIR"
printf '{"since":"%s","version":""}\n' "$(now)" > "$STATUS_DIR/maintenance.json"
trap 'rm -f "$STATUS_DIR/maintenance.json"; cleanup' EXIT
docker compose stop aquatech >/dev/null 2>&1 || true
docker compose stop postgres >/dev/null 2>&1 || die "PostgreSQL stoppen mislukte; niets veranderd."
mv "$PGDATA_DIR" "$OLD" || die "De huidige pgdata verplaatsen mislukte; niets veranderd."
mv "$DATA" "$PGDATA_DIR" || { mv "$OLD" "$PGDATA_DIR"; docker compose up -d postgres aquatech >/dev/null 2>&1; die "De herstelde database neerzetten mislukte; de oude staat is teruggezet."; }
docker compose up -d postgres >/dev/null 2>&1
if wait_recovered "$PG_CONTAINER"; then
  # Na het promoveren horen de herstelinstellingen niet meer in de database te staan (latere basisback-ups nemen ze anders over).
  for setting in restore_command recovery_target_time recovery_target_action recovery_target_timeline; do
    docker exec "$PG_CONTAINER" psql -U postgres -d postgres -X -q -c "ALTER SYSTEM RESET $setting" >/dev/null 2>&1 || log "Waarschuwing: $setting kon niet worden gewist uit postgresql.auto.conf."
  done
  docker exec "$PG_CONTAINER" psql -U postgres -d postgres -X -q -c 'SELECT pg_reload_conf()' >/dev/null 2>&1 || true
  docker compose up -d aquatech >/dev/null 2>&1
  rm -f "$STATUS_DIR/maintenance.json"
  log "Klaar: de database is hersteld${TARGET_UTC:+ tot $TARGET_UTC}. De vorige stand staat nog in $OLD (verwijderen als alles klopt)."
  exit 0
fi
log "Het herstel slaagde niet; de oude database wordt teruggezet."
docker compose stop postgres >/dev/null 2>&1 || true
mv "$PGDATA_DIR" "$PGDATA_DIR.mislukt-pitr-$STAMP" && mv "$OLD" "$PGDATA_DIR"
docker compose up -d postgres aquatech >/dev/null 2>&1
die "Het herstel kwam niet klaar; de oude stand draait weer (mislukte poging: $PGDATA_DIR.mislukt-pitr-$STAMP)."
