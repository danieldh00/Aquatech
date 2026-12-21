#!/usr/bin/env bash
# Servertaak 0007 — weekly restore test: the WHOLE new stack brought up bare from a backup (TAK-0059, TAK-0182,
# ADR 0114, ADR 0156).
# Doel:      prove that the system can be brought back from a backup alone, and measure how long that takes from blank
#            to live. The script takes the newest physical backup (chain of servertaak 0009: full + incremental,
#            combined with pg_combinebackup; without a chain the newest nightly dump of pg-backup.sh), and starts a
#            separate compose project `hub-hersteltest` with the production images: db on the restored data, migrate,
#            app, ssr, web, queue and scheduler (compose.hersteltest.yaml: every network internal, so nothing can reach
#            the internet: no mail, payments, carriers, accounting or Google; mail goes to the log on top of that).
#            Then it waits until everything is healthy, runs smoke checks (/up, login page, shop page via Vue SSR,
#            pending migrations, row counts against production, users present) and removes the project again.
#            Every step is timed. The outcome goes into STACK_DIR/backups/hersteltest.json (root:82 0640) with a history
#            of 52 runs; the app shows it (Beheer > Systeem > Back-ups, Excel report) and Bewaking warns on a failure,
#            a skip, an overdue test or a slow start. Before starting, the free memory is checked: below
#            HERSTEL_MIN_FREE_MB the test is skipped with a warning, so production never runs short.
#            Production is only read; source backups are never changed.
# Gebruik:   sudo ops/servertaken/0007-hersteltest-back-up.sh hub-prod [--installeren]
#              --installeren  installs the unit hub-hersteltest.service (servertaak 0009 starts it on the schedule of
#                             the app or on "Nu testen") and runs once.
#            Without option: one test.
# Vereist:   root; docker (compose plugin), openssl, flock, tar; servertaken 0001, 0004 and 0005 done, 0009 for the
#            physical chain; the master key in OLD_APP_DIR/secrets/master-key.
# Duur:      a few minutes; the unit stops after HERSTEL_TIMEOUT_SEC + 300 (default 2100 s).
# Idempotent: yes; a leftover test project is removed first.
# Terugdraaien: `systemctl disable --now hub-hersteltest.service`, the unit in /etc/systemd/system removed,
#            STACK_DIR/backups/hersteltest.json and .hersteltest-historie removed.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker openssl flock sha256sum tar
source "$(dirname "$0")/back-up-lib.sh"

TARGET="$MIRROR_DIR"
RESULT="$TARGET/hersteltest.json"
HISTORY="$TARGET/.hersteltest-historie"
HISTORY_MAX=52
TRIGGER_FILE="$STACK_DIR/.hersteltest-aanleiding"
PROJECT=hub-hersteltest
ROW_TOLERANCE_PCT="${ROW_TOLERANCE_PCT:-25}"
ROW_TOLERANCE_MIN="${ROW_TOLERANCE_MIN:-20}"
HERSTEL_TIMEOUT_SEC="${HERSTEL_TIMEOUT_SEC:-1800}"
HERSTEL_MIN_FREE_MB="${HERSTEL_MIN_FREE_MB:-2500}"
BOOT_MAX_SEC="${BOOT_MAX_SEC:-900}"
WAIT_SEC="${WAIT_SEC:-600}"

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  task="$REPO_DIR/ops/servertaken/0007-hersteltest-back-up.sh"
  cat >"$units/hub-hersteltest.service" <<UNIT
[Unit]
Description=AquaTech hersteltest: volledig systeem uit de back-up (servertaak 0007)
[Service]
Type=oneshot
Environment=OLD_APP_DIR=$OLD_APP_DIR
ExecStart=/usr/bin/env bash $task hub-prod
TimeoutStartSec=$((HERSTEL_TIMEOUT_SEC + 300))
UNIT
  # The fixed Sunday timer of the first version is replaced by the schedule in the app (servertaak 0009).
  systemctl disable --now hub-hersteltest.timer >/dev/null 2>&1 || true
  rm -f "$units/hub-hersteltest.timer"
  systemctl daemon-reload
  log "unit hub-hersteltest.service staat klaar (gestart door servertaak 0009)"
