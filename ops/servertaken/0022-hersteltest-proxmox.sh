#!/usr/bin/env bash
# Servertaak 0022 — weekly restore test on the home Proxmox, pulling the backups from production (ADR 0165).
# Doel:      production (the VPS) keeps only a day of backups and has no room for a second stack. A small Docker VM on
#            the home Proxmox pulls the newest backups through the app's pull API (bearer token, outbound HTTPS only;
#            nothing connects from the VPS to the home network), checks and decrypts them with the master key that
#            lives here and in the vault only, and restores them into throw-away containers without network:
#              1. dump test: the newest nightly dump restored into PostgreSQL 17 (the image of compose.db.yaml), then
#                 the migrations of the app image production runs (the commit the pull API names, else the channel
#                 tag `master`; only with a cosign signature of images.yml, pulled by digest) run on it
#                 (`php artisan migrate`), tables and applied migrations counted and compared with production.
#              2. replay test (point in time): the newest base backup plus every WAL file after it, replayed to the
#                 end; checks that PostgreSQL finished recovery, replayed the last WAL file and has the app's tables.
#            Each test reports its outcome to the app (Beheer > Systeem > Back-ups > Hersteltest; Bewaking warns when
#            the last result is older than 9 days). Everything it made is removed afterwards.
# Gebruik:   sudo ops/servertaken/0022-hersteltest-proxmox.sh <option>
#              --instellen <https://host>  the production address; then paste the token from Beheer > Systeem >
#                                          Back-ups > Hersteltest (Ctrl-D)
#              --sleutel-zetten            paste the master key from the vault (Ctrl-D); the same key as on the VPS
#              --app-sleutel-zetten        paste the app_key from the vault (Ctrl-D): the dump test then also proves that this
#                                          copy opens the encrypted settings (Melding: TAK-0539)
#              --installeren               weekly timer hub-hersteltest-proxmox.timer (Sunday 05:30) and one run
#              --nu                        one run now (both tests)
#              --diagnose                  read only: settings present, timer, last log lines
# Vereist:   when the repository or its images are private (ADR 0159): servertaak 0011 on this VM first, otherwise the
#            clone and the image pull are refused. Further: root on a Debian/Ubuntu VM on the Proxmox with Docker, curl, openssl, gzip, tar; cosign (--installeren
#            installs it at a fixed version); outbound HTTPS to the production host and ghcr.io / mirror.gcr.io; free
#            disk of three times the database size. IMAGE_SIGNATURE=off in the environment skips the signature check
#            (emergency only, logged).
# Duur:      minutes (download + restore + migrate; the replay depends on the WAL of the week).
# Idempotent: yes; every run starts from scratch and cleans up.
# Terugdraaien: `systemctl disable --now hub-hersteltest-proxmox.timer`, remove its units and /etc/aquatech-hersteltest
#            (holds the token, the master key and the app key) and /var/lib/aquatech-hersteltest.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
source "$HERE/lib.sh"

CONFIG_DIR="${CONFIG_DIR:-/etc/aquatech-hersteltest}"
WORK_ROOT="${WORK_ROOT:-/var/lib/aquatech-hersteltest}"
UNITS="${SYSTEMD_DIR:-/etc/systemd/system}"
APP_IMAGE_REPO="${APP_IMAGE_REPO:-ghcr.io/danieldh00/aquatech-app}"
IMAGE_SIGNATURE="${IMAGE_SIGNATURE:-required}"
ACCESS_HINT="Zijn de images afgeschermd, draai dan eerst servertaak 0011 op deze VM."
# The pull API allows 60 calls a minute and answers 429 with Retry-After beyond that (a week of WAL is hundreds of
# files): wait and retry instead of failing (Melding: TAK-0329). API_RETRIES attempts per call, each wait capped.
API_RETRIES="${API_RETRIES:-20}"
API_WAIT_MAX_SEC="${API_WAIT_MAX_SEC:-90}"
REPLAY_WAIT_SEC="${REPLAY_WAIT_SEC:-1800}"
CURL_MAX_SEC="${CURL_MAX_SEC:-3600}"
MODE="${1:-}"
[[ "$MODE" =~ ^(--instellen|--sleutel-zetten|--app-sleutel-zetten|--installeren|--nu|--diagnose)$ ]] || die "geef --instellen <url>, --sleutel-zetten, --app-sleutel-zetten, --installeren, --nu of --diagnose"
[ "$(id -u)" = 0 ] || die "draai als root"
[ ! -d /opt/aquatech-hub ] || die "dit lijkt een productieserver; deze taak hoort op de Proxmox-VM"

