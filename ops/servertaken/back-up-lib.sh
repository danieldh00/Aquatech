# Shared helpers for the backup server tasks 0007 (restore test) and 0009 (schedule, restore). Sourced after lib.sh
# and use_stack, never executed. ADR 0156.
# shellcheck shell=bash
#
# Paths (all overridable for tests):
#   OLD_APP_DIR/backups/postgres   nightly logical dumps of pg-backup.sh (hub-<stamp>.dump.enc + .hmac), root only
#   OLD_APP_DIR/secrets/master-key the key that encrypts dumps and physical backups (never leaves the host)
#   STACK_DIR/fysiek               physical backup chains (root only): <chain>/<stamp>-<volledig|incrementeel>/
#   STACK_DIR/update/request       written by the app (group 82): back-up-schema.json, back-up-aanvraag.json, herstelbestanden/
#   STACK_DIR/update/status        written here, read-only in the app: back-ups.json, herstel.json, herstelbron.json
#   STACK_DIR/backups              read-only mirror for the app (servertaak 0005), also hersteltest.json (0007)
#   STACK_DIR/backups/wal, /base   WAL files and weekly base backups for the Drive copy (servertaak 0021, ADR 0165)
#   STACK_DIR/wal-spool            PostgreSQL's archive_command writes here (DB_MODE=eigen, servertaak 0021)
# OLD_APP_DIR is /opt/apps/aquatech on apps01; a stack with its own database names its own (BACKUP_HOME in .env).

OLD_APP_DIR="${OLD_APP_DIR:-$(backup_home)}"
DUMP_DIR="${DUMP_DIR:-$OLD_APP_DIR/backups/postgres}"
KEY_FILE="${KEY_FILE:-$OLD_APP_DIR/secrets/master-key}"
if [ -z "${PROD_DB_CONTAINER:-}" ] && [ "$(env_get DB_MODE "$STACK_DIR/.env" 2>/dev/null || true)" = eigen ]; then
  PROD_DB_CONTAINER="$STACK-db-1"
fi
PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
PROD_DB_NAME="${PROD_DB_NAME:-aquatech}"
SCHEMA="${DB_SCHEMA:-hub}"
PHYS_DIR="${PHYS_DIR:-$STACK_DIR/fysiek}"
UPDATE_DIR="$STACK_DIR/update"
STATUS_DIR="$UPDATE_DIR/status"
REQUEST_DIR="$UPDATE_DIR/request"
FILES_DIR="$REQUEST_DIR/herstelbestanden"
MIRROR_DIR="$STACK_DIR/backups"
WAL_OUT_DIR="$MIRROR_DIR/wal"
BASE_OUT_DIR="$MIRROR_DIR/base"
WAL_SPOOL_DIR="${WAL_SPOOL_DIR:-$STACK_DIR/wal-spool}"
# BACKUP_CHAIN=off (VPS, ADR 0165): no incremental chain; the weekly full backup is the base backup for WAL replay and
# only the newest one stays local.
BACKUP_CHAIN="${BACKUP_CHAIN:-$(env_get BACKUP_CHAIN "$STACK_DIR/.env" 2>/dev/null || true)}"
[ "$BACKUP_CHAIN" = off ] || BACKUP_CHAIN=on
APP_GID="${APP_GID:-82}"
# A dump name as pg-backup.sh writes it; an uploaded or Drive file is renamed to <uuid>.dump.enc by the app.
DUMP_NAME_RE='^hub-[0-9]{8}-[0-9]{6}\.dump\.enc$'
FILE_NAME_RE='^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.dump\.enc$'
# A physical backup: <chain stamp>/<stamp>-volledig|incrementeel.
PHYS_NAME_RE='^[0-9]{8}-[0-9]{6}/[0-9]{8}-[0-9]{6}-(volledig|incrementeel)$'
UUID_RE='^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$'
CLOCK_RE='^([01][0-9]|2[0-3]):[0-5][0-9]$'
MAX_UPLOAD_BYTES="${MAX_UPLOAD_BYTES:-4294967296}"

now_utc() { date -u +%Y-%m-%dT%H:%M:%SZ; }

# Text that is safe inside a JSON string: no quotes, backslashes or control characters, at most 300 characters.
json_text() { printf '%s' "$1" | tr -d '"\\' | tr '[:cntrl:]' ' ' | head -c 300; }

# One plain value from a small JSON file without executing it: the first "key":"value", "key":number or true/false.
json_value() { # <file> <key>
  local line
  line="$(grep -o "\"$2\" *: *\(\"[^\"]*\"\|true\|false\|[0-9]\+\)" "$1" 2>/dev/null | head -n1)" || true
  line="${line#*:}"; line="${line# }"; line="${line#\"}"; line="${line%\"}"
  printf '%s' "$line"
}

# Writes a status file for the app in one go (temporary file + mv, world-readable, never through a symlink).
write_status() { # <name> <json>
  local tmp
  [ -d "$STATUS_DIR" ] && [ ! -L "$STATUS_DIR" ] || return 0
  tmp="$(mktemp "$STATUS_DIR/.$1.XXXXXX")"
  printf '%s\n' "$2" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/$1"
}

# A regular, small request file written by the app; anything else is removed and ignored.
safe_request_file() { # <path> [max bytes]
  local path="$1" max="${2:-4096}"
  if [ -L "$path" ] || [ ! -f "$path" ]; then rm -f "$path"; return 1; fi
  if [ "$(stat -c %s "$path")" -gt "$max" ]; then rm -f "$path"; log "aanvraagbestand $(basename "$path") te groot; genegeerd"; return 1; fi
}

encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY_FILE"; }
decrypt_file() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE" <"$1"; }

# HMAC-SHA256 of a file with the key pg-backup.sh derives from the master key (same .hmac format as the dumps).
mac_of() { # <file>
  local mac_key
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$1" | cut -d' ' -f1
}

# 0 when the .hmac next to the file matches, 1 when it does not, 2 when there is none.
check_mac() { # <file>
  local mac_file="$1.hmac"
  [ -f "$mac_file" ] && [ ! -L "$mac_file" ] || return 2
  [ "$(mac_of "$1")" = "$(tr -d '[:space:]' <"$mac_file" | head -c 64)" ]
}

# The first 12 characters of the SHA-256 of a key, to compare the copy in the vault with the one in use without showing it
# (Melding: TAK-0539). The master key is hashed byte for byte (mac_of), the app key without white space, as the app does
# (KeyProof::fingerprint). Empty when the file is missing or empty.
key_fingerprint() { [ ! -s "${1:-$KEY_FILE}" ] || sha256sum "${1:-$KEY_FILE}" | cut -c1-12; }
app_key_fingerprint() { # [file]
  local file="${1:-$STACK_DIR/secrets/app_key}"
  [ ! -s "$file" ] || tr -d '[:space:]' <"$file" | sha256sum | cut -c1-12
}

