#!/usr/bin/env bash
# Point-in-time recovery from the base backups and the WAL archive (structural gaps H-04), for the new stack: the app
# lives in schema hub of the shared database container (Melding: TAK-0204).
#
#   pitr-restore.sh test [--target "YYYY-MM-DD HH:MM"]     trial restore in a throw-away container (production untouched);
#                                                          writes update/status/pitr-test.json. The weekly timer runs this.
#   pitr-restore.sh apply [--target "YYYY-MM-DD HH:MM"] --yes     REAL restore: stop the app services of HUB_STACK (app,
#                                                          queue, scheduler; the edge shows its maintenance page) and the
#                                                          database, keep the current pgdata as pgdata.voor-pitr-<stamp>,
#                                                          put the restored database in place and start everything again.
#                                                          Without --target: up to the last archived segment.
#
# Times are Dutch time (Europe/Amsterdam). The restore takes the newest base backup from before the target and replays
# WAL (restore_command from wal-archive). Runs as root on apps01 (from the Proxmox host: `servertaken.sh pitr-test` or
# `servertaken.sh pitr-herstel`). A missing or damaged WAL file is refused before anything
# changes; WAL_GAP=toestaan (apply only) restores up to that file. Only for the test: APP_DIR, PG_CONTAINER, HUB_STACK, RECOVERY_WAIT_SEC, TEST_AS_USER.
set -uo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
PG_CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
HUB_STACK="${HUB_STACK:-hub-prod}"
APP_SCHEMA="${APP_SCHEMA:-hub}"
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

# One result file for the status overview (test mode only).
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

# TEST_AS_USER=1 (tests only) skips the root check and chown.
[[ "$(id -u)" -eq 0 || "${TEST_AS_USER:-}" == 1 ]] || die "dit script moet als root draaien."
[[ -s "$KEY_FILE" ]] || die "Geen hoofdsleutel."
ls "$BASE_DIR"/base-*.tar.gz.enc >/dev/null 2>&1 || die "Er is nog geen basisback-up (servertaak 024)."
[[ -d "$WAL_DIR" ]] || die "Er is geen WAL-archief."

# The target in UTC; without one, up to the end of the archive.
if [[ -n "$TARGET_INPUT" ]]; then
  TARGET_UTC="$(TZ=Europe/Amsterdam date -u -d "$TARGET_INPUT" '+%Y-%m-%d %H:%M:%S+00' 2>/dev/null)" || die "Ongeldige tijd: '$TARGET_INPUT' (gebruik JJJJ-MM-DD UU:MM)."
  target_epoch="$(TZ=Europe/Amsterdam date -d "$TARGET_INPUT" +%s)"
  (( target_epoch <= $(date +%s) )) || die "Het doel ligt in de toekomst."
fi

# Newest base backup from before the target (without one: the newest). It must pass the integrity check.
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