# back-up-lib.sh for decrypt_file, check_mac, json_text, write_status; its stack paths point at the work directory.
STACK=hersteltest STACK_DIR="$WORK_ROOT"
KEY_FILE="$CONFIG_DIR/master-key"
APP_KEY_FILE="$CONFIG_DIR/app-key"
source "$HERE/back-up-lib.sh"
PG_IMAGE="${PG_IMAGE:-$(grep -o 'image: [^ ]*postgres:17[^ ]*' "$HERE/../compose.db.yaml" 2>/dev/null | head -n1 | cut -d' ' -f2)}"

read_secret() { # <file> <minimum length> <what>
  local tmp
  install -d -m 0700 "$CONFIG_DIR"
  tmp="$(mktemp "$CONFIG_DIR/.nieuw-XXXXXX")"
  # Same prompt as 0021: the key file is hashed byte for byte (mac_of), so a final Enter must be there on both or none.
  log "plak $3 (je ziet niets), druk op Enter en sluit af met Ctrl-D"
  if [ -t 0 ]; then trap 'stty echo' EXIT; stty -echo; fi
  head -c 4096 | tr -d '\r' >"$tmp"
  if [ -t 0 ]; then stty echo; trap - EXIT; fi
  [ "$(tr -d '[:space:]' <"$tmp" | wc -c)" -ge "$2" ] || { rm -f "$tmp"; die "$3 te kort; niets opgeslagen"; }
  chmod 0400 "$tmp"; mv -f "$tmp" "$1"
}

# ---------- pull API ----------
BASE_URL=""
load_config() {
  BASE_URL="$(head -n1 "$CONFIG_DIR/url" 2>/dev/null | tr -d '[:space:]')"
  [[ "$BASE_URL" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || die "geen of ongeldig adres; draai eerst --instellen <https://host>"
  [ -s "$CONFIG_DIR/token" ] || die "geen token; draai eerst --instellen"
  [ -s "$KEY_FILE" ] || die "geen hoofdsleutel; draai eerst --sleutel-zetten"
  # The token goes to curl in a header file, never on the command line (ps).
  install -m 0600 /dev/null "$WORK_ROOT/.auth"
  printf 'Authorization: Bearer %s\n' "$(tr -d '[:space:]' <"$CONFIG_DIR/token")" >"$WORK_ROOT/.auth"
}
# One GET on the pull API. 0 = the file is in <output file>; 1 = any failure. A 429 (rate limit) waits for the
# Retry-After the app gives (default 20 s, capped) and tries again.
api_get() { # <path> <output file>
  local attempt code wait
  for (( attempt = 1; attempt <= API_RETRIES; attempt++ )); do
    code="$(curl -sS --proto =https --max-time "$CURL_MAX_SEC" -H "@$WORK_ROOT/.auth" -D "$WORK_ROOT/.headers" -o "$2" \
      -w '%{http_code}' "$BASE_URL$1" 2>/dev/null)" || { rm -f "$2"; return 1; }
    case "$code" in
      200) return 0 ;;
      429)
        wait="$(tr -d '\r' <"$WORK_ROOT/.headers" 2>/dev/null | sed -n 's/^[Rr]etry-[Aa]fter: *\([0-9]\{1,4\}\)$/\1/p' | tail -n1)"
        wait="${wait:-20}"; (( wait <= API_WAIT_MAX_SEC )) || wait="$API_WAIT_MAX_SEC"
        sleep "$wait" ;;
      *) rm -f "$2"; return 1 ;;
    esac
  done
  rm -f "$2"; return 1
}
fetch_file() { # <name> <dir>: the file and its .hmac; both must be there
  [[ "$1" =~ ^[A-Za-z0-9.-]{1,80}$ ]] || return 1
  api_get "/api/backups/files/$1" "$2/$1" && api_get "/api/backups/files/$1.hmac" "$2/$1.hmac"
}
report() { # <json>
  curl -fsS --proto =https --max-time 60 --retry 5 -H "@$WORK_ROOT/.auth" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -X POST --data-binary "$1" -o /dev/null "$BASE_URL/api/backups/restore-test-result" || log "LET OP: uitslag melden aan de app mislukt"
}
# One value from the API's JSON (flat keys only; no JSON is ever executed).
json_field() { grep -o "\"$2\":\(\"[^\"]*\"\|[0-9]\+\)" "$1" | head -n1 | sed 's/^[^:]*://; s/"//g'; }

