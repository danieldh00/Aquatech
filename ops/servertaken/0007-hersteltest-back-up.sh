#!/usr/bin/env bash
# Servertaak 0007 — wekelijkse hersteltest van de PostgreSQL-back-up met een app-controle (TAK-0059, ADR 0114).
# Doel:      bewijzen dat de nachtelijke dump echt terug te zetten is. Het script zet de nieuwste `hub-*.dump.enc` (van
#            pg-backup.sh, servertaak 0004) terug in een wegwerp-postgres (zelfde image als productie, geheugenlimiet, intern
#            netwerk zonder uitgang, opslag die met de container verdwijnt), vergelijkt tabellen, aantal migraties en rijtellingen
#            met productie, doet twee sanity-queries en start dan een wegwerp-app (zelfde image als de draaiende app) op de
#            teruggezette database: `php artisan migrate:status` moet slagen zonder openstaande migraties. De uitslag staat in
#            STACK_DIR/backups/hersteltest.json (root:82 0640, naast de spiegel van servertaak 0005). De app leest dat bestand
#            alleen-lezen: Beheer > Systeem > Back-ups toont het, Bewaking waarschuwt bij mislukt, waarschuwing of ouder dan 9 dagen.
#            Het script schrijft nooit in productie en raakt de bron-dumps niet aan.
# Gebruik:   sudo ops/servertaken/0007-hersteltest-back-up.sh hub-prod [--installeren]
#              --installeren  zet de systemd-units hub-hersteltest.service en .timer (zondag 03:30, Persistent) aan en draait
#                             daarna één keer.
#            Zonder optie: één keer testen (dat doet de timer).
# Vereist:   root; docker, openssl, flock; servertaak 0004 en 0005 gedraaid; de hoofdsleutel van de oude app in OLD_APP_DIR/secrets/master-key.
# Duur:      enkele minuten; de systemd-unit stopt na HERSTEL_TIMEOUT_SEC + 300 (standaard 2100 s).
# Idempotent: ja.
# Terugdraaien: `systemctl disable --now hub-hersteltest.timer`, de units in /etc/systemd/system weghalen en
#            STACK_DIR/backups/hersteltest.json wissen.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl flock sha256sum

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
SOURCE="$OLD_APP_DIR/backups/postgres"
KEY_FILE="${KEY_FILE:-$OLD_APP_DIR/secrets/master-key}"
PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
PROD_DB_NAME="${PROD_DB_NAME:-aquatech}"
SCHEMA="${DB_SCHEMA:-hub}"
TARGET="$STACK_DIR/backups"
RESULT="$TARGET/hersteltest.json"
APP_GID="${APP_GID:-82}"
TEST_MEMORY="${TEST_MEMORY:-768m}"
APP_MEMORY="${APP_MEMORY:-512m}"
ROW_TOLERANCE_PCT="${ROW_TOLERANCE_PCT:-25}"
ROW_TOLERANCE_MIN="${ROW_TOLERANCE_MIN:-20}"
HERSTEL_TIMEOUT_SEC="${HERSTEL_TIMEOUT_SEC:-1800}"

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  task="$REPO_DIR/ops/servertaken/0007-hersteltest-back-up.sh"
  cat >"$units/hub-hersteltest.service" <<UNIT
[Unit]
Description=AquaTech hersteltest van de back-up (servertaak 0007)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task hub-prod
TimeoutStartSec=$((HERSTEL_TIMEOUT_SEC + 300))
UNIT
  cat >"$units/hub-hersteltest.timer" <<UNIT
[Unit]
Description=Wekelijkse hersteltest van de back-up
[Timer]
OnCalendar=Sun *-*-* 03:30:00
Persistent=true
Unit=hub-hersteltest.service
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now hub-hersteltest.timer
  log "unit hub-hersteltest.timer staat aan (zondag 03:30)"
fi

[ -d "$TARGET" ] && [ ! -L "$TARGET" ] || die "$TARGET ontbreekt of is een symlink; draai eerst 0005"
[ -d "$SOURCE" ] && [ ! -L "$SOURCE" ] || die "geen back-upmap $SOURCE (draai eerst pg-backup.sh, servertaak 0004)"
exec 9>"$STACK_DIR/.hersteltest.lock"
flock -n 9 || { log "er loopt al een hersteltest; overslaan"; exit 0; }

WORK_DIR="$(mktemp -d)"
TEST_CONTAINER="hub-hersteltest-db-$$"
APP_CONTAINER="hub-hersteltest-app-$$"
TEST_NETWORK="hub-hersteltest-net-$$"
STARTED_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
BACKUP_NAME=""; BACKUP_AT=""; TABLES_BACKUP=0; TABLES_PROD=0; MIG_BACKUP=0; MIG_PROD=0
CHECKS=""; NOTES=""