prod_psql() { docker exec -i "$PROD_DB_CONTAINER" psql -U postgres -d "$PROD_DB_NAME" -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
pg_image() { docker inspect -f '{{.Config.Image}}' "$PROD_DB_CONTAINER" 2>/dev/null || echo postgres:17; }
prod_healthy() { [ "$(docker inspect -f '{{.State.Health.Status}}' "$PROD_DB_CONTAINER" 2>/dev/null || true)" = healthy ]; }

# Free memory in MB (MemAvailable), empty when unknown.
free_memory_mb() { awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}" 2>/dev/null || true; }

# ---------- physical backup chains (PostgreSQL 17 incremental backups) ----------

# Every physical backup, oldest first, as <chain>/<backup> relative to PHYS_DIR (complete ones only: data + manifest).
list_physical() {
  local dir rel
  [ -d "$PHYS_DIR" ] || return 0
  for dir in "$PHYS_DIR"/*/*/; do
    dir="${dir%/}"; rel="${dir#"$PHYS_DIR"/}"
    [[ "$rel" =~ $PHYS_NAME_RE ]] || continue
    [ -f "$dir/data.tar.enc" ] && [ -f "$dir/backup_manifest" ] && [ ! -L "$dir/data.tar.enc" ] || continue
    printf '%s\n' "$rel"
  done | sort
}

# The newest physical backup (empty when there is none).
newest_physical() { list_physical | tail -n1; }

# The backups of one chain up to and including the given one, in order (the full one first).
chain_until() { # <chain>/<backup>
  local wanted="$1" chain="${1%%/*}" rel
  list_physical | while read -r rel; do
    [ "${rel%%/*}" = "$chain" ] || continue
    printf '%s\n' "$rel"
    [ "$rel" = "$wanted" ] && break
  done
}

# Makes one physical backup: `volledig` starts a new chain, `incrementeel` builds on the newest backup.
# Writes data.tar.enc (+ .hmac) and backup_manifest; a half-written backup is removed.
take_physical_backup() { # <volledig|incrementeel>
  local kind="$1" stamp previous chain dir manifest_arg=() tmp
  stamp="$(TZ=Europe/Amsterdam date +%Y%m%d-%H%M%S)"
  previous="$(newest_physical)"
  if [ "$kind" = incrementeel ] && [ -z "$previous" ]; then kind=volledig; fi
  if [ "$kind" = volledig ]; then chain="$stamp"; else chain="${previous%%/*}"; fi
  dir="$PHYS_DIR/$chain/$stamp-$kind"
  install -d -m 0700 "$PHYS_DIR" "$PHYS_DIR/$chain"
  tmp="$PHYS_DIR/$chain/.bezig-$stamp"
  rm -rf "$tmp"; install -d -m 0700 "$tmp"
  if [ "$kind" = incrementeel ]; then
    docker cp "$PHYS_DIR/$previous/backup_manifest" "$PROD_DB_CONTAINER:/tmp/hub-vorig-manifest" >/dev/null 2>&1 \
      && docker exec -u 0 "$PROD_DB_CONTAINER" chmod 644 /tmp/hub-vorig-manifest >/dev/null 2>&1 \
      || { rm -rf "$tmp"; BACKUP_ERROR="het manifest van de vorige back-up kon niet naar de database"; return 1; }
    manifest_arg=(--incremental=/tmp/hub-vorig-manifest)
  fi
  # -Ft to stdout with -X fetch: one self-contained tar (WAL inside) with backup_manifest injected.
  if ! docker exec "$PROD_DB_CONTAINER" pg_basebackup -U postgres -D - -Ft -X fetch --checkpoint=fast "${manifest_arg[@]}" 2>"$tmp/err" \
    | encrypt >"$tmp/data.tar.enc"; then
    BACKUP_ERROR="pg_basebackup mislukt: $(head -c 200 "$tmp/err")"; rm -rf "$tmp"; return 1
  fi
  [ -s "$tmp/data.tar.enc" ] || { BACKUP_ERROR="lege back-up"; rm -rf "$tmp"; return 1; }
  decrypt_file "$tmp/data.tar.enc" 2>/dev/null | tar -xOf - backup_manifest >"$tmp/backup_manifest" 2>/dev/null || true
  [ -s "$tmp/backup_manifest" ] || { BACKUP_ERROR="geen backup_manifest in de back-up"; rm -rf "$tmp"; return 1; }
  mac_of "$tmp/data.tar.enc" >"$tmp/data.tar.enc.hmac"
  rm -f "$tmp/err"
  mv "$tmp" "$dir"
  docker exec -u 0 "$PROD_DB_CONTAINER" rm -f /tmp/hub-vorig-manifest >/dev/null 2>&1 || true
  BACKUP_MADE="$chain/$stamp-$kind"
}

# Removes whole chains beyond the newest <keep>; the newest chain always stays.
prune_chains() { # <keep>
  local keep="$1" chains count
  [ -d "$PHYS_DIR" ] || return 0
  (( keep >= 1 )) || keep=1
  mapfile -t chains < <(list_physical | cut -d/ -f1 | sort -u)
  count="${#chains[@]}"
  local index
  for (( index = 0; index < count - keep; index++ )); do
    [[ "${chains[$index]}" =~ ^[0-9]{8}-[0-9]{6}$ ]] || continue
    rm -rf -- "${PHYS_DIR:?}/${chains[$index]}"
    log "keten ${chains[$index]} opgeruimd"
  done
  # Half-written backups of a crashed run.
  find "$PHYS_DIR" -mindepth 2 -maxdepth 2 -name '.bezig-*' -mmin +360 -exec rm -rf {} + 2>/dev/null || true
}

# Decrypts every backup of the chain up to <backup> into <work>/deel-N (checks each HMAC first). Sets COMBINE_ERROR.
extract_chain() { # <chain>/<backup> <work dir>
  local wanted="$1" work="$2" rel index=0 mac_rc
  rm -rf "$work"/deel-*
  while read -r rel; do
    mac_rc=0; check_mac "$PHYS_DIR/$rel/data.tar.enc" || mac_rc=$?
    [ "$mac_rc" != 1 ] || { COMBINE_ERROR="integriteitscontrole (HMAC) van $rel klopt niet"; return 1; }
    install -d -m 0700 "$work/deel-$index"
    decrypt_file "$PHYS_DIR/$rel/data.tar.enc" 2>/dev/null | tar -xf - -C "$work/deel-$index" 2>/dev/null \
      || { COMBINE_ERROR="$rel is niet te ontsleutelen of uit te pakken"; return 1; }
    index=$((index + 1))
  done < <(chain_until "$wanted")
  (( index > 0 )) || { COMBINE_ERROR="back-up $wanted niet gevonden"; return 1; }
}

# Combines <work>/deel-0..N into <out> with pg_combinebackup (in a throw-away container of the production image, no
# network). <out> is a ready PostgreSQL data directory owned by the image's postgres user. Sets COMBINE_ERROR.
combine_parts() { # <work dir> <out dir>
  local work="$1" out="$2" parts=() dir
  for dir in "$work"/deel-*; do [ -d "$dir" ] && parts+=("/w/$(basename "$dir")"); done
  (( ${#parts[@]} > 0 )) || { COMBINE_ERROR="niets om te combineren"; return 1; }
  mapfile -t parts < <(printf '%s\n' "${parts[@]}" | sort -t- -k2 -n)
  rm -rf "$out"; install -d -m 0700 "$out"
  if (( ${#parts[@]} == 1 )); then
    # A full backup alone needs no combining.
    cp -a "$work/deel-0/." "$out/"
    docker run --rm --network none -v "$out:/w/uit" "$(pg_image)" sh -c 'chown -R postgres:postgres /w/uit && chmod 700 /w/uit' >/dev/null 2>&1 \
      || { COMBINE_ERROR="rechten van de datamap zetten mislukte"; return 1; }
  else
    docker run --rm --network none -v "$work:/w" -v "$out:/w/uit" "$(pg_image)" \
      sh -c "pg_combinebackup ${parts[*]} -o /w/uit/data && cp -a /w/uit/data/. /w/uit/ && rm -rf /w/uit/data && chown -R postgres:postgres /w/uit && chmod 700 /w/uit" \
      >/dev/null 2>"$work/combine.err" || { COMBINE_ERROR="pg_combinebackup mislukt: $(head -c 200 "$work/combine.err")"; return 1; }
  fi
  rm -rf "$work"/deel-*
}

# Both steps: the data directory of the database as it was at <backup>.
combine_chain() { # <chain>/<backup> <work dir> <out dir>
  extract_chain "$1" "$2" && combine_parts "$2" "$3"
}

# Starts a throw-away PostgreSQL on a data directory (no host port; archive and WAL summaries off). Waits until ready.
start_temp_pg() { # <name> <data dir> <network>
  docker run -d --name "$1" --memory "${TEST_MEMORY:-768m}" --network "$3" --network-alias db -v "$2:/var/lib/postgresql/data" \
    "$(pg_image)" postgres -c archive_mode=off -c summarize_wal=off -c shared_buffers=64MB -c max_connections=30 >/dev/null 2>&1 || return 1
  wait_pg "$1"
}

wait_pg() { # <container>
  local attempt
  for attempt in $(seq 1 90); do
    docker exec "$1" pg_isready -U postgres -h 127.0.0.1 >/dev/null 2>&1 && return 0
    sleep "${READY_POLL_SEC:-2}"
  done
  return 1
}

# ---------- free disk space (Melding: TAK-0186) ----------
# A backup or restore test never fills the disk: before it starts, the size it needs is estimated from the backups
# already made and the work only starts when at least MIN_FREE_AFTER_PCT percent of the disk stays free afterwards.

# Free and total KB of the filesystem that holds <path> (or its nearest existing parent); empty when unknown.
disk_kb() { # <path> <avail|total>
  local path="$1" column=4
  [ "$2" = total ] && column=2
  while [ ! -e "$path" ] && [ "$path" != / ] && [ -n "$path" ]; do path="$(dirname "$path")"; done
  df -Pk "${path:-/}" 2>/dev/null | awk -v column="$column" 'NR == 2 { print $column }'
}

# Size of a file in KB, rounded up; 0 when it is missing.
file_kb() { # <file>
  local bytes
  bytes="$(stat -c %s "$1" 2>/dev/null || echo 0)"
  echo $(( (bytes + 1023) / 1024 ))
}

# KB a new physical backup of <kind> will take. Full: the newest full backup plus 20% (the database grows); without one
# the size of the cluster. Incremental: twice the newest incremental one, at least a tenth of the full backup.
estimate_backup_kb() { # <volledig|incrementeel>
  local full="" incremental="" rel base increment=0
  while read -r rel; do
    case "$rel" in *-volledig) full="$rel" ;; *-incrementeel) incremental="$rel" ;; esac
  done < <(list_physical)
  if [ -n "$full" ]; then
    base="$(file_kb "$PHYS_DIR/$full/data.tar.enc")"
  else
    base="$(prod_psql -c "SELECT sum(pg_database_size(datname)) FROM pg_database" </dev/null 2>/dev/null | head -n1 || true)"
    [[ "$base" =~ ^[0-9]+$ ]] || base=0
    base=$(( base / 1024 ))
  fi
  if [ "$1" = volledig ] || [ -z "$full" ]; then
    echo $(( base * 12 / 10 ))
    return 0
  fi
  [ -z "$incremental" ] || increment=$(( $(file_kb "$PHYS_DIR/$incremental/data.tar.enc") * 2 ))
  (( increment >= base / 10 )) || increment=$(( base / 10 ))
  echo "$increment"
}

# KB the restore test of <chain>/<backup> needs: every part decrypted, plus the combined data directory (about the
# size of the full backup again), plus 10%.
estimate_restore_kb() { # <chain>/<backup>
  local rel total=0 first=""
  while read -r rel; do
    [ -n "$first" ] || first="$rel"
    total=$(( total + $(file_kb "$PHYS_DIR/$rel/data.tar.enc") ))
  done < <(chain_until "$1")
  [ -z "$first" ] || total=$(( total + $(file_kb "$PHYS_DIR/$first/data.tar.enc") ))
  echo $(( total * 11 / 10 ))
}

# KB a restore from <kind> <name> needs: the unpacked source plus the copy of the data in the database (about as large as
# the database is now). A dump is compressed, so its own plain copy is about the size of the encrypted file.
estimate_source_kb() { # <server|bestand|keten> <name>
  local source_kb=0 path database
  if [ "$1" = keten ]; then source_kb="$(estimate_restore_kb "$2")"
  elif path="$(dump_source_path "$1" "$2")"; then source_kb="$(file_kb "$path")"; fi
  database="$(prod_psql -c "SELECT pg_database_size(current_database())" </dev/null 2>/dev/null | head -n1 || true)"
  [[ "$database" =~ ^[0-9]+$ ]] || database=0
  echo $(( source_kb + database / 1024 ))
}

# Checks that <needed KB> fits on the disk of <path> with MIN_FREE_AFTER_PCT (default 10) percent left free afterwards.
# Sets SPACE_ERROR (Dutch, for the status in the app) when it does not, or when the free space cannot be measured.
enough_space_for() { # <needed KB> <path> <what>
  local need="$1" free total reserve pct="${MIN_FREE_AFTER_PCT:-10}"
  free="$(disk_kb "$2" avail)"; total="$(disk_kb "$2" total)"
  if ! [[ "$free" =~ ^[0-9]+$ && "$total" =~ ^[0-9]+$ ]] || (( total == 0 )); then
    SPACE_ERROR="de vrije schijfruimte bij $2 kon niet worden bepaald"
    return 1
  fi
  reserve=$(( total * pct / 100 ))
  if (( free - need < reserve )); then
    SPACE_ERROR="te weinig vrije schijfruimte voor $3: nodig ongeveer $(( need / 1024 )) MB, vrij $(( free / 1024 )) MB en er moet $pct% van de schijf vrij blijven"
    return 1
  fi
  return 0
}

# ---------- before an update (Melding: TAK-0187) ----------
# servertaak 0002 makes sure there is a fresh backup and lets the new image migrate a throw-away copy of it before
# production is touched. A failure stops the update before `up`: the running version keeps running.

# Makes (or reuses) the backup before an update: the newest dump of the schema when it is younger than
# PRE_UPDATE_BACKUP_MAX_MINUTES (default 60, the nightly dump or an earlier update), otherwise a new safety dump.
# Sets UPDATE_BACKUP (file name in DUMP_DIR) and UPDATE_BACKUP_NEW (true when made now), or UPDATE_ERROR.
pre_update_backup() {
  local newest max="${PRE_UPDATE_BACKUP_MAX_MINUTES:-60}" need
  UPDATE_BACKUP=""; UPDATE_BACKUP_NEW=false; UPDATE_ERROR=""
  [ -s "$KEY_FILE" ] || { UPDATE_ERROR="geen hoofdsleutel; zonder back-up wordt niet bijgewerkt"; return 1; }
  newest="$(find "$DUMP_DIR" -maxdepth 1 -type f -name "$SCHEMA-*.dump.enc" -mmin "-$max" 2>/dev/null | sort | tail -n1)"
  if [ -n "$newest" ] && [[ "${newest##*/}" =~ $DUMP_NAME_RE ]]; then
    UPDATE_BACKUP="${newest##*/}"
    return 0
  fi
  prod_healthy || { UPDATE_ERROR="de database draait niet (healthy); geen back-up gemaakt"; return 1; }
  newest="$(find "$DUMP_DIR" -maxdepth 1 -type f -name "$SCHEMA-*.dump.enc" 2>/dev/null | sort | tail -n1)"
  need=$(( $(file_kb "${newest:-/nonexistent}") * 12 / 10 ))
  SPACE_ERROR=""
  enough_space_for "$need" "$DUMP_DIR" "de back-up vóór de update" || { UPDATE_ERROR="$SPACE_ERROR"; return 1; }
  UPDATE_BACKUP="$(safety_dump)" || { UPDATE_BACKUP=""; UPDATE_ERROR="de back-up vóór de update mislukte"; return 1; }
  UPDATE_BACKUP_NEW=true
}

# Lets <image> run its migrations once on a throw-away copy of the dump <name>: decrypt + HMAC check, a PostgreSQL of
# the production image on an internal network without exit, the roles and schema as ops/docker/db/10-roles.sh makes
# them, the dump restored as app_migrate, then `php artisan migrate` of the new image as app_migrate with a time limit
# (MIGRATION_DRYRUN_MAX_SECONDS, default 600). Everything is removed afterwards.
# Returns 0 = migrations ran, 1 = they failed or took too long (the update must stop), 2 = could not be carried out
# (the update goes on with a warning, as before this check). DRYRUN_MESSAGE holds the outcome in Dutch.
migration_dry_run() { # <image> <dump name>
  local image="$1" name="$2" work network="hub-proefmigratie-net-$$" container="hub-proefmigratie-db-$$" output rc=0 started
  local migrate="hub-proefmigratie-app-$$" limit="${MIGRATION_DRYRUN_MAX_SECONDS:-600}"
  DRYRUN_MESSAGE=""; DRYRUN_SECONDS=0
  work="$(mktemp -d)"; chmod 700 "$work"
  # shellcheck disable=SC2317
  dry_run_cleanup() { docker rm -f "$migrate" >/dev/null 2>&1; docker rm -f -v "$container" >/dev/null 2>&1; docker network rm "$network" >/dev/null 2>&1; rm -rf "$work"; }
  SOURCE_ERROR=""
  if ! verify_dump "$DUMP_DIR/$name" "$work"; then
    DRYRUN_MESSAGE="proefdraai overgeslagen: $SOURCE_ERROR"; dry_run_cleanup; return 2
  fi
  if ! docker network create --internal "$network" >/dev/null 2>&1; then
    DRYRUN_MESSAGE="proefdraai overgeslagen: wegwerpnetwerk maken mislukte"; dry_run_cleanup; return 2
  fi
  if ! docker run -d --name "$container" --memory "${TEST_MEMORY:-768m}" --network "$network" --network-alias db \
      -e POSTGRES_PASSWORD=wegwerp -e POSTGRES_HOST_AUTH_METHOD=trust -e POSTGRES_DB="$PROD_DB_NAME" "$(pg_image)" \
      postgres -c fsync=off -c synchronous_commit=off -c full_page_writes=off -c shared_buffers=64MB >/dev/null 2>&1 \
      || ! wait_pg "$container"; then
    DRYRUN_MESSAGE="proefdraai overgeslagen: de wegwerpdatabase startte niet"; dry_run_cleanup; return 2
  fi
  grep -v " SCHEMA - $SCHEMA " "$work/bron.lijst" >"$work/herstel.lijst"
  if ! docker exec -i "$container" psql -U postgres -d "$PROD_DB_NAME" -X -q -v ON_ERROR_STOP=1 >/dev/null 2>&1 <<SQL
CREATE ROLE app_migrate LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
CREATE ROLE app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT;
GRANT CONNECT, TEMPORARY ON DATABASE "$PROD_DB_NAME" TO app_migrate, app;
CREATE SCHEMA "$SCHEMA" AUTHORIZATION app_migrate;
REVOKE ALL ON SCHEMA "$SCHEMA" FROM PUBLIC;
GRANT USAGE ON SCHEMA "$SCHEMA" TO app;
ALTER ROLE app_migrate IN DATABASE "$PROD_DB_NAME" SET search_path = "$SCHEMA";
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA "$SCHEMA" GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA "$SCHEMA" GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO app;
SQL
  then
    DRYRUN_MESSAGE="proefdraai overgeslagen: rollen en schema in de wegwerpdatabase maken mislukte"; dry_run_cleanup; return 2
  fi
  if ! docker cp "$work/bron.dump" "$container:/tmp/bron.dump" >/dev/null 2>&1 || ! docker cp "$work/herstel.lijst" "$container:/tmp/herstel.lijst" >/dev/null 2>&1 \
    || ! docker exec "$container" pg_restore -U postgres -d "$PROD_DB_NAME" --role=app_migrate --no-owner --no-acl \
      --exit-on-error --single-transaction -L /tmp/herstel.lijst /tmp/bron.dump >/dev/null 2>"$work/restore.err"; then
    DRYRUN_MESSAGE="proefdraai overgeslagen: de back-up liet zich niet terugzetten in de wegwerpdatabase ($(grep -m1 error "$work/restore.err" | head -c 160))"
    dry_run_cleanup; return 2
  fi
  started="$(date +%s)"
  # `timeout` only stops the docker client: without an init in the container PHP (PID 1) ignores the signal and the
  # client waits forever. Hence --init, a hard stop 30 seconds later and a name to remove the container by.
  output="$(timeout -k 30 "$limit" docker run --rm --init --name "$migrate" --network "$network" --memory 256m --read-only \
    --tmpfs /tmp --tmpfs /var/www/html/bootstrap/cache:uid=82,gid=82 --tmpfs /var/www/html/storage:uid=82,gid=82 \
    --cap-drop ALL --security-opt no-new-privileges:true \
    -e APP_ENV=production -e APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" -e LOG_CHANNEL=stderr -e DB_CONNECTION=pgsql \
    -e DB_HOST=db -e DB_PORT=5432 -e DB_DATABASE="$PROD_DB_NAME" -e DB_SCHEMA="$SCHEMA" -e DB_SSLMODE=disable \
    -e DB_USERNAME=app_migrate -e DB_PASSWORD=wegwerp -e CACHE_STORE=array -e QUEUE_CONNECTION=sync \
    "$image" php artisan migrate --force --no-interaction 2>&1)" || rc=$?
  DRYRUN_SECONDS=$(( $(date +%s) - started ))
  dry_run_cleanup
  # 124 = stopped by timeout, 137 = killed after it (an earlier 137 is the memory limit).
  if [ "$rc" = 124 ] || { [ "$rc" = 137 ] && (( DRYRUN_SECONDS >= limit )); }; then
    DRYRUN_MESSAGE="de migraties duurden langer dan $limit seconden op een kopie van de gegevens"
    return 1
  fi
  if [ "$rc" != 0 ]; then
    DRYRUN_MESSAGE="de migraties faalden op een kopie van de gegevens: $(printf '%s' "$output" | grep -v '^ *$' | tail -n 2 | tr -cd '[:print:] ' | head -c 250)"
    return 1
  fi
  DRYRUN_MESSAGE="migraties geslaagd op een kopie van $name in ${DRYRUN_SECONDS} seconden"
}

# ---------- restore sources ----------

# The encrypted file of a dump source: `server` (pg-backup.sh dump) or `bestand` (uploaded or fetched from Drive by the
# app). Prints the path; returns 1 for an unknown or unsafe name.
dump_source_path() { # <server|bestand> <name>
  local path
  case "$1" in
    server) [[ "$2" =~ $DUMP_NAME_RE ]] || return 1; path="$DUMP_DIR/$2" ;;
    bestand) [[ "$2" =~ $FILE_NAME_RE ]] || return 1; path="$FILES_DIR/$2" ;;
    *) return 1 ;;
  esac
  [ -f "$path" ] && [ ! -L "$path" ] || return 1
  [ "$(stat -c %s "$path")" -le "$MAX_UPLOAD_BYTES" ] || return 1
  printf '%s' "$path"
}

# Checks an encrypted dump before it is used: HMAC (when there is one), decryptable, a pg_restore archive with tables of
# the schema. Sets SOURCE_NOTE (a remark for the report) or SOURCE_ERROR.
verify_dump() { # <encrypted file> <work dir>
  local file="$1" work="$2" mac_rc=0 contents
  SOURCE_NOTE=""
  check_mac "$file" || mac_rc=$?
  case "$mac_rc" in
    1) SOURCE_ERROR="De integriteitscontrole (HMAC) klopt niet: het bestand is gewijzigd of beschadigd, of de hoofdsleutel is anders."; return 1 ;;
    2) case "$file" in
         # A dump of pg-backup.sh always has its .hmac: without it the file was removed or swapped (TAK-0192, S-08).
         "$DUMP_DIR"/*) SOURCE_ERROR="Bij deze back-up ontbreekt het .hmac-bestand: de integriteit is niet te controleren, dus hij wordt niet gebruikt."; return 1 ;;
         *) SOURCE_NOTE="Geen integriteitscontrole (.hmac) bij dit bestand; alleen ontsleutelen en inhoud gecontroleerd." ;;
       esac ;;
  esac
  decrypt_file "$file" >"$work/bron.dump" 2>/dev/null || { SOURCE_ERROR="Het bestand is niet te ontsleutelen (geen back-up van deze server of een andere hoofdsleutel)."; return 1; }
  chmod 600 "$work/bron.dump"
  contents="$(docker exec -i "$PROD_DB_CONTAINER" pg_restore -l <"$work/bron.dump" 2>/dev/null || true)"
  grep -q " TABLE $SCHEMA " <<<"$contents" || { SOURCE_ERROR="Het bestand is geen database-back-up met tabellen van de app."; return 1; }
  printf '%s\n' "$contents" >"$work/bron.lijst"
}

# Turns any source into a plain pg_dump archive of the schema in <work>/bron.dump (+ its table of contents in
# bron.lijst). A physical backup is combined and started in a throw-away database first. Sets SOURCE_ERROR.
materialize_dump() { # <server|bestand|keten> <name> <work dir>
  local kind="$1" name="$2" work="$3" path network container
  SOURCE_ERROR=""; SOURCE_NOTE=""
  if [ "$kind" = keten ]; then
    [[ "$name" =~ $PHYS_NAME_RE ]] && [ -d "$PHYS_DIR/$name" ] || { SOURCE_ERROR="Onbekende back-up."; return 1; }
    combine_chain "$name" "$work" "$work/pgdata" || { SOURCE_ERROR="$COMBINE_ERROR"; return 1; }
    network="hub-bron-net-$$"; container="hub-bron-db-$$"
    docker network create --internal "$network" >/dev/null 2>&1 || { SOURCE_ERROR="Wegwerpnetwerk maken mislukte."; return 1; }
    if ! start_temp_pg "$container" "$work/pgdata" "$network"; then
      docker rm -f -v "$container" >/dev/null 2>&1; docker network rm "$network" >/dev/null 2>&1
      SOURCE_ERROR="De database uit de back-up startte niet."; return 1
    fi
    docker exec "$container" pg_dump -U postgres -d "$PROD_DB_NAME" -n "$SCHEMA" -Fc --no-owner --no-acl >"$work/bron.dump" 2>"$work/dump.err" \
      || SOURCE_ERROR="Dump uit de back-up mislukte: $(head -c 200 "$work/dump.err")"
    docker rm -f -v "$container" >/dev/null 2>&1; docker network rm "$network" >/dev/null 2>&1
    rm -rf "$work/pgdata"
    [ -z "$SOURCE_ERROR" ] || return 1
    chmod 600 "$work/bron.dump"
    docker exec -i "$PROD_DB_CONTAINER" pg_restore -l <"$work/bron.dump" >"$work/bron.lijst" 2>/dev/null || true
    grep -q " TABLE $SCHEMA " "$work/bron.lijst" || { SOURCE_ERROR="De back-up bevat geen tabellen van de app."; return 1; }
    return 0
  fi
  path="$(dump_source_path "$kind" "$name")" || { SOURCE_ERROR="Onbekend of ongeldig back-upbestand."; return 1; }
  verify_dump "$path" "$work"
}

# A pg_dump of the current schema, encrypted with .hmac next to the nightly dumps (the safety backup before a restore).
# Prints the file name. Waits for a nightly dump that is running (the lock of pg-backup.sh) and only keeps a complete
# pair of dump and .hmac: a dump without a valid .hmac is refused at a restore.
safety_dump() {
  local stamp final tmp
  exec 7>"$DUMP_DIR/.lock" || return 1
  flock -w "${DUMP_LOCK_WAIT_SEC:-900}" 7 || return 1
  stamp="$(TZ=Europe/Amsterdam date +%Y%m%d-%H%M%S)"
  final="$DUMP_DIR/$SCHEMA-$stamp.dump.enc"; tmp="$DUMP_DIR/.bezig-veiligheid-$stamp"
  docker exec "$PROD_DB_CONTAINER" pg_dump -U postgres -d "$PROD_DB_NAME" -n "$SCHEMA" -Fc --no-owner --no-acl 2>/dev/null | encrypt >"$tmp" \
    || { rm -f "$tmp"; return 1; }
  [ -s "$tmp" ] || { rm -f "$tmp"; return 1; }
  if ! mac_of "$tmp" >"$final.hmac" || ! [ -s "$final.hmac" ] || ! mv -f "$tmp" "$final"; then
    rm -f "$tmp" "$final.hmac"; return 1
  fi
  touch "$DUMP_DIR/laatste-geslaagd" 2>/dev/null || true
  basename "$final"
}

# Restores the plain dump <work>/bron.dump into the production database. <target> is the schema named in the archive and
# must not exist (a full restore renames the current one away first); its objects are owned by app_migrate. With
# read-only the role `app` may only read it; otherwise `app` gets the same table and function rights it has in
# <rights-from> (keeps the revokes of migrations, e.g. the append-only audit log). Sets RESTORE_ERROR.
restore_into_schema() { # <work dir> <target schema> <rights-from schema> <read-only true|false>
  local work="$1" target="$2" from="$3" read_only="$4" inside="/tmp/hub-herstel-$$"
  [[ "$target" =~ ^[a-z_][a-z0-9_]{0,62}$ && "$from" =~ ^[a-z_][a-z0-9_]{0,62}$ ]] || { RESTORE_ERROR="ongeldige schemanaam"; return 1; }
  # The archive's own CREATE SCHEMA is left out: the schema is made here with the right owner.
  grep -v " SCHEMA - $target " "$work/bron.lijst" >"$work/herstel.lijst"
  prod_psql -c "CREATE SCHEMA \"$target\" AUTHORIZATION app_migrate; REVOKE ALL ON SCHEMA \"$target\" FROM PUBLIC;" >/dev/null 2>"$work/schema.err" \
    || { RESTORE_ERROR="schema $target maken mislukte: $(head -c 200 "$work/schema.err")"; return 1; }
  docker cp "$work/bron.dump" "$PROD_DB_CONTAINER:$inside.dump" >/dev/null 2>&1 && docker cp "$work/herstel.lijst" "$PROD_DB_CONTAINER:$inside.lijst" >/dev/null 2>&1 \
    || { RESTORE_ERROR="de back-up kon niet naar de database-container"; return 1; }
  docker exec -u 0 "$PROD_DB_CONTAINER" chmod 644 "$inside.dump" "$inside.lijst" >/dev/null 2>&1 || true
  if ! docker exec "$PROD_DB_CONTAINER" pg_restore -U postgres -d "$PROD_DB_NAME" --role=app_migrate --no-owner --no-acl \
    --exit-on-error --single-transaction -L "$inside.lijst" "$inside.dump" >/dev/null 2>"$work/restore.err"; then
    docker exec -u 0 "$PROD_DB_CONTAINER" rm -f "$inside.dump" "$inside.lijst" >/dev/null 2>&1 || true
    RESTORE_ERROR="terugzetten mislukte: $(grep -m2 'error' "$work/restore.err" | tr '\n' ' ' | head -c 250)"; return 1
  fi
  docker exec -u 0 "$PROD_DB_CONTAINER" rm -f "$inside.dump" "$inside.lijst" >/dev/null 2>&1 || true
  if [ "$read_only" = true ]; then
    prod_psql -c "GRANT USAGE ON SCHEMA \"$target\" TO app; GRANT SELECT ON ALL TABLES IN SCHEMA \"$target\" TO app;" >/dev/null 2>&1 \
      || { RESTORE_ERROR="leesrecht geven mislukte"; return 1; }
    return 0
  fi
  prod_psql >/dev/null 2>"$work/grants.err" <<SQL || { RESTORE_ERROR="rechten zetten mislukte: $(head -c 200 "$work/grants.err")"; return 1; }
GRANT USAGE ON SCHEMA "$target" TO app;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA "$target" FROM PUBLIC;
DO \$\$
DECLARE grant_row record;
BEGIN
  FOR grant_row IN SELECT table_name, string_agg(privilege_type, ', ') AS privileges FROM information_schema.role_table_grants
      WHERE table_schema = '$from' AND grantee = 'app' GROUP BY table_name LOOP
    IF to_regclass(format('%I.%I', '$target', grant_row.table_name)) IS NOT NULL THEN
      EXECUTE format('GRANT %s ON %I.%I TO app', grant_row.privileges, '$target', grant_row.table_name);
    END IF;
  END LOOP;
  FOR grant_row IN SELECT DISTINCT p.oid::regprocedure::text AS signature FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
      WHERE n.nspname = '$from' AND has_function_privilege('app', p.oid, 'EXECUTE') LOOP
    BEGIN
      EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO app', replace(grant_row.signature, '$from.', '"$target".'));
    EXCEPTION WHEN undefined_function THEN NULL;
    END;
  END LOOP;
END
\$\$;
GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA "$target" TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA "$target" GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA "$target" GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO app;
ALTER DEFAULT PRIVILEGES FOR ROLE app_migrate IN SCHEMA "$target" GRANT EXECUTE ON FUNCTIONS TO app;
SQL
}

# Rewrites <work>/bron.dump so its schema is called <new name> instead of SCHEMA (pg_restore cannot rename): restore in
# a throw-away database without network, rename there, dump again. Sets SOURCE_ERROR.
rename_dump_schema() { # <work dir> <new name>
  local work="$1" new="$2" network="hub-hernoem-net-$$" container="hub-hernoem-db-$$" rc=0
  [[ "$new" =~ ^[a-z_][a-z0-9_]{0,62}$ ]] || { SOURCE_ERROR="ongeldige schemanaam"; return 1; }
  docker network create --internal "$network" >/dev/null 2>&1 || { SOURCE_ERROR="Wegwerpnetwerk maken mislukte."; return 1; }
  docker run -d --name "$container" --memory "${TEST_MEMORY:-768m}" --network "$network" -e POSTGRES_PASSWORD=wegwerp \
    -e POSTGRES_HOST_AUTH_METHOD=trust -e POSTGRES_DB="$PROD_DB_NAME" "$(pg_image)" >/dev/null 2>&1 && wait_pg "$container" || rc=1
  if [ "$rc" = 0 ]; then
    docker exec -i "$container" psql -U postgres -d "$PROD_DB_NAME" -q -c "CREATE ROLE app NOLOGIN; CREATE ROLE app_migrate NOLOGIN;" >/dev/null 2>&1 || true
    docker exec -i "$container" pg_restore -U postgres -d "$PROD_DB_NAME" --no-owner --no-acl <"$work/bron.dump" >/dev/null 2>&1 || true
    docker exec -i "$container" psql -U postgres -d "$PROD_DB_NAME" -q -v ON_ERROR_STOP=1 -c "ALTER SCHEMA \"$SCHEMA\" RENAME TO \"$new\";" >/dev/null 2>&1 || rc=1
    [ "$rc" = 0 ] && { docker exec "$container" pg_dump -U postgres -d "$PROD_DB_NAME" -n "$new" -Fc --no-owner --no-acl >"$work/hernoemd.dump" 2>/dev/null || rc=1; }
  fi
  docker rm -f -v "$container" >/dev/null 2>&1; docker network rm "$network" >/dev/null 2>&1
  [ "$rc" = 0 ] || { SOURCE_ERROR="De back-up kon niet als kopie worden klaargezet."; rm -f "$work/hernoemd.dump"; return 1; }
  mv -f "$work/hernoemd.dump" "$work/bron.dump"; chmod 600 "$work/bron.dump"
  docker exec -i "$PROD_DB_CONTAINER" pg_restore -l <"$work/bron.dump" >"$work/bron.lijst" 2>/dev/null || true
}

# ---------- WAL archive and base backups for the cloud copy (DB_MODE=eigen, ADR 0165, servertaak 0021) ----------
# PostgreSQL's archive_command copies each finished WAL file into WAL_SPOOL_DIR (plain, root/postgres only). The timer
# of 0021 compresses, encrypts (master key) and signs (.hmac) each one into the read-only mirror (backups/wal), where
# the app's Drive round picks it up. The newest full backup of 0009 is linked into backups/base under a name that holds
# its first WAL segment, so the WAL needed for a replay is known from the name alone. After each Drive round the app
# writes the names it saw on Drive to request/drive-gekopieerd.json; a local copy goes only when it is on Drive AND
# older than LOCAL_KEEP_MINUTES (one day). The newest base backup always stays.

WAL_FILE_RE='^([0-9A-F]{24}(\.[0-9A-F]{8}\.backup)?|[0-9A-F]{8}\.history)$'
WAL_OUT_RE='^wal-([0-9A-F]{24}(\.[0-9A-F]{8}\.backup)?|[0-9A-F]{8}\.history)\.gz\.enc$'
BASE_OUT_RE='^base-[0-9]{8}-[0-9]{6}-[0-9A-F]{24}\.tar\.enc$'
DRIVE_ACK_FILE="$REQUEST_DIR/drive-gekopieerd.json"
DRIVE_ACK_MAX_BYTES=1048576
LOCAL_KEEP_MINUTES="${LOCAL_KEEP_MINUTES:-1440}"

# The mirror directories for WAL and base backups: root:APP_GID 0750, like the mirror itself (servertaak 0005).
ensure_cloud_dirs() {
  local dir
  for dir in "$MIRROR_DIR" "$WAL_OUT_DIR" "$BASE_OUT_DIR"; do
    [ ! -L "$dir" ] || die "$dir is een symlink; weigert"
    install -d -m 0750 "$dir"
    chgrp "$APP_GID" "$dir" 2>/dev/null || log "LET OP: groep van $dir niet gezet; de app kan hem dan niet lezen"
  done
}

# Makes <file> and its .hmac readable for the app (root:APP_GID 0640). Never through a symlink.
publish_file() { # <file>
  local path
  for path in "$1" "$1.hmac"; do
    [ -f "$path" ] && [ ! -L "$path" ] || continue
    chgrp "$APP_GID" "$path" 2>/dev/null || true
    chmod 0640 "$path"
  done
}

# The first WAL segment a backup needs, from the WAL-Ranges of its backup_manifest (16 MB segments, the default).
start_segment() { # <backup_manifest>
  local timeline lsn high low
  timeline="$(grep -o '"Timeline": *[0-9]\+' "$1" 2>/dev/null | head -n1 | grep -o '[0-9]\+$')"
  lsn="$(grep -o '"Start-LSN": *"[0-9A-Fa-f]\+/[0-9A-Fa-f]\+"' "$1" 2>/dev/null | head -n1 | grep -o '[0-9A-Fa-f]\+/[0-9A-Fa-f]\+')"
  [[ "$timeline" =~ ^[0-9]+$ && "$lsn" =~ ^[0-9A-Fa-f]{1,8}/[0-9A-Fa-f]{1,8}$ ]] || return 1
  high="${lsn%/*}"; low="${lsn#*/}"
  printf '%08X%08X%08X' "$timeline" "$((16#$high))" "$(( 16#$low >> 24 ))"
}