# ---------- report bookkeeping (same shape as hersteltest.json of 0007) ----------
STEPS=""; CHECKS=""; STARTED_AT=""; STARTED=0; STEP_STARTED=0; KIND=""; BACKUP_NAME=""; BACKUP_AT=""
TABLES_BACKUP=0; TABLES_PROD=0; MIGRATIONS_BACKUP=0; MIGRATIONS_PROD=0; TRIGGER=gepland; PROD_BUILD=""; RUN_IMAGE=""; IMAGE_ERROR=""
begin_run() { # <dump|keten>
  KIND="$1"; STEPS=""; CHECKS=""; STARTED="$(date +%s)"; STARTED_AT="$(now_utc)"; BACKUP_NAME=""; BACKUP_AT=""
  TABLES_BACKUP=0; TABLES_PROD=0; MIGRATIONS_BACKUP=0; MIGRATIONS_PROD=0
  report "$(run_json bezig "")"
}
step_begin() { STEP_STARTED="$(date +%s)"; log "stap: $1"; }
step_done() { STEPS+="${STEPS:+,}{\"name\":\"$1\",\"seconds\":$(( $(date +%s) - STEP_STARTED )),\"ok\":$2}"; }
check() { CHECKS+="${CHECKS:+,}{\"name\":\"$(json_text "$1")\",\"ok\":$2}"; }
run_json() { # <state> <message>
  printf '{"state":"%s","trigger":"%s","kind":"%s","started_at":"%s","finished_at":"%s","backup_name":"%s","backup_at":"%s","message":"%s","total_seconds":%s,"steps":[%s],"checks":[%s],"tables":{"backup":%s,"production":%s},"migrations":{"backup":%s,"production":%s}}' \
    "$1" "$TRIGGER" "$KIND" "$STARTED_AT" "$([ "$1" = bezig ] || now_utc)" "$(json_text "$BACKUP_NAME")" "$BACKUP_AT" "$(json_text "$2")" \
    "$(( $(date +%s) - STARTED ))" "$STEPS" "$CHECKS" "$TABLES_BACKUP" "$TABLES_PROD" "$MIGRATIONS_BACKUP" "$MIGRATIONS_PROD"
}
finish_run() { # <state> <message>
  log "uitslag $KIND: $1 — $2"
  report "$(run_json "$1" "$2")"
}