cleanup() {
  docker rm -f -v "$APP_CONTAINER" >/dev/null 2>&1 || true
  docker rm -f -v "$TEST_CONTAINER" >/dev/null 2>&1 || true
  docker network rm "$TEST_NETWORK" >/dev/null 2>&1 || true
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

# Tekst veilig voor in JSON: geen aanhalingstekens, backslashes of stuurtekens, hoogstens 300 tekens.
json_text() { printf '%s' "$1" | tr -d '"\\' | tr '[:cntrl:]' ' ' | head -c 300; }

# Schrijft hersteltest.json in één keer (tijdelijk bestand + mv), nooit door een symlink.
publish() { # <state> <melding> <finished>
  local tmp="$TARGET/.hersteltest.nieuw"
  rm -f "$tmp"
  printf '{"state":"%s","started_at":"%s","finished_at":"%s","backup_name":"%s","backup_at":"%s","message":"%s","checks":[%s],"tables":{"backup":%d,"production":%d},"migrations":{"backup":%d,"production":%d}}\n' \
    "$1" "$STARTED_AT" "$3" "$(json_text "$BACKUP_NAME")" "$BACKUP_AT" "$(json_text "$2")" "$CHECKS" \
    "$TABLES_BACKUP" "$TABLES_PROD" "$MIG_BACKUP" "$MIG_PROD" >"$tmp"
  chown "root:$APP_GID" "$tmp"
  chmod 0640 "$tmp"
  mv -f "$tmp" "$RESULT"
}

finish() { # <state> <melding>
  publish "$1" "$2" "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  log "hersteltest: $1. $2"
  [ "$1" = mislukt ] && exit 1
  exit 0
}

# Voegt een controle toe aan de lijst; een mislukte controle telt mee voor de uitslag.
FAILED_CHECKS=0
check() { # <naam> <0|1 goed>
  CHECKS+="${CHECKS:+,}{\"name\":\"$(json_text "$1")\",\"ok\":$([ "$2" = 1 ] && echo true || echo false)}"
  [ "$2" = 1 ] || FAILED_CHECKS=$((FAILED_CHECKS + 1))
}

publish bezig "De hersteltest loopt." ""
# De timeout hoort bij de systemd-unit (TimeoutStartSec); die stuurt TERM, dan melden we een mislukte run en ruimen op.
trap 'finish mislukt "De hersteltest is afgebroken (time-out of stop) na $((HERSTEL_TIMEOUT_SEC / 60)) minuten of eerder."' TERM

[ -s "$KEY_FILE" ] || finish mislukt "Geen hoofdsleutel; de back-up kan niet worden geopend."
[ "$(docker inspect -f '{{.State.Health.Status}}' "$PROD_DB_CONTAINER" 2>/dev/null || true)" = healthy ] \
  || finish mislukt "De productie-database draait niet (healthy); vergelijken is niet mogelijk."

BACKUP_FILE="$(ls -1t "$SOURCE"/hub-*.dump.enc 2>/dev/null | head -n1 || true)"
[ -n "$BACKUP_FILE" ] || finish mislukt "Er staat geen hub-*.dump.enc in backups/postgres; de dagelijkse back-up (servertaak 0004) levert niets op."
[ -f "$BACKUP_FILE" ] && [ ! -L "$BACKUP_FILE" ] || finish mislukt "De nieuwste back-up is geen gewoon bestand (symlink?)."
BACKUP_NAME="$(basename "$BACKUP_FILE")"
BACKUP_AT="$(date -u -d "@$(stat -c %Y "$BACKUP_FILE")" +%Y-%m-%dT%H:%M:%SZ)"
AGE_HOURS=$(( ($(date +%s) - $(stat -c %Y "$BACKUP_FILE")) / 3600 ))
(( AGE_HOURS <= 168 )) || finish mislukt "De nieuwste dump ($BACKUP_NAME) is $((AGE_HOURS / 24)) dagen oud; de dagelijkse back-up lijkt stil te staan."
(( AGE_HOURS <= 36 )) || NOTES+="De nieuwste dump is $AGE_HOURS uur oud (verwacht: elke nacht een nieuwe). "

decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE" <"$BACKUP_FILE"; }

# Integriteit (pg-backup.sh): een bestaande .hmac moet kloppen.
if [ -f "$BACKUP_FILE.hmac" ] && [ ! -L "$BACKUP_FILE.hmac" ]; then
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
  mac_now="$(openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$BACKUP_FILE" | cut -d' ' -f1)"
  [ -n "$mac_now" ] && [ "$mac_now" = "$(tr -d '[:space:]' <"$BACKUP_FILE.hmac")" ] \
    || finish mislukt "De integriteitscontrole (HMAC) van de back-up klopt niet: het bestand is gewijzigd of beschadigd, of de hoofdsleutel is anders."