fi

[ -d "$TARGET" ] && [ ! -L "$TARGET" ] || die "$TARGET ontbreekt of is een symlink; draai eerst 0005"
exec 9>"$STACK_DIR/.hersteltest.lock"
flock -n 9 || { log "er loopt al een hersteltest; overslaan"; exit 0; }

TRIGGER=gepland
if [ -f "$TRIGGER_FILE" ] && [ ! -L "$TRIGGER_FILE" ]; then
  [ "$(head -c 20 "$TRIGGER_FILE" | tr -cd 'a-z')" = handmatig ] && TRIGGER=handmatig
  rm -f "$TRIGGER_FILE"
fi

WORK="$(mktemp -d "$STACK_DIR/.hersteltest-XXXXXX")"; chmod 700 "$WORK"
STARTED_AT="$(now_utc)"
KIND=""; BACKUP_NAME=""; BACKUP_AT=""; TABLES_BACKUP=0; TABLES_PROD=0; MIG_BACKUP=0; MIG_PROD=0
CHECKS=""; NOTES=""; STEPS=""; TOTAL=0; FAILED_CHECKS=0; COMPOSE_FILES=()

# docker compose for the test project: production images and secrets, own name, database `db`, mail to the log.
test_compose() {
  STACK_NAME="$PROJECT" DB_HOST=db MAIL_MAILER=log MAIL_ALWAYS_TO="" SECRETS_DIR="$WORK/secrets" \
    HERSTEL_PGDATA="$WORK/pgdata" HERSTEL_DB_IMAGE="$(pg_image)" \
    docker compose -p "$PROJECT" "${COMPOSE_FILES[@]}" --env-file "$STACK_DIR/.env" --env-file "$STACK_DIR/images.env" "$@"
}

cleanup() {
  if [ "${#COMPOSE_FILES[@]}" -gt 0 ]; then test_compose down -v --remove-orphans --timeout 20 >/dev/null 2>&1 || true; fi
  rm -rf "$WORK"
}
trap cleanup EXIT

# One step: name, seconds, ok. Steps that count for "blank to live" add to TOTAL.
STEP_STARTED=0
step_begin() { STEP_STARTED="$(date +%s)"; }
step_end() { # <name> <ok 0|1> [counts for total: 1]
  local seconds=$(( $(date +%s) - STEP_STARTED ))
  STEPS+="${STEPS:+,}{\"name\":\"$(json_text "$1")\",\"seconds\":$seconds,\"ok\":$([ "$2" = 1 ] && echo true || echo false)}"
  [ "${3:-0}" = 1 ] && TOTAL=$((TOTAL + seconds))
  return 0
}

check() { # <name> <0|1 good>
  CHECKS+="${CHECKS:+,}{\"name\":\"$(json_text "$1")\",\"ok\":$([ "$2" = 1 ] && echo true || echo false)}"
  [ "$2" = 1 ] || FAILED_CHECKS=$((FAILED_CHECKS + 1))
}

# The run as one JSON object.
run_json() { # <state> <message> <finished>
  printf '{"state":"%s","trigger":"%s","kind":"%s","started_at":"%s","finished_at":"%s","backup_name":"%s","backup_at":"%s","message":"%s","total_seconds":%d,"steps":[%s],"checks":[%s],"tables":{"backup":%d,"production":%d},"migrations":{"backup":%d,"production":%d}}' \
    "$1" "$TRIGGER" "$KIND" "$STARTED_AT" "$3" "$(json_text "$BACKUP_NAME")" "$BACKUP_AT" "$(json_text "$2")" "$TOTAL" "$STEPS" "$CHECKS" \
    "$TABLES_BACKUP" "$TABLES_PROD" "$MIG_BACKUP" "$MIG_PROD"
}