# Links the newest full backup of 0009 into backups/base as base-<stamp>-<first segment>.tar.enc (+ .hmac).
# A hard link: no second copy on disk; another file system gets a copy.
publish_base() {
  local rel segment stamp out source
  rel="$(list_physical | grep -- '-volledig$' | tail -n1)"
  [ -n "$rel" ] || return 0
  segment="$(start_segment "$PHYS_DIR/$rel/backup_manifest")" || { log "eerste WAL-segment van $rel onbekend"; return 1; }
  stamp="${rel#*/}"; stamp="${stamp%-volledig}"
  out="$BASE_OUT_DIR/base-$stamp-$segment.tar.enc"
  [[ "${out##*/}" =~ $BASE_OUT_RE ]] || return 1
  [ -f "$out" ] && [ -f "$out.hmac" ] && return 0
  ensure_cloud_dirs
  source="$PHYS_DIR/$rel/data.tar.enc"
  [ -f "$source.hmac" ] || mac_of "$source" >"$source.hmac"
  rm -f "$out.bezig"
  ln "$source" "$out.bezig" 2>/dev/null || cp "$source" "$out.bezig" || { rm -f "$out.bezig"; return 1; }
  cp "$source.hmac" "$out.hmac" || { rm -f "$out.bezig"; return 1; }
  mv -f "$out.bezig" "$out"
  publish_file "$out"
  log "basisback-up klaargezet voor de Drive-kopie: ${out##*/}"
}