# The archive from that segment on must be complete and readable. PostgreSQL ends the replay at a missing or damaged file
# without an error, so everything after it would be lost without a word. A new timeline starts a new row. With a target
# only the files up to the first one written after it matter.
wal_next() { # <segment>: the next segment on the same timeline (16 MB segments: 256 per log file)
  local log=$((16#${1:8:8})) seg=$((16#${1:16:8} + 1))
  (( seg <= 255 )) || { seg=0; log=$((log + 1)); }
  printf '%s%08X%08X' "${1:0:8}" "$log" "$seg"
}
LAST_WAL=""; WAL_PROBLEM=""
if [[ -n "$START_WAL" ]]; then
  while IFS= read -r segment; do
    [[ "$segment" < "$START_WAL" ]] && continue
    if [[ -n "$LAST_WAL" && "${segment:0:8}" == "${LAST_WAL:0:8}" && "$segment" != "$(wal_next "$LAST_WAL")" ]]; then
      WAL_PROBLEM="WAL-bestand $(wal_next "$LAST_WAL") ontbreekt in het archief"; break
    fi
    gzip -t "$WAL_DIR/$segment.gz" 2>/dev/null || { WAL_PROBLEM="WAL-bestand $segment is beschadigd"; break; }
    LAST_WAL="$segment"
    if [[ -n "$TARGET_INPUT" ]] && (( $(stat -c %Y "$WAL_DIR/$segment.gz") > target_epoch )); then break; fi
  done < <(find "$WAL_DIR" -maxdepth 1 -type f -name '*.gz' -printf '%f\n' | sed -nE 's/^([0-9A-F]{24})\.gz$/\1/p' | sort)
fi
if [[ -n "$WAL_PROBLEM" ]]; then
  [[ "$MODE" == apply && "${WAL_GAP:-}" == toestaan ]] \
    || die "$WAL_PROBLEM; het herstel zou stoppen bij ${LAST_WAL:-$BASE_NAME}. Er is niets veranderd. Toch tot daar herstellen kan met WAL_GAP=toestaan."
  # The replay ends before the target: with a target set, PostgreSQL would refuse to start there.
  TARGET_UTC=""
  log "LET OP: $WAL_PROBLEM; hersteld wordt tot en met ${LAST_WAL:-$BASE_NAME}"
fi

IMAGE="$(docker inspect -f '{{.Config.Image}}' "$PG_CONTAINER" 2>/dev/null || echo postgres:17)"
PG_UID="$(docker exec "$PG_CONTAINER" id -u postgres 2>/dev/null || echo 999)"
WORK_DIR="$(mktemp -d "$APP_DIR/.pitr-work.XXXXXX")"
chmod 700 "$WORK_DIR"
DATA="$WORK_DIR/data"; mkdir -p "$DATA"

log "Basisback-up $BASE_NAME uitpakken"
decrypt < "$BASE_FILE" | gzip -dc | tar -xf - -C "$DATA" || die "Uitpakken van $BASE_NAME mislukte (schijfruimte?)."
mkdir -p "$DATA/pg_wal"
# A base backup of an earlier restored cluster can hold old recovery settings: remove them first, or this restore stops at the old target.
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

# The decisive lines of a failed recovery (FATAL/PANIC first; the last lines are only the shutdown).
recovery_error() {
  local logs lines
  logs="$(docker logs "$TEST_CONTAINER" 2>&1 | tr -cd '[:print:]\n')"
  lines="$(grep -E 'FATAL|PANIC|ERROR|DETAIL|HINT' <<<"$logs" | grep -Ev 'the database system is (starting up|shutting down)' | tail -n 4)"
  [[ -n "$lines" ]] || lines="$(tail -n 3 <<<"$logs")"
  tr '\n' ' ' <<<"$lines" | sed -E 's/[0-9-]{10} [0-9:.]+ [A-Z]+ \[[0-9]+\] //g' | head -c 400
}

# Waits until a database finished recovery (reachable and no longer in recovery).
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
    "$IMAGE" postgres -c archive_mode=off -c hot_standby=off -c shared_buffers=64MB -c fsync=off -c max_connections=10 >/dev/null 2>&1 \
    || die "De wegwerpdatabase kon niet starten."
  # hot_standby=off: with hot standby on, PostgreSQL aborts recovery when max_connections (and friends) are lower than on
  # production (60), which a small throw-away container is on purpose. Without it, nobody connects until the promotion.
  if ! wait_recovered "$TEST_CONTAINER"; then
    if [[ "$(docker inspect -f '{{.State.Running}}' "$TEST_CONTAINER" 2>/dev/null || echo false)" == true ]]; then
      die "Het herstel kwam niet klaar binnen $((RECOVERY_WAIT_SEC / 60)) minuten: $(recovery_error)"
    fi
    die "De wegwerpdatabase stopte tijdens het herstel: $(recovery_error)"
  fi
  # Without a target the replay must reach the end of the archive.
  if [[ -z "$TARGET_INPUT" && -n "$LAST_WAL" ]] && ! grep -q "restored log file \"$LAST_WAL\"" <<<"$(docker logs "$TEST_CONTAINER" 2>&1)"; then
    die "Het herstel stopte te vroeg: WAL-bestand $LAST_WAL is niet teruggespeeld."
  fi
  SEGMENTS="$(docker logs "$TEST_CONTAINER" 2>&1 | grep -c 'restored log file' || true)"
  check() { # <name> <query: number > 0>
    local value
    value="$(docker exec "$TEST_CONTAINER" psql -U postgres -d aquatech -X -q -A -t -c "$2" 2>/dev/null | head -n1 | tr -cd '0-9')"
    if [[ -n "$value" ]] && (( value > 0 )); then CHECKS+="${CHECKS:+,}{\"name\":\"$1\",\"value\":$value,\"ok\":true}"
    else CHECKS+="${CHECKS:+,}{\"name\":\"$1\",\"value\":${value:-0},\"ok\":false}"; FAILED_CHECKS=$((FAILED_CHECKS + 1)); fi
  }
  FAILED_CHECKS=0
  # The app's own schema must be complete: migrations recorded, organisations and users present.
  check "Migraties vastgelegd" "SELECT count(*) FROM $APP_SCHEMA.migrations"
  check "Organisaties aanwezig" "SELECT count(*) FROM $APP_SCHEMA.tenants"
  check "Gebruikers aanwezig" "SELECT count(*) FROM $APP_SCHEMA.users"
  if (( FAILED_CHECKS > 0 )); then die "Hersteld, maar $FAILED_CHECKS controle(s) gaven geen goed resultaat."; fi
  RESULT_STATE="geslaagd"
  RESULT_MESSAGE="Herstel uit $BASE_NAME plus $SEGMENTS WAL-segment(en) geslaagd${TARGET_UTC:+ tot $TARGET_UTC}."
  publish; log "$RESULT_MESSAGE"; exit 0
fi

# ---------- apply: real restore ----------
(( YES == 1 )) || die "Zonder --yes wordt er niets hersteld (dit vervangt de huidige database)."
STAMP="$(date +%Y%m%d-%H%M%S)"
OLD="$PGDATA_DIR.voor-pitr-$STAMP"
# The services of the new stack that use the database (running containers of HUB_STACK). They are stopped by id and
# started again by id, so nothing else of that stack changes; meanwhile the edge shows its maintenance page.
APP_IDS="$(for service in app queue scheduler; do
  docker ps -q --filter "label=com.docker.compose.project=$HUB_STACK" --filter "label=com.docker.compose.service=$service"
done | tr '\n' ' ')"
start_app() { [[ -z "${APP_IDS// /}" ]] || docker start $APP_IDS >/dev/null 2>&1 || log "Let op: de app-diensten van $HUB_STACK starten niet; zie docker ps -a."; }
log "Herstel tot ${TARGET_UTC:-het einde van het archief} met $BASE_NAME; de app en de database stoppen"
[[ -z "${APP_IDS// /}" ]] || docker stop $APP_IDS >/dev/null 2>&1 || true
docker compose stop postgres >/dev/null 2>&1 || { start_app; die "PostgreSQL stoppen mislukte; niets veranderd."; }
mv "$PGDATA_DIR" "$OLD" || { docker compose up -d postgres >/dev/null 2>&1; start_app; die "De huidige pgdata verplaatsen mislukte; niets veranderd."; }
mv "$DATA" "$PGDATA_DIR" || { mv "$OLD" "$PGDATA_DIR"; docker compose up -d postgres >/dev/null 2>&1; start_app; die "De herstelde database neerzetten mislukte; de oude staat is teruggezet."; }
docker compose up -d postgres >/dev/null 2>&1
if wait_recovered "$PG_CONTAINER"; then
  # After promotion the recovery settings must go (later base backups would carry them along).
  for setting in restore_command recovery_target_time recovery_target_action recovery_target_timeline; do
    docker exec "$PG_CONTAINER" psql -U postgres -d postgres -X -q -c "ALTER SYSTEM RESET $setting" >/dev/null 2>&1 || log "Waarschuwing: $setting kon niet worden gewist uit postgresql.auto.conf."
  done
  docker exec "$PG_CONTAINER" psql -U postgres -d postgres -X -q -c 'SELECT pg_reload_conf()' >/dev/null 2>&1 || true
  start_app
  log "Klaar: de database is hersteld${TARGET_UTC:+ tot $TARGET_UTC}. De vorige stand staat nog in $OLD (verwijderen als alles klopt)."
  exit 0
fi
log "Het herstel slaagde niet; de oude database wordt teruggezet."
docker compose stop postgres >/dev/null 2>&1 || true
mv "$PGDATA_DIR" "$PGDATA_DIR.mislukt-pitr-$STAMP" && mv "$OLD" "$PGDATA_DIR"
docker compose up -d postgres >/dev/null 2>&1
start_app
die "Het herstel kwam niet klaar; de oude stand draait weer (mislukte poging: $PGDATA_DIR.mislukt-pitr-$STAMP)."