# ---------- throw-away containers ----------
NETWORK="hub-hersteltest-net-$$"; DB="hub-hersteltest-db-$$"; MIGRATE="hub-hersteltest-app-$$"
cleanup_containers() { docker rm -f "$MIGRATE" >/dev/null 2>&1; docker rm -f -v "$DB" >/dev/null 2>&1; docker network rm "$NETWORK" >/dev/null 2>&1; true; }
in_db() { docker exec -i "$DB" psql -U postgres -d aquatech -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
count_backup() {
  TABLES_BACKUP="$(in_db -c "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'hub' AND table_type = 'BASE TABLE'" 2>/dev/null | head -n1 | tr -cd '0-9')"
  MIGRATIONS_BACKUP="$(in_db -c 'SELECT count(*) FROM hub.migrations' 2>/dev/null | head -n1 | tr -cd '0-9')"
  TABLES_BACKUP="${TABLES_BACKUP:-0}"; MIGRATIONS_BACKUP="${MIGRATIONS_BACKUP:-0}"
}

# Fetches the listing of a kind into <work>/latest.json and sets BACKUP_NAME, BACKUP_AT and the production counts.
fetch_latest() { # <dump|base> <work>
  api_get "/api/backups/latest?kind=$1" "$2/latest.json" || return 1
  BACKUP_NAME="$(grep -o '"file":{"name":"[^"]*"' "$2/latest.json" | sed 's/.*"name":"//; s/"$//')"
  BACKUP_AT="$(grep -o '"made_at":"[^"]*"' "$2/latest.json" | head -n1 | sed 's/.*":"//; s/"$//; s/+00:00$/Z/')"
  [[ "$BACKUP_AT" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]] || BACKUP_AT=""
  TABLES_PROD="$(json_field "$2/latest.json" tables)"; MIGRATIONS_PROD="$(json_field "$2/latest.json" migrations)"
  TABLES_PROD="${TABLES_PROD:-0}"; MIGRATIONS_PROD="${MIGRATIONS_PROD:-0}"
  PROD_BUILD="$(json_field "$2/latest.json" build)"
  [[ "$PROD_BUILD" =~ ^[0-9a-f]{40}$ ]] || PROD_BUILD=""
  [[ "$BACKUP_NAME" =~ ^[A-Za-z0-9.-]{1,80}$ ]]
}

# The app image the migrations run with: the commit production runs (PROD_BUILD from the pull API), else the channel
# tag `master`. Only an image signed by images.yml on master, pulled by its verified digest; a failed pull or check
# never falls back to a local copy (Melding: TAK-0329). Sets RUN_IMAGE, or IMAGE_ERROR and returns 1.
# APP_IMAGE in the environment names one image outright (tests, emergencies); it is checked the same way.
resolve_app_image() {
  local ref refs=() digest base
  RUN_IMAGE=""; IMAGE_ERROR=""
  if [ -n "${APP_IMAGE:-}" ]; then refs=("$APP_IMAGE"); else
    [ -z "$PROD_BUILD" ] || refs+=("$APP_IMAGE_REPO:$PROD_BUILD")
    refs+=("$APP_IMAGE_REPO:master")
  fi
  if [ "$IMAGE_SIGNATURE" = off ]; then
    log "LET OP: handtekening van het app-image wordt niet gecontroleerd (IMAGE_SIGNATURE=off)"
    for ref in "${refs[@]}"; do
      if docker pull -q "$ref" >/dev/null 2>&1; then RUN_IMAGE="$ref"; return 0; fi
    done
    IMAGE_ERROR="Het app-image ${refs[0]} kon niet worden opgehaald. $ACCESS_HINT"; return 1
  fi
  command -v cosign >/dev/null 2>&1 || { IMAGE_ERROR="cosign ontbreekt op de hersteltest-VM (draai 0022 --installeren); zonder handtekeningcontrole draait er geen app-image."; return 1; }
  for ref in "${refs[@]}"; do
    digest="$(cosign_digest "$ref")" || { log "handtekening van $ref niet bevestigd"; continue; }
    # Repository without tag or digest (a registry port keeps its colon).
    base="${ref%@*}"; [[ "${base##*/}" != *:* ]] || base="${base%:*}"
    if docker pull -q "$base@$digest" >/dev/null 2>&1; then RUN_IMAGE="$base@$digest"; return 0; fi
    log "ophalen van $base@$digest mislukt"
  done
  IMAGE_ERROR="Het app-image (${refs[*]}) heeft geen bevestigde handtekening of kon niet worden opgehaald. $ACCESS_HINT"; return 1
}

# Checks the .hmac of a downloaded file; a missing or wrong one stops the test.
verified() { # <file>
  local rc=0
  check_mac "$1" || rc=$?
  [ "$rc" = 0 ]
}

# Opens the known value in the restored database (KeyProof in the app) with the app key from the vault, in the image that
# just ran the migrations. Sets KEY_PROOF: open, dicht (another key), ontbreekt (a backup or version without the value) or
# geen-sleutel (none set here). The key goes in through a file, never on a command line.
key_proof() { # <work>
  KEY_PROOF=geen-sleutel
  [ -s "$APP_KEY_FILE" ] || return 0
  ( umask 077; printf 'APP_KEY=%s\n' "$(tr -d '[:space:]' <"$APP_KEY_FILE")" >"$1/sleutel.env" )
  KEY_PROOF="$(timeout -k 30 120 docker run --rm --init --name "$MIGRATE" --network "$NETWORK" --memory 512m --read-only --tmpfs /tmp \
    --tmpfs /var/www/html/bootstrap/cache:uid=82,gid=82 --tmpfs /var/www/html/storage:uid=82,gid=82 --cap-drop ALL \
    --security-opt no-new-privileges:true --env-file "$1/sleutel.env" -e APP_ENV=production -e LOG_CHANNEL=stderr -e DB_CONNECTION=pgsql \
    -e DB_HOST=db -e DB_PORT=5432 -e DB_DATABASE=aquatech -e DB_SCHEMA=hub -e DB_SSLMODE=disable -e DB_USERNAME=app_migrate \
    -e DB_PASSWORD=wegwerp -e CACHE_STORE=array -e QUEUE_CONNECTION=sync \
    "$RUN_IMAGE" php artisan back-ups:sleutelproef --controleren 2>/dev/null | tr -d '\r' | grep -xE 'open|dicht|ontbreekt' | tail -n1)" || true
  rm -f "$1/sleutel.env"
  KEY_PROOF="${KEY_PROOF:-ontbreekt}"
}

dump_test() {
  local work rc=0 output note=""
  work="$(mktemp -d "$WORK_ROOT/dump-XXXXXX")"
  begin_run dump
  step_begin ophalen
  if ! fetch_latest dump "$work" || ! fetch_file "$BACKUP_NAME" "$work"; then
    step_done ophalen false; finish_run mislukt "De nieuwste dump kon niet worden opgehaald bij de app."; rm -rf "$work"; return 1
  fi
  step_done ophalen true
  step_begin controleren
  if ! verified "$work/$BACKUP_NAME" || ! decrypt_file "$work/$BACKUP_NAME" >"$work/bron.dump" 2>/dev/null; then
    step_done controleren false; check "HMAC en ontsleutelen" false
    finish_run mislukt "De dump klopt niet met zijn .hmac of is niet te ontsleutelen (andere hoofdsleutel?)."; rm -rf "$work"; return 1
  fi
  rm -f "$work/$BACKUP_NAME"
  step_done controleren true; check "HMAC en ontsleutelen" true
  step_begin terugzetten
  docker network create --internal "$NETWORK" >/dev/null 2>&1 \
    && docker run -d --name "$DB" --network "$NETWORK" --network-alias db -e POSTGRES_PASSWORD=wegwerp -e POSTGRES_HOST_AUTH_METHOD=trust \
      -e POSTGRES_DB=aquatech "$PG_IMAGE" postgres -c fsync=off -c synchronous_commit=off -c full_page_writes=off >/dev/null 2>&1 \
    && wait_pg "$DB" || rc=1
  if [ "$rc" = 0 ]; then
    in_db >/dev/null 2>&1 <<'SQL' || rc=1
CREATE ROLE app_migrate LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
CREATE ROLE app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT, TEMPORARY ON DATABASE aquatech TO app_migrate, app;
CREATE SCHEMA hub AUTHORIZATION app_migrate;
ALTER ROLE app_migrate IN DATABASE aquatech SET search_path = hub;
SQL
  fi
  if [ "$rc" = 0 ]; then
    docker exec -i "$DB" pg_restore -l <"$work/bron.dump" 2>/dev/null | grep -v ' SCHEMA - hub ' >"$work/lijst"
    docker cp "$work/bron.dump" "$DB:/tmp/bron.dump" >/dev/null && docker cp "$work/lijst" "$DB:/tmp/lijst" >/dev/null \
      && docker exec "$DB" pg_restore -U postgres -d aquatech --role=app_migrate --no-owner --no-acl --exit-on-error \
        --single-transaction -L /tmp/lijst /tmp/bron.dump >/dev/null 2>"$work/restore.err" || rc=1
  fi
  rm -f "$work/bron.dump"
  if [ "$rc" != 0 ]; then
    step_done terugzetten false; check "Dump teruggezet" false
    finish_run mislukt "Terugzetten mislukte: $(grep -m1 -i error "$work/restore.err" 2>/dev/null | head -c 200)"; cleanup_containers; rm -rf "$work"; return 1
  fi
  step_done terugzetten true; check "Dump teruggezet" true
  step_begin migreren
  if ! resolve_app_image; then
    step_done migreren false; check "App-image met handtekening" false
    finish_run mislukt "$IMAGE_ERROR"; cleanup_containers; rm -rf "$work"; return 1
  fi
  check "App-image met handtekening" "$([ "$IMAGE_SIGNATURE" = off ] && echo false || echo true)"
  # --init and the hard stop: PHP as PID 1 ignores the signal of `timeout` (see migration_dry_run in back-up-lib.sh).
  output="$(timeout -k 30 900 docker run --rm --init --name "$MIGRATE" --network "$NETWORK" --memory 512m --read-only --tmpfs /tmp \
    --tmpfs /var/www/html/bootstrap/cache:uid=82,gid=82 --tmpfs /var/www/html/storage:uid=82,gid=82 --cap-drop ALL \
    --security-opt no-new-privileges:true -e APP_ENV=production -e APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" \
    -e LOG_CHANNEL=stderr -e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_PORT=5432 -e DB_DATABASE=aquatech -e DB_SCHEMA=hub \
    -e DB_SSLMODE=disable -e DB_USERNAME=app_migrate -e DB_PASSWORD=wegwerp -e CACHE_STORE=array -e QUEUE_CONNECTION=sync \
    "$RUN_IMAGE" php artisan migrate --force --no-interaction 2>&1)" || rc=$?
  count_backup
  if [ "$rc" != 0 ]; then
    step_done migreren false; check "Migraties van de productieversie" false
    finish_run mislukt "De migraties faalden op de teruggezette dump: $(printf '%s' "$output" | grep -v '^ *$' | tail -n 2 | tr -cd '[:print:] ' | head -c 250)"
    cleanup_containers; rm -rf "$work"; return 1
  fi
  step_done migreren true; check "Migraties van de productieversie" true
  check "Tabellen aanwezig ($TABLES_BACKUP)" "$( (( TABLES_BACKUP > 0 )) && echo true || echo false)"
  key_proof "$work"
  cleanup_containers; rm -rf "$work"
  if (( TABLES_BACKUP == 0 )); then finish_run mislukt "De teruggezette dump heeft geen tabellen."; return 1; fi
  case "$KEY_PROOF" in
    open) check "Versleutelde instellingen te openen met de app-sleutel uit de kluis" true ;;
    dicht)
      check "Versleutelde instellingen te openen met de app-sleutel uit de kluis" false
      finish_run mislukt "De dump is teruggezet, maar de app-sleutel uit de kluis (vingerafdruk $(app_key_fingerprint "$APP_KEY_FILE")) opent de versleutelde instellingen niet. Vergelijk hem met de vingerafdruk in Beheer > Systeem > Back-ups."
      return 1 ;;
    geen-sleutel) note=" De app-sleutel is niet getest: zet hem met 0022 --app-sleutel-zetten." ;;
    *) note=" De app-sleutel is niet getest: deze back-up heeft nog geen proefwaarde." ;;
  esac
  if (( TABLES_BACKUP != TABLES_PROD || MIGRATIONS_BACKUP != MIGRATIONS_PROD )); then
    finish_run waarschuwing "Teruggezet en gemigreerd, maar anders dan productie: $TABLES_BACKUP/$TABLES_PROD tabellen, $MIGRATIONS_BACKUP/$MIGRATIONS_PROD migraties (een release na de dump verklaart dat).$note"
    return 0
  fi
  finish_run geslaagd "Dump $BACKUP_NAME teruggezet en gemigreerd: $TABLES_BACKUP tabellen, $MIGRATIONS_BACKUP migraties, gelijk aan productie.$note"
}