# Writes hersteltest.json in one go (the run first, then the history newest first), never through a symlink.
publish() { # <state> <message> <finished>
  local tmp="$TARGET/.hersteltest.nieuw" run history=""
  run="$(run_json "$1" "$2" "$3")"
  if [ -n "$3" ]; then
    { printf '%s\n' "$run"; [ -f "$HISTORY" ] && [ ! -L "$HISTORY" ] && head -n $((HISTORY_MAX - 1)) "$HISTORY"; } >"$HISTORY.nieuw"
    mv -f "$HISTORY.nieuw" "$HISTORY"; chmod 600 "$HISTORY"
  fi
  [ -f "$HISTORY" ] && [ ! -L "$HISTORY" ] && history="$(paste -sd, "$HISTORY")"
  rm -f "$tmp"
  printf '{"run":%s,"history":[%s]}\n' "$run" "$history" >"$tmp"
  chown "root:$APP_GID" "$tmp"
  chmod 0640 "$tmp"
  mv -f "$tmp" "$RESULT"
}

finish() { # <state> <message>
  publish "$1" "$2" "$(now_utc)"
  log "hersteltest: $1. $2"
  [ "$1" = mislukt ] && exit 1
  exit 0
}

publish bezig "De hersteltest loopt." ""
trap 'finish mislukt "De hersteltest is afgebroken (time-out of stop) na hoogstens $((HERSTEL_TIMEOUT_SEC / 60)) minuten."' TERM

# ---------- 1. Room on the server ----------
step_begin
free_mb="$(free_memory_mb)"
if [[ "$free_mb" =~ ^[0-9]+$ ]] && (( free_mb < HERSTEL_MIN_FREE_MB )); then
  step_end "Vrij geheugen controleren (${free_mb} MB)" 0
  finish overgeslagen "Overgeslagen: maar $free_mb MB vrij geheugen (nodig: $HERSTEL_MIN_FREE_MB MB). Productie gaat voor; de test volgt bij de volgende ronde."
fi
step_end "Vrij geheugen controleren (${free_mb:-?} MB)" 1
# The decrypted parts and the combined database must fit with room to spare (Melding: TAK-0186).
step_begin
newest="$(newest_physical)"
if [ -n "$newest" ]; then
  need_kb="$(estimate_restore_kb "$newest")"
else
  newest_dump="$(ls -1t "$DUMP_DIR"/hub-*.dump.enc 2>/dev/null | head -n1 || true)"
  need_kb=$(( $(file_kb "${newest_dump:-/nonexistent}") * 4 ))
fi
SPACE_ERROR=""
if ! enough_space_for "$need_kb" "$STACK_DIR" "de hersteltest"; then
  step_end "Vrije schijfruimte controleren" 0
  finish overgeslagen "Overgeslagen: $SPACE_ERROR. Maak ruimte (servertaak 0010); de test volgt bij de volgende ronde."
fi
step_end "Vrije schijfruimte controleren (nodig ongeveer $(( need_kb / 1024 )) MB)" 1
[ -s "$KEY_FILE" ] || finish mislukt "Geen hoofdsleutel; de back-up kan niet worden geopend."
prod_healthy || finish mislukt "De productie-database draait niet (healthy); vergelijken is niet mogelijk."
[ -f "$STACK_DIR/images.env" ] || finish mislukt "Geen images.env: onbekend welke versie van de app moet starten."
# A project left by a killed run.
COMPOSE_FILES=(-f "$OPS_DIR/compose.yaml" -f "$OPS_DIR/compose.db.yaml" -f "$OPS_DIR/compose.hersteltest.yaml")
install -d -m 0700 "$WORK/secrets"
install -d -m 0755 "$WORK/update" "$WORK/update/status" "$WORK/update/request" "$WORK/backups" "$WORK/wal-spool"   # mounted by compose.db.yaml (next to secrets)
for name in app_key db_migrate_password db_app_password; do
  install -m 0444 "$STACK_DIR/secrets/$name" "$WORK/secrets/$name" 2>/dev/null || finish mislukt "Geheim $name van de stack ontbreekt."
