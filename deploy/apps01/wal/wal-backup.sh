#!/usr/bin/env bash
# WAL archiving and base backups of the own PostgreSQL (structural gaps H-04: a recovery point of minutes instead of 24 hours).
# Runs on apps01 as root, started by two timers (host task 024):
#   wal-backup.sh base     every night: a full base backup (pg_basebackup) encrypted to backups/basebackup, clean up old
#                          base backups and the WAL they no longer need, then write the status;
#   wal-backup.sh status   every 10 minutes: only the status to update/status/wal-archive.json (reads pg_stat_archiver).
#
# How it fits together: PostgreSQL writes every closed WAL segment (and at least every archive_timeout = 300 s) compressed
# to wal-archive/ (archive_command, set by wal-setup.sh). A base backup plus the WAL after it allows recovery to any
# moment (pitr-restore.sh). The base backups are encrypted with the master key (like the dumps); the WAL archive, like
# pgdata, is unencrypted on the same disk: a copy off the server must be encrypted (VPS move).
#
# Data for the app: update/status/wal-archive.json (the app sanitises it; only this script writes it).
set -uo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
# On a server with servertaak 0010 only the newest KEEP_OLD_BASES (1) survive its daily clean-up, whatever is set here:
# a deliberate choice for disk space (Melding: TAK-0186). Point-in-time recovery then goes back to last night at most.
KEEP_BASE_DAYS="${KEEP_BASE_DAYS:-7}"
KEEP_NEWEST=2
BASE_DIR="$APP_DIR/backups/basebackup"
WAL_DIR="$APP_DIR/wal-archive"
KEY_FILE="$APP_DIR/secrets/master-key"
STATUS_DIR="$APP_DIR/update/status"
MODE="${1:-}"

log() { echo "[$(date '+%F %T')] $*"; }
now() { date -u +%Y-%m-%dT%H:%M:%SZ; }
json_text() { printf '%s' "$1" | tr -d '"\\' | tr '[:cntrl:]' ' ' | head -c 300; }
[[ "$MODE" == base || "$MODE" == status ]] || { echo "Gebruik: wal-backup.sh base|status" >&2; exit 2; }

umask 077
mkdir -p "$STATUS_DIR" "$BASE_DIR"
chmod 700 "$APP_DIR/backups" "$BASE_DIR" 2>/dev/null || true
exec 8>"$BASE_DIR/.lock"
flock -n 8 || { log "Er loopt al een basisback-up of statusronde; overslaan."; exit 0; }