# Moves every finished WAL file from the spool into backups/wal: gzip, encrypt, check (decrypt + gzip -t), .hmac, then
# the spool file goes. Sets SHIPPED (count) and SHIP_ERROR. Stops at the first failure; the rest stays in the spool.
ship_wal() {
  local name file out
  SHIPPED=0; SHIP_ERROR=""
  [ -d "$WAL_SPOOL_DIR" ] && [ ! -L "$WAL_SPOOL_DIR" ] || return 0
  ensure_cloud_dirs
  while read -r name; do
    [[ "$name" =~ $WAL_FILE_RE ]] || continue
    file="$WAL_SPOOL_DIR/$name"
    [ -f "$file" ] && [ ! -L "$file" ] || continue
    out="$WAL_OUT_DIR/wal-$name.gz.enc"
    if ! gzip -c "$file" | encrypt >"$out.bezig" || ! decrypt_file "$out.bezig" 2>/dev/null | gzip -t 2>/dev/null; then
      rm -f "$out.bezig"; SHIP_ERROR="WAL-bestand $name kon niet worden versleuteld"; return 1
    fi
    mac_of "$out.bezig" >"$out.hmac.bezig" && mv -f "$out.hmac.bezig" "$out.hmac" && mv -f "$out.bezig" "$out" \
      || { rm -f "$out.bezig" "$out.hmac.bezig"; SHIP_ERROR="WAL-bestand $name kon niet worden weggezet"; return 1; }
    publish_file "$out"
    rm -f "$file"
    SHIPPED=$((SHIPPED + 1))
  done < <(find "$WAL_SPOOL_DIR" -maxdepth 1 -type f -printf '%f\n' 2>/dev/null | sort)
}