done
: >"$WORK/secrets/graph_client_secret"; chmod 0444 "$WORK/secrets/graph_client_secret"
( umask 077; openssl rand -hex 24 >"$WORK/secrets/db_superuser_password" ); chmod 0444 "$WORK/secrets/db_superuser_password"
test_compose down -v --remove-orphans --timeout 10 >/dev/null 2>&1 || true

# ---------- 2. Fetch the backup ----------
step_begin
CHAIN="$(newest_physical)"
if [ -n "$CHAIN" ]; then
  KIND=keten; BACKUP_NAME="$CHAIN"
  name="${CHAIN#*/}"; BACKUP_AT="$(date -u -d "@$(TZ=Europe/Amsterdam date -d "${name:0:4}-${name:4:2}-${name:6:2} ${name:9:2}:${name:11:2}:${name:13:2}" +%s)" +%Y-%m-%dT%H:%M:%SZ)"
  COMBINE_ERROR=""
  extract_chain "$CHAIN" "$WORK" || { step_end "Back-up ophalen en ontsleutelen" 0 1; finish mislukt "Back-up ophalen mislukte: $COMBINE_ERROR."; }
  step_end "Back-up ophalen en ontsleutelen ($(chain_until "$CHAIN" | wc -l) delen)" 1 1
else
  KIND=dump
  BACKUP_FILE="$(ls -1t "$DUMP_DIR"/hub-*.dump.enc 2>/dev/null | head -n1 || true)"
  [ -n "$BACKUP_FILE" ] || { step_end "Back-up ophalen en ontsleutelen" 0 1; finish mislukt "Geen back-up gevonden: geen keten (servertaak 0009) en geen hub-*.dump.enc."; }
  BACKUP_NAME="$(basename "$BACKUP_FILE")"
  BACKUP_AT="$(date -u -d "@$(stat -c %Y "$BACKUP_FILE")" +%Y-%m-%dT%H:%M:%SZ)"
  NOTES+="Nog geen fysieke back-upketen; getest met de nachtelijke dump. "
  SOURCE_ERROR=""
  verify_dump "$BACKUP_FILE" "$WORK" || { step_end "Back-up ophalen en ontsleutelen" 0 1; finish mislukt "$SOURCE_ERROR"; }
  [ -z "${SOURCE_NOTE:-}" ] || NOTES+="$SOURCE_NOTE "
  step_end "Back-up ophalen en ontsleutelen" 1 1
fi
age_hours=$(( ($(date +%s) - $(date -d "$BACKUP_AT" +%s)) / 3600 ))
(( age_hours <= 192 )) || finish mislukt "De nieuwste back-up ($BACKUP_NAME) is $((age_hours / 24)) dagen oud; het back-upschema lijkt stil te staan."
(( age_hours <= 36 )) || NOTES+="De nieuwste back-up is $age_hours uur oud. "

# ---------- 3. Restore the database ----------
step_begin
if [ "$KIND" = keten ]; then
  COMPOSE_FILES+=(-f "$OPS_DIR/compose.hersteltest-keten.yaml")
  combine_parts "$WORK" "$WORK/pgdata" || { step_end "Database terugzetten" 0 1; finish mislukt "Database terugzetten mislukte: $COMBINE_ERROR."; }
  test_compose up -d --wait --wait-timeout "$WAIT_SEC" db >/dev/null 2>"$WORK/db.err" \
    || { step_end "Database terugzetten" 0 1; finish mislukt "De database startte niet op de back-up: $(tail -c 200 "$WORK/db.err")"; }