psql_pg() { docker exec -i "$CONTAINER" psql -U postgres -d postgres -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }
encrypt() { openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY_FILE"; }
decrypt() { openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY_FILE"; }

LAST_ERROR=""
# Writes the status atomically (temp file + mv). Only numbers, times and fixed text; never secrets.
write_status() {
  local archiving="ok" archived_at="" failed_at="" archived_count=0 failed_count=0 base_name="" base_at="" base_bytes=0 base_count=0 oldest_at="" wal_bytes=0 wal_files=0 tmp enabled=false
  if [[ "$(docker inspect -f '{{.State.Health.Status}}' "$CONTAINER" 2>/dev/null || true)" == healthy ]]; then
    local row
    row="$(psql_pg -F '|' -c "SELECT current_setting('archive_mode'), COALESCE(to_char(last_archived_time AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'), ''), COALESCE(to_char(last_failed_time AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'), ''), archived_count, failed_count FROM pg_stat_archiver" 2>/dev/null || true)"
    IFS='|' read -r mode archived_at failed_at archived_count failed_count <<<"$row"
    [[ -n "$row" ]] || archiving="onbekend"
    [[ "${mode:-off}" == on || "${mode:-off}" == always ]] && enabled=true
    [[ "$archived_count" =~ ^[0-9]+$ ]] || archived_count=0
    [[ "$failed_count" =~ ^[0-9]+$ ]] || failed_count=0
    # A failed attempt newer than the last success = archiving is stuck right now.
    if [[ -n "$failed_at" && ( -z "$archived_at" || "$failed_at" > "$archived_at" ) ]]; then archiving="fout"; fi
  else
    archiving="onbekend"
  fi
  # A database that does not answer says nothing about the setting: "onbekend", never "uit".
  [[ "$enabled" == true || "$archiving" == onbekend ]] || archiving="uit"
  local newest oldest
  newest="$(ls -1t "$BASE_DIR"/base-*.tar.gz.enc 2>/dev/null | head -n1 || true)"
  oldest="$(ls -1t "$BASE_DIR"/base-*.tar.gz.enc 2>/dev/null | tail -n1 || true)"
  base_count="$(ls -1 "$BASE_DIR"/base-*.tar.gz.enc 2>/dev/null | wc -l)"
  if [[ -n "$newest" ]]; then
    base_name="$(basename "$newest")"; base_bytes="$(stat -c %s "$newest")"
    base_at="$(date -u -d "@$(stat -c %Y "$newest")" +%Y-%m-%dT%H:%M:%SZ)"
    oldest_at="$(date -u -d "@$(stat -c %Y "$oldest")" +%Y-%m-%dT%H:%M:%SZ)"
  fi
  wal_files="$(ls -1 "$WAL_DIR" 2>/dev/null | grep -cE '^[0-9A-F]{24}\.gz$' || true)"
  wal_bytes="$(du -sb "$WAL_DIR" 2>/dev/null | cut -f1)"; [[ "$wal_bytes" =~ ^[0-9]+$ ]] || wal_bytes=0
  tmp="$(mktemp "$STATUS_DIR/.tmp.XXXXXX")"
  printf '{"updatedAt":"%s","archiving":"%s","lastArchivedAt":"%s","lastFailedAt":"%s","archivedCount":%d,"failedCount":%d,"lastBase":{"name":"%s","at":"%s","bytes":%d},"baseCount":%d,"oldestBaseAt":"%s","wal":{"files":%d,"bytes":%d},"keepBaseDays":%d,"message":"%s"}\n' \
    "$(now)" "$archiving" "$archived_at" "$failed_at" "$archived_count" "$failed_count" "$(json_text "$base_name")" "$base_at" "$base_bytes" "$base_count" "$oldest_at" "$wal_files" "$wal_bytes" "$KEEP_BASE_DAYS" "$(json_text "$LAST_ERROR")" > "$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$STATUS_DIR/wal-archive.json"
}

if [[ "$MODE" == status ]]; then write_status; exit 0; fi

# ---------- Base backup ----------
fail() { LAST_ERROR="$1"; log "FOUT: $1"; write_status; exit 1; }
[[ -s "$KEY_FILE" ]] || fail "Geen hoofdsleutel; basisback-up niet mogelijk."
[[ "$(docker inspect -f '{{.State.Health.Status}}' "$CONTAINER" 2>/dev/null || true)" == healthy ]] || fail "De eigen PostgreSQL draait niet (healthy)."
[[ "$(psql_pg -c "SELECT current_setting('archive_mode')" 2>/dev/null || true)" == on ]] || fail "WAL-archivering staat niet aan (servertaak 024)."

STAMP="$(date +%Y%m%d-%H%M%S)"
FINAL="$BASE_DIR/base-$STAMP.tar.gz.enc"
TMP="$BASE_DIR/.bezig-$STAMP"
trap 'rm -f "$TMP" "$FINAL.hmac.bezig" "$FINAL.startwal.bezig"' EXIT
# The WAL segment from before the backup: recovery needs WAL from this segment on (starting slightly early is safe).
START_WAL="$(psql_pg -c "SELECT pg_walfile_name(pg_current_wal_lsn())" 2>/dev/null | head -n1 | tr -cd '0-9A-F')"
[[ "$START_WAL" =~ ^[0-9A-F]{24}$ ]] || fail "Het huidige WAL-segment is niet vast te stellen."

log "Basisback-up maken: $FINAL"
# -X none: the WAL after it comes from the archive. -D - -Ft -z: one compressed tar stream to stdout (one tablespace).
docker exec "$CONTAINER" pg_basebackup -U postgres -D - -Ft -z -X none --checkpoint=fast 2>/dev/null | encrypt > "$TMP"
codes=("${PIPESTATUS[@]}")
(( codes[0] == 0 && codes[1] == 0 )) && [[ -s "$TMP" ]] || fail "De basisback-up is leeg of mislukt."
# The last segment (with the end of the backup) must reach the archive before the backup is usable.
psql_pg -c "SELECT pg_switch_wal()" >/dev/null 2>&1 || true
# Check: decrypt, gzip integrity and that backup_label is inside (tar list first into a variable: a closed pipe is no error).
decrypt < "$TMP" | gzip -t 2>/dev/null || fail "De basisback-up is niet te ontsleutelen of beschadigd; niet bewaard."
listing="$( { decrypt < "$TMP" | gzip -dc | tar -tf - 2>/dev/null; } || true )"
grep -q '^backup_label$' <<<"$listing" || fail "De basisback-up bevat geen backup_label; niet bewaard."
mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY_FILE"; } | sha256sum | cut -d' ' -f1)"
openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$TMP" | cut -d' ' -f1 > "$FINAL.hmac.bezig" || fail "HMAC maken mislukt."
printf '%s\n' "$START_WAL" > "$FINAL.startwal.bezig"
mv -f "$FINAL.hmac.bezig" "$FINAL.hmac"; mv -f "$FINAL.startwal.bezig" "$FINAL.startwal"; mv -f "$TMP" "$FINAL"
log "Basisback-up klaar ($(stat -c %s "$FINAL") bytes), WAL vanaf $START_WAL"

# ---------- Clean up ----------
# Base backups older than KEEP_BASE_DAYS (the newest KEEP_NEWEST always stay), then WAL older than the oldest kept start.
index=0
while IFS= read -r file; do
  index=$((index + 1))
  (( index > KEEP_NEWEST )) || continue
  if (( ( $(date +%s) - $(stat -c %Y "$file") ) / 86400 > KEEP_BASE_DAYS )); then
    rm -f -- "$file" "$file.hmac" "$file.startwal"; log "Oude basisback-up verwijderd: $(basename "$file")"
  fi
done < <(ls -1t "$BASE_DIR"/base-*.tar.gz.enc 2>/dev/null)
oldest_start=""
while IFS= read -r file; do
  candidate="$(tr -cd '0-9A-F' < "$file.startwal" 2>/dev/null || true)"
  [[ "$candidate" =~ ^[0-9A-F]{24}$ ]] || continue
  [[ -z "$oldest_start" || "$candidate" < "$oldest_start" ]] && oldest_start="$candidate"
done < <(ls -1 "$BASE_DIR"/base-*.tar.gz.enc 2>/dev/null)
if [[ -n "$oldest_start" ]]; then
  removed=0
  while IFS= read -r wal; do
    name="$(basename "$wal" .gz)"
    if [[ "$name" < "$oldest_start" ]]; then rm -f -- "$wal"; removed=$((removed + 1)); fi
  done < <(ls -1 "$WAL_DIR"/*.gz 2>/dev/null | grep -E '/[0-9A-F]{24}\.gz$' || true)
  log "Oude WAL-segmenten verwijderd: $removed (bewaard vanaf $oldest_start)"
fi
write_status
log "Klaar"