# The WAL, base and nightly dump names the app last saw on Google Drive (request/drive-gekopieerd.json). Only names in
# the exact form of the backups count; anything else in the file is ignored.
drive_copied() {
  [ -f "$DRIVE_ACK_FILE" ] && [ ! -L "$DRIVE_ACK_FILE" ] || return 0
  [ "$(stat -c %s "$DRIVE_ACK_FILE")" -le "$DRIVE_ACK_MAX_BYTES" ] || return 0
  grep -oE '"(wal|base|hub)-[0-9A-F.a-z-]+"' "$DRIVE_ACK_FILE" | tr -d '"' | while read -r name; do
    [[ "$name" =~ $WAL_OUT_RE || "$name" =~ $BASE_OUT_RE || "$name" =~ $DUMP_NAME_RE ]] && printf '%s\n' "$name"
  done | sort -u
}

# Local WAL and base copies: the ones on Drive and older than LOCAL_KEEP_MINUTES go (with their .hmac); the newest base
# backup always stays; half-written files of a crashed run go after six hours. Sets PRUNED (count).
prune_local_copies() {
  local copied newest_base dir name
  PRUNED=0
  copied="$(drive_copied)"
  newest_base="$(find "$BASE_OUT_DIR" -maxdepth 1 -type f -name 'base-*.tar.enc' -printf '%f\n' 2>/dev/null | sort | tail -n1)"
  for dir in "$WAL_OUT_DIR" "$BASE_OUT_DIR"; do
    [ -d "$dir" ] && [ ! -L "$dir" ] || continue
    while read -r name; do
      [[ "$name" =~ $WAL_OUT_RE || "$name" =~ $BASE_OUT_RE ]] || continue
      [ "$name" != "$newest_base" ] || continue
      grep -qxF -- "$name" <<<"$copied" || continue
      rm -f -- "${dir:?}/$name" "${dir:?}/$name.hmac"
      PRUNED=$((PRUNED + 1))
    done < <(find "$dir" -maxdepth 1 -type f -mmin "+$LOCAL_KEEP_MINUTES" -printf '%f\n' 2>/dev/null)
    find "$dir" -maxdepth 1 -type f -name '*.bezig' -mmin +360 -delete 2>/dev/null || true
  done
}