else
  test_compose up -d --wait --wait-timeout "$WAIT_SEC" db >/dev/null 2>"$WORK/db.err" \
    || { step_end "Database terugzetten" 0 1; finish mislukt "De lege database startte niet: $(tail -c 200 "$WORK/db.err")"; }
  grep -v " SCHEMA - $SCHEMA " "$WORK/bron.lijst" >"$WORK/herstel.lijst"
  test_db="$(test_compose ps -q db)"
  docker cp "$WORK/bron.dump" "$test_db:/tmp/herstel.dump" >/dev/null 2>&1 && docker cp "$WORK/herstel.lijst" "$test_db:/tmp/herstel.lijst" >/dev/null 2>&1 \
    && docker exec "$test_db" pg_restore -U postgres -d "$PROD_DB_NAME" --role=app_migrate --no-owner --no-acl --exit-on-error -L /tmp/herstel.lijst /tmp/herstel.dump >/dev/null 2>"$WORK/restore.err" \
    || { step_end "Database terugzetten" 0 1; finish mislukt "Terugzetten van de dump mislukte: $(grep -m2 error "$WORK/restore.err" | tr '\n' ' ' | head -c 200)"; }
fi
step_end "Database terugzetten" 1 1
check "Database teruggezet zonder fouten" 1

# ---------- 4. Start the whole system ----------
step_begin
if ! test_compose up -d --wait --wait-timeout "$WAIT_SEC" >/dev/null 2>"$WORK/up.err"; then
  step_end "Containers starten tot gezond" 0 1
  unhealthy="$(test_compose ps --format '{{.Service}} {{.Status}}' 2>/dev/null | grep -v -i healthy | tr '\n' ';' | head -c 200)"
  finish mislukt "Het systeem werd niet gezond binnen $((WAIT_SEC / 60)) minuten. ${unhealthy:-$(tail -c 200 "$WORK/up.err")}"
fi
step_end "Containers starten tot gezond (db, migrate, app, ssr, web, queue, scheduler)" 1 1

# ---------- 5. Smoke checks ----------
step_begin
web_ok() { test_compose exec -T web wget -qO /dev/null "http://127.0.0.1:8080$1" >/dev/null 2>&1; }
if web_ok /up; then check "Gezondheidscontrole /up via nginx, PHP en database" 1; else check "Gezondheidscontrole /up via nginx, PHP en database" 0; fi
if web_ok /app/login; then check "Inlogpagina van de app" 1; else check "Inlogpagina van de app" 0; fi
if web_ok /test/; then check "Winkelpagina via Vue SSR" 1; else check "Winkelpagina via Vue SSR" 0; NOTES+="De winkelpagina (Vue SSR) gaf geen 200. "; fi
step_end "Rooktests (/up, inlogpagina, winkel)" "$([ "$FAILED_CHECKS" = 0 ] && echo 1 || echo 0)" 1
grep -q '"name":"Gezondheidscontrole[^}]*"ok":false' <<<"$CHECKS" && finish mislukt "Het systeem startte, maar /up antwoordt niet: de app is niet bruikbaar."
grep -q '"name":"Inlogpagina[^}]*"ok":false' <<<"$CHECKS" && finish mislukt "Het systeem startte, maar de inlogpagina antwoordt niet."

step_begin
app_status="$(test_compose exec -T app php artisan migrate:status --no-interaction 2>&1)" && app_rc=0 || app_rc=1
if [ "$app_rc" = 0 ] && ! grep -qi 'pending' <<<"$app_status"; then check "Alle migraties gedraaid" 1
else check "Alle migraties gedraaid" 0; NOTES+="Er staan migraties open op de teruggezette database. "; fi