replay_test() {
  local work rc=0 name last="" count=0
  work="$(mktemp -d "$WORK_ROOT/replay-XXXXXX")"
  begin_run keten
  step_begin ophalen
  if ! fetch_latest base "$work" || ! fetch_file "$BACKUP_NAME" "$work"; then
    step_done ophalen false; finish_run mislukt "De nieuwste basisback-up kon niet worden opgehaald bij de app."; rm -rf "$work"; return 1
  fi
  install -d -m 0700 "$work/wal" "$work/wal-enc"
  while read -r name; do
    [[ "$name" =~ $WAL_OUT_RE ]] || continue
    fetch_file "$name" "$work/wal-enc" || { rc=1; break; }
    count=$((count + 1)); last="$name"
  done < <(grep -o '"wal":\[[^]]*\]' "$work/latest.json" | grep -o '"wal-[^"]*"' | tr -d '"')
  if [ "$rc" != 0 ]; then
    step_done ophalen false; finish_run mislukt "WAL-bestand $name kon niet worden opgehaald (staat het op Google Drive?)."; rm -rf "$work"; return 1
  fi
  step_done ophalen true; check "Basisback-up en $count WAL-bestanden opgehaald" true
  step_begin controleren
  for name in "$work/$BACKUP_NAME" "$work"/wal-enc/*.gz.enc; do
    [ -f "$name" ] || continue
    verified "$name" || { rc=1; break; }
  done
  if [ "$rc" = 0 ]; then
    install -d -m 0700 "$work/pgdata"
    decrypt_file "$work/$BACKUP_NAME" 2>/dev/null | tar -xf - -C "$work/pgdata" 2>/dev/null || rc=1
    for name in "$work"/wal-enc/wal-*.gz.enc; do
      [ "$rc" = 0 ] && [ -f "$name" ] || continue
      local plain="${name##*/wal-}"; plain="${plain%.gz.enc}"
      decrypt_file "$name" 2>/dev/null | gzip -dc >"$work/wal/$plain" 2>/dev/null || rc=1
    done
  fi
  rm -rf "$work/wal-enc" "$work/$BACKUP_NAME"
  if [ "$rc" != 0 ]; then
    step_done controleren false; check "HMAC en ontsleutelen" false
    finish_run mislukt "Een bestand klopt niet met zijn .hmac of is niet te ontsleutelen."; rm -rf "$work"; return 1
  fi
  step_done controleren true; check "HMAC en ontsleutelen" true
  step_begin terugspelen
  # The same replay as the emergency restore (0009 --noodherstel-wal), from back-up-lib.sh.
  : >"$work/pgdata/recovery.signal"
  printf '\n%s\n' "$WAL_REPLAY_SETTINGS" >>"$work/pgdata/postgresql.auto.conf"
  docker network create --internal "$NETWORK" >/dev/null 2>&1 || rc=1
  docker run --rm --network none -v "$work/pgdata:/d" -v "$work/wal:/w" "$PG_IMAGE" sh -c 'chown -R postgres:postgres /d /w && chmod 700 /d' >/dev/null 2>&1 || rc=1
  [ "$rc" = 0 ] && docker run -d --name "$DB" --network "$NETWORK" --memory 768m -v "$work/pgdata:/var/lib/postgresql/data" \
    -v "$work/wal:/wal:ro" "$PG_IMAGE" postgres -c shared_buffers=64MB >/dev/null 2>&1 || rc=1
  REPLAY_ERROR=""
  if [ "$rc" != 0 ] || ! wait_wal_replay "$DB" "$REPLAY_WAIT_SEC"; then
    step_done terugspelen false; check "Terugspelen afgerond" false
    finish_run mislukt "PostgreSQL rondde het terugspelen niet af: ${REPLAY_ERROR:-de container startte niet}"
    cleanup_containers; rm -rf "$work"; return 1
  fi
  step_done terugspelen true; check "Terugspelen afgerond" true
  if [ -n "$last" ] && [[ "$last" =~ ^wal-[0-9A-F]{24}\.gz\.enc$ ]]; then
    last="${last#wal-}"; last="${last%.gz.enc}"
    if wal_replayed "$DB" "$last"; then check "Laatste WAL-bestand teruggespeeld" true; else check "Laatste WAL-bestand teruggespeeld" false; rc=1; fi
  fi
  count_backup
  check "Tabellen aanwezig ($TABLES_BACKUP)" "$( (( TABLES_BACKUP > 0 )) && echo true || echo false)"
  cleanup_containers; rm -rf "$work"
  if (( TABLES_BACKUP == 0 )); then finish_run mislukt "Na het terugspelen zijn er geen tabellen van de app."; return 1; fi
  if [ "$rc" != 0 ]; then finish_run waarschuwing "Teruggespeeld, maar het laatste WAL-bestand staat niet in het logboek van PostgreSQL."; return 0; fi
  finish_run geslaagd "Basisback-up $BACKUP_NAME met $count WAL-bestanden teruggespeeld tot het eind: $TABLES_BACKUP tabellen, $MIGRATIONS_BACKUP migraties."
}