# Minutes since the oldest of the given files was last changed (0 when there is none).
oldest_minutes() { # <find args...>
  local oldest
  oldest="$(find "$@" -type f -printf '%T@\n' 2>/dev/null | sort -n | head -n1)"
  [ -n "$oldest" ] || { echo 0; return 0; }
  echo $(( ( $(date +%s) - ${oldest%.*} ) / 60 ))
}

# update/status/wal.json for Beheer and Bewaking (check `wal-archief`): archiver state, spool, what is not on Drive yet.
write_wal_status() { # [error message]
  local archiver archived_count failed_count last_archived last_failed spool spool_age pending=0 pending_age=0 copied name dir newest_epoch=0 mtime newest_base
  archiver="$(prod_psql -c "SELECT archived_count, failed_count, coalesce(to_char(last_archived_time AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'), ''), coalesce(to_char(last_failed_time AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'), '') FROM pg_stat_archiver" 2>/dev/null | head -n1)"
  IFS='|' read -r archived_count failed_count last_archived last_failed <<<"$archiver"
  [[ "$archived_count" =~ ^[0-9]+$ ]] || archived_count=0
  [[ "$failed_count" =~ ^[0-9]+$ ]] || failed_count=0
  [[ "$last_archived" =~ ^[0-9T:Z-]+$ ]] || last_archived=""
  [[ "$last_failed" =~ ^[0-9T:Z-]+$ ]] || last_failed=""
  spool="$(find "$WAL_SPOOL_DIR" -maxdepth 1 -type f 2>/dev/null | wc -l)"
  spool_age="$(oldest_minutes "$WAL_SPOOL_DIR" -maxdepth 1)"
  copied="$(drive_copied)"
  local now; now="$(date +%s)"
  for dir in "$WAL_OUT_DIR" "$BASE_OUT_DIR"; do
    while read -r mtime name; do
      [[ "$name" =~ $WAL_OUT_RE || "$name" =~ $BASE_OUT_RE ]] || continue
      mtime="${mtime%.*}"
      [[ "$name" =~ $WAL_OUT_RE ]] && (( mtime > newest_epoch )) && newest_epoch="$mtime"
      grep -qxF -- "$name" <<<"$copied" && continue
      pending=$((pending + 1))
      (( (now - mtime) / 60 > pending_age )) && pending_age=$(( (now - mtime) / 60 ))
    done < <(find "$dir" -maxdepth 1 -type f -printf '%T@ %f\n' 2>/dev/null)
  done
  newest_base="$(find "$BASE_OUT_DIR" -maxdepth 1 -type f -name 'base-*.tar.enc' -printf '%f\n' 2>/dev/null | sort | tail -n1)"
  write_status wal.json "{\"archive_mode\":\"$(prod_psql -c 'SHOW archive_mode' 2>/dev/null | head -n1 | tr -cd 'a-z')\",\"archived_count\":$archived_count,\"failed_count\":$failed_count,\"last_archived_at\":\"$last_archived\",\"last_failed_at\":\"$last_failed\",\"spool_files\":${spool:-0},\"spool_oldest_minutes\":$spool_age,\"newest_shipped_at\":\"$( (( newest_epoch > 0 )) && date -u -d "@$newest_epoch" +%Y-%m-%dT%H:%M:%SZ)\",\"newest_base\":\"$newest_base\",\"not_on_drive\":$pending,\"not_on_drive_oldest_minutes\":$pending_age,\"error\":\"$(json_text "${1:-}")\",\"checked_at\":\"$(now_utc)\"}"
}