test_psql() { test_compose exec -T db psql -U postgres -d "$PROD_DB_NAME" -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
TABLE_QUERY="SELECT table_name FROM information_schema.tables WHERE table_schema = '$SCHEMA' AND table_type = 'BASE TABLE' ORDER BY 1"
test_psql -c "$TABLE_QUERY" >"$WORK/tables.test" 2>/dev/null || true
prod_psql -c "$TABLE_QUERY" >"$WORK/tables.prod" 2>/dev/null || true
TABLES_BACKUP="$(grep -c . "$WORK/tables.test" || true)"; TABLES_PROD="$(grep -c . "$WORK/tables.prod" || true)"
missing="$(comm -13 "$WORK/tables.test" "$WORK/tables.prod" | grep -c . || true)"
if (( TABLES_BACKUP > 0 && missing == 0 )); then check "Alle productietabellen staan in de back-up" 1
else check "Alle productietabellen staan in de back-up" 0; NOTES+="$missing tabel(len) bestaan in productie en niet in de back-up. "; fi

MIG_BACKUP="$(test_psql -c "SELECT count(*) FROM $SCHEMA.migrations" 2>/dev/null | head -n1 | tr -cd '0-9')"; MIG_BACKUP="${MIG_BACKUP:-0}"
MIG_PROD="$(prod_psql -c "SELECT count(*) FROM $SCHEMA.migrations" 2>/dev/null | head -n1 | tr -cd '0-9')"; MIG_PROD="${MIG_PROD:-0}"
if (( MIG_BACKUP > 0 && MIG_BACKUP >= MIG_PROD )); then check "Migratiestand gelijk aan productie" 1
else check "Migratiestand gelijk aan productie" 0; NOTES+="Migratiestand $MIG_BACKUP, productie $MIG_PROD. "; fi

COUNT_QUERY="SELECT table_name || '|' || (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM $SCHEMA.%I', table_name), false, true, '')))[1]::text FROM information_schema.tables WHERE table_schema = '$SCHEMA' AND table_type = 'BASE TABLE' ORDER BY 1"
test_psql -c "$COUNT_QUERY" >"$WORK/counts.test" 2>/dev/null || true
prod_psql -c "$COUNT_QUERY" >"$WORK/counts.prod" 2>/dev/null || true
deviating=0
while IFS='|' read -r table prod_rows; do
  [[ "$table" =~ ^[a-z0-9_]+$ && "$prod_rows" =~ ^[0-9]+$ ]] || continue
  test_rows="$(grep -m1 "^$table|" "$WORK/counts.test" | cut -d'|' -f2)"
  [[ "$test_rows" =~ ^[0-9]+$ ]] || continue
  margin=$(( prod_rows * ROW_TOLERANCE_PCT / 100 )); (( margin < ROW_TOLERANCE_MIN )) && margin=$ROW_TOLERANCE_MIN
  (( test_rows + margin < prod_rows || test_rows > prod_rows + margin )) && deviating=$((deviating + 1))
done <"$WORK/counts.prod"
if (( deviating == 0 )) && [ -s "$WORK/counts.test" ]; then check "Rijtellingen binnen de marge van productie" 1
else check "Rijtellingen binnen de marge van productie" 0; NOTES+="$deviating tabel(len) met een afwijkend aantal rijen. "; fi

users="$(test_psql -c "SELECT count(*) FROM $SCHEMA.users" 2>/dev/null | head -n1 | tr -cd '0-9')"
if [ -n "$users" ] && (( users > 0 )); then check "Gebruikers aanwezig" 1; else check "Gebruikers aanwezig" 0; fi
step_end "Gegevens vergelijken met productie" "$([ "$FAILED_CHECKS" = 0 ] && echo 1 || echo 0)"

# ---------- 6. Clean up ----------
step_begin
test_compose down -v --remove-orphans --timeout 20 >/dev/null 2>&1 || NOTES+="Opruimen van het testproject gaf een fout. "
COMPOSE_FILES=()
step_end "Opruimen" 1

(( TOTAL <= BOOT_MAX_SEC )) || NOTES+="Van leeg tot live duurde $((TOTAL / 60)) minuten (grens $((BOOT_MAX_SEC / 60))). "
[ -z "$NOTES" ] && (( FAILED_CHECKS == 0 )) \
  && finish geslaagd "Het hele systeem kwam uit back-up $BACKUP_NAME op in $TOTAL seconden (van leeg tot live, inclusief database terugzetten)."
finish waarschuwing "Opgestart in $TOTAL seconden, maar: $NOTES"