else
  NOTES+="Deze back-up heeft geen integriteitscontrole (.hmac). "
fi

IMAGE="$(docker inspect -f '{{.Config.Image}}' "$PROD_DB_CONTAINER" 2>/dev/null || echo postgres:17)"
docker network create --internal "$TEST_NETWORK" >/dev/null 2>"$WORK_DIR/net.err" \
  || finish mislukt "Het wegwerpnetwerk kon niet worden gemaakt: $(head -c 200 "$WORK_DIR/net.err")"
docker run -d --name "$TEST_CONTAINER" --memory "$TEST_MEMORY" --memory-swap "$TEST_MEMORY" --network "$TEST_NETWORK" --network-alias db --cpus 1 \
  -e POSTGRES_PASSWORD=wegwerp -e POSTGRES_HOST_AUTH_METHOD=trust \
  "$IMAGE" postgres -c shared_buffers=64MB -c fsync=off -c synchronous_commit=off -c full_page_writes=off -c max_connections=10 >/dev/null 2>"$WORK_DIR/run.err" \
  || finish mislukt "De testcontainer kon niet starten: $(head -c 200 "$WORK_DIR/run.err")"
ready=0
for _ in $(seq 1 60); do
  docker exec "$TEST_CONTAINER" pg_isready -U postgres -h 127.0.0.1 >/dev/null 2>&1 && { ready=1; break; }
  sleep "${READY_POLL_SEC:-2}"