# ---------- replaying WAL onto a base backup ----------
# Shared by the emergency restore (0009 --noodherstel-wal) and the weekly restore test at home (0022), so the test proves
# the code of the emergency (Melding: TAK-0539).

# Lines for postgresql.auto.conf: every WAL file comes from /wal, to the end, then promote; no archiving in the copy.
WAL_REPLAY_SETTINGS="restore_command = 'cp /wal/%f %p'
recovery_target_action = 'promote'
archive_mode = off
summarize_wal = off"

# Waits until PostgreSQL in <container> has replayed everything and accepts writes. 1 = it stopped or took too long; then
# REPLAY_ERROR holds its last error line.
wait_wal_replay() { # <container> <seconds>
  local deadline=$(( $(date +%s) + $2 )) recovering
  REPLAY_ERROR=""
  while (( $(date +%s) <= deadline )); do
    recovering="$(docker exec "$1" psql -U postgres -X -A -t -c 'SELECT pg_is_in_recovery()' 2>/dev/null | head -n1)"
    [ "$recovering" != f ] || return 0
    docker inspect -f '{{.State.Running}}' "$1" 2>/dev/null | grep -q true || break
    sleep "${READY_POLL_SEC:-2}"
  done
  # shellcheck disable=SC2034
  REPLAY_ERROR="$(docker logs "$1" 2>&1 | grep -E 'FATAL|PANIC|ERROR' | tail -n1 | tr -cd '[:print:]' | head -c 200)"
  return 1
}

# Whether PostgreSQL in <container> really replayed this WAL file. `grep -c` reads the log to the end; `grep -q` stops at
# the first hit, docker then gets SIGPIPE and pipefail turns a good restore into a failure.
wal_replayed() { # <container> <segment>
  docker logs "$1" 2>&1 | grep -c "restored log file \"$2\"" >/dev/null
}

wal_next() { # <segment name>: the name of the segment after it on the same timeline (16 MB segments: 256 per log file)
  [[ "${1:-}" =~ ^[0-9A-F]{24}$ ]] || return 0
  local log=$((16#${1:8:8})) seg=$((16#${1:16:8} + 1))
  [ "$seg" -le 255 ] || { seg=0; log=$((log + 1)); }
  printf '%s%08X%08X' "${1:0:8}" "$log" "$seg"
}