run_tests() {
  local rc=0
  require_cmd docker curl openssl gzip tar flock
  [ -n "$PG_IMAGE" ] || die "PostgreSQL-image onbekend (compose.db.yaml niet gevonden)"
  install -d -m 0700 "$WORK_ROOT"
  exec 9>"$WORK_ROOT/.lock"
  flock -n 9 || { log "er loopt al een hersteltest"; return 0; }
  load_config
  trap 'cleanup_containers; rm -f "$WORK_ROOT/.auth" "$WORK_ROOT/.headers"' EXIT
  dump_test || rc=1
  replay_test || rc=1
  return "$rc"
}

case "$MODE" in
  --instellen)
    url="${2:-}"
    [[ "$url" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || die "geef het productieadres als https://host (zonder pad)"
    install -d -m 0700 "$CONFIG_DIR"
    printf '%s\n' "$url" >"$CONFIG_DIR/url"; chmod 0600 "$CONFIG_DIR/url"
    read_secret "$CONFIG_DIR/token" 64 "het token uit Beheer > Systeem > Back-ups > Hersteltest"
    log "adres en token opgeslagen in $CONFIG_DIR"
    ;;
  --sleutel-zetten)
    read_secret "$KEY_FILE" 32 "de hoofdsleutel uit de wachtwoordkluis"
    log "hoofdsleutel opgeslagen (vingerafdruk $(key_fingerprint)); dezelfde als op de VPS (0021 --diagnose)"
    ;;
  --app-sleutel-zetten)
    read_secret "$APP_KEY_FILE" 40 "de app-sleutel (app_key) uit de wachtwoordkluis"
    log "app-sleutel opgeslagen (vingerafdruk $(app_key_fingerprint "$APP_KEY_FILE")); vergelijk hem met Beheer > Systeem > Back-ups"
    ;;
  --diagnose)
    echo "  adres: $(head -n1 "$CONFIG_DIR/url" 2>/dev/null || echo ONTBREEKT)"
    echo "  token: $([ -s "$CONFIG_DIR/token" ] && echo aanwezig || echo ONTBREEKT)"
    echo "  hoofdsleutel: $([ -s "$KEY_FILE" ] && echo "aanwezig ($(key_fingerprint))" || echo ONTBREEKT)"
    echo "  app-sleutel: $([ -s "$APP_KEY_FILE" ] && echo "aanwezig ($(app_key_fingerprint "$APP_KEY_FILE"))" || echo "ONTBREEKT (--app-sleutel-zetten; zonder wordt hij niet getest)")"
    echo "  timer: $(systemctl is-active hub-hersteltest-proxmox.timer 2>/dev/null || true)"
    echo "  images: postgres $PG_IMAGE, app ${APP_IMAGE:-$APP_IMAGE_REPO (versie van productie, anders master)}"
    echo "  cosign: $(command -v cosign >/dev/null 2>&1 && echo aanwezig || echo "ONTBREEKT (--installeren zet het neer)")"
    journalctl -u hub-hersteltest-proxmox.service -n 15 --no-pager 2>/dev/null | sed 's/^/    /' || true
    ;;
  --installeren)
    if [ "$IMAGE_SIGNATURE" != off ] && ! command -v cosign >/dev/null 2>&1 && [ ! -x "${COSIGN_BIN:-/nonexistent}" ]; then
      require_cmd curl sha256sum
      install_cosign; log "cosign $COSIGN_VERSION geïnstalleerd"
    fi
    cat >"$UNITS/hub-hersteltest-proxmox.service" <<UNIT
[Unit]
Description=AquaTech hersteltest van de productieback-ups (servertaak 0022)
Wants=network-online.target
After=network-online.target docker.service
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $HERE/0022-hersteltest-proxmox.sh --nu
TimeoutStartSec=10800
UNIT
    cat >"$UNITS/hub-hersteltest-proxmox.timer" <<UNIT
[Unit]
Description=AquaTech hersteltest elke zondag 05:30
[Timer]
OnCalendar=Sun *-*-* 05:30:00
Persistent=true
[Install]
WantedBy=timers.target
UNIT
    systemctl daemon-reload
    systemctl enable --now hub-hersteltest-proxmox.timer
    log "timer hub-hersteltest-proxmox.timer staat aan (zondag 05:30); eerste test nu"
    TRIGGER=handmatig run_tests
    ;;
  --nu) run_tests ;;
esac