done
[ "$ready" = 1 ] || finish mislukt "De testcontainer werd niet gereed binnen 2 minuten."
test_psql() { docker exec -i "$TEST_CONTAINER" psql -U postgres -d postgres -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
prod_psql() { docker exec -i "$PROD_DB_CONTAINER" psql -U postgres -d "$PROD_DB_NAME" -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
# De dump verwijst naar de rollen van de app; die moeten bestaan, ze krijgen hier geen rechten of wachtwoord.
test_psql -c "CREATE ROLE app NOLOGIN; CREATE ROLE app_migrate NOLOGIN;" >/dev/null 2>&1 || true

# ---------- Terugzetten ----------
decrypt >/dev/null 2>&1 || finish mislukt "De back-up is niet te ontsleutelen (andere hoofdsleutel?)."
# pg_restore -l stopt na de inhoudsopgave; eerst de uitvoer opvangen, anders breekt pipefail op een gesloten pijp.
contents="$( { decrypt 2>/dev/null || true; } | docker exec -i "$TEST_CONTAINER" pg_restore -l 2>"$WORK_DIR/list.err" || true )"
grep -q ' TABLE ' <<<"$contents" || finish mislukt "De back-up bevat geen tabellen."
decrypt | docker exec -i "$TEST_CONTAINER" pg_restore -U postgres -d postgres --no-owner --no-acl 2>"$WORK_DIR/restore.err" >/dev/null
errors="$(grep -c 'pg_restore: error' "$WORK_DIR/restore.err" || true)"
(( errors == 0 )) || finish mislukt "Terugzetten gaf $errors fout(en): $(grep 'pg_restore: error' "$WORK_DIR/restore.err" | head -n2 | tr '\n' ' ')"
check "Dump teruggezet zonder fouten" 1

# ---------- Vergelijken met productie ----------
TABLE_QUERY="SELECT table_name FROM information_schema.tables WHERE table_schema = '$SCHEMA' AND table_type = 'BASE TABLE' ORDER BY 1"
test_psql -c "$TABLE_QUERY" >"$WORK_DIR/tables.test" 2>/dev/null || finish mislukt "De tabellen van de teruggezette database konden niet worden gelezen."
prod_psql -c "$TABLE_QUERY" >"$WORK_DIR/tables.prod" 2>/dev/null || finish mislukt "De tabellen van de productie-database konden niet worden gelezen."
TABLES_BACKUP="$(wc -l <"$WORK_DIR/tables.test")"; TABLES_PROD="$(wc -l <"$WORK_DIR/tables.prod")"
(( TABLES_BACKUP > 0 )) || finish mislukt "De teruggezette database heeft geen tabellen."
missing="$(comm -13 "$WORK_DIR/tables.test" "$WORK_DIR/tables.prod" | wc -l)"
if (( missing == 0 )); then check "Alle productietabellen staan in de back-up" 1
else check "Alle productietabellen staan in de back-up" 0; NOTES+="$missing tabel(len) bestaan in productie en niet in de back-up. "; fi

MIG_BACKUP="$(test_psql -c "SELECT count(*) FROM $SCHEMA.migrations" 2>/dev/null | head -n1 | tr -cd '0-9')"; MIG_BACKUP="${MIG_BACKUP:-0}"
MIG_PROD="$(prod_psql -c "SELECT count(*) FROM $SCHEMA.migrations" 2>/dev/null | head -n1 | tr -cd '0-9')"; MIG_PROD="${MIG_PROD:-0}"
(( MIG_BACKUP > 0 )) || finish mislukt "De teruggezette database heeft geen migratiegeschiedenis."
(( MIG_BACKUP <= MIG_PROD )) || finish mislukt "De back-up heeft meer migraties ($MIG_BACKUP) dan productie ($MIG_PROD)."
if (( MIG_BACKUP < MIG_PROD )); then check "Migratiestand gelijk aan productie" 0; NOTES+="De back-up is van een oudere migratiestand ($MIG_BACKUP, productie $MIG_PROD). "
else check "Migratiestand gelijk aan productie" 1; fi

COUNT_QUERY="SELECT table_name || '|' || (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM $SCHEMA.%I', table_name), false, true, '')))[1]::text FROM information_schema.tables WHERE table_schema = '$SCHEMA' AND table_type = 'BASE TABLE' ORDER BY 1"
test_psql -c "$COUNT_QUERY" >"$WORK_DIR/counts.test" 2>/dev/null || finish mislukt "De rijtellingen van de teruggezette database konden niet worden gelezen."
prod_psql -c "$COUNT_QUERY" >"$WORK_DIR/counts.prod" 2>/dev/null || finish mislukt "De rijtellingen van productie konden niet worden gelezen."
deviating=0
while IFS='|' read -r table prod_rows; do
  [[ "$table" =~ ^[a-z0-9_]+$ && "$prod_rows" =~ ^[0-9]+$ ]] || continue
  test_rows="$(grep -m1 "^$table|" "$WORK_DIR/counts.test" | cut -d'|' -f2)"
  [[ "$test_rows" =~ ^[0-9]+$ ]] || continue
  margin=$(( prod_rows * ROW_TOLERANCE_PCT / 100 )); (( margin < ROW_TOLERANCE_MIN )) && margin=$ROW_TOLERANCE_MIN
  (( test_rows + margin < prod_rows || test_rows > prod_rows + margin )) && deviating=$((deviating + 1))
done <"$WORK_DIR/counts.prod"
if (( deviating == 0 )); then check "Rijtellingen binnen de marge van productie" 1
else check "Rijtellingen binnen de marge van productie" 0; NOTES+="$deviating tabel(len) met een afwijkend aantal rijen. "; fi

for pair in "users:Gebruikers aanwezig" "migrations:Migratiegeschiedenis aanwezig"; do
  value="$(test_psql -c "SELECT count(*) FROM $SCHEMA.${pair%%:*}" 2>/dev/null | head -n1 | tr -cd '0-9')"
  if [ -n "$value" ] && (( value > 0 )); then check "${pair#*:}" 1; else check "${pair#*:}" 0; fi
done

# ---------- De app zelf op de teruggezette gegevens ----------
APP_IMAGE="$(env_get APP_IMAGE "$STACK_DIR/images.env" 2>/dev/null || true)"
if [ -z "$APP_IMAGE" ]; then
  check "App start op de teruggezette database" 0; NOTES+="Geen app-image gevonden in images.env; app-controle overgeslagen. "
else
  app_out="$(docker run --rm --name "$APP_CONTAINER" --memory "$APP_MEMORY" --network "$TEST_NETWORK" \
    -e APP_ENV=production -e APP_KEY="base64:$(openssl rand -base64 32)" -e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_PORT=5432 \
    -e DB_DATABASE=postgres -e DB_USERNAME=postgres -e DB_PASSWORD=wegwerp -e DB_SCHEMA="$SCHEMA" -e DB_SSLMODE=disable \
    "$APP_IMAGE" php artisan migrate:status --no-interaction 2>&1)" && app_ok=1 || app_ok=0
  if [ "$app_ok" = 1 ] && ! grep -qi 'pending' <<<"$app_out"; then check "App start op de teruggezette database en ziet alle migraties" 1
  else
    check "App start op de teruggezette database en ziet alle migraties" 0
    finish mislukt "De app start niet op de teruggezette database: $(printf '%s' "$app_out" | tail -n 2 | tr '\n' ' ')"
  fi
fi

(( FAILED_CHECKS == 0 )) || finish waarschuwing "Teruggezet, maar: $NOTES"
[ -z "$NOTES" ] || finish waarschuwing "Teruggezet, maar: $NOTES"
finish geslaagd "Back-up $BACKUP_NAME teruggezet: $TABLES_BACKUP tabellen, $MIG_BACKUP migraties; de app startte erop."
