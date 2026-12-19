#!/usr/bin/env bash
# Sets up WAL archiving and daily base backups (structural gaps H-04; host task 024 and 035, via servertaken.sh).
# Does: directory wal-archive (owner postgres), compose.wal.yml in COMPOSE_FILE, PostgreSQL again with archive_mode=on,
# archive_command (gzip, atomic), archive_timeout=300 (restore point at most ~5 minutes old), the scripts wal-backup.sh
# and pitr-restore.sh, the systemd timers and a first base backup. When archiving does not become healthy (pg_switch_wal
# must reach the archive within a minute), everything goes back as it was. Runs as root on apps01; safe to repeat.
# The app (new stack, its own compose project) is not restarted: Laravel opens a new connection per request and its
# queue/scheduler reconnect after the short database restart (Melding: TAK-0204).
# Only for the test: APP_DIR, SOURCE_DIR (directory with the files), SYSTEMD_DIR, PG_CONTAINER, HEALTH_TRIES, TEST_AS_USER
# (skips the root check and chown), SKIP_FIRST_BASE (no first base backup) and ARCHIVE_WAIT_TRIES.
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
SOURCE_DIR="${SOURCE_DIR:?SOURCE_DIR ontbreekt (map met compose.wal.yml, de scripts en de units)}"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
PG_CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
HEALTH_TRIES="${HEALTH_TRIES:-40}"
OVERRIDE="compose.wal.yml"
ARCHIVE_COMMAND="test ! -f /wal-archive/%f.gz && gzip -c %p > /wal-archive/%f.gz.tmp && mv /wal-archive/%f.gz.tmp /wal-archive/%f.gz"

log() { echo "[wal] $*"; }
fail() { echo "FOUT: $*" >&2; exit 1; }

[[ "$(id -u)" -eq 0 || "${TEST_AS_USER:-}" == 1 ]] || fail "dit script moet als root draaien."
cd "$APP_DIR" || fail "$APP_DIR bestaat niet."
[[ -f .env ]] || fail ".env ontbreekt in $APP_DIR."
old_value="$(sed -n 's/^COMPOSE_FILE=//p' .env | tail -n1)"
[[ "$old_value" == *compose.localdb.yml* ]] || fail "de database draait niet als eigen PostgreSQL (COMPOSE_FILE zonder compose.localdb.yml)."
docker inspect -f '{{.State.Running}}' "$PG_CONTAINER" 2>/dev/null | grep -qx true || fail "de container $PG_CONTAINER draait niet."
for file in "$OVERRIDE" wal-backup.sh pitr-restore.sh aquatech-wal-base.service aquatech-wal-base.timer aquatech-wal-status.service aquatech-wal-status.timer aquatech-wal-pitr-test.service aquatech-wal-pitr-test.timer; do
  [[ -f "$SOURCE_DIR/$file" ]] || fail "$SOURCE_DIR/$file ontbreekt."
done

set_compose_file() {
  local tmp
  tmp="$(mktemp "$APP_DIR/.env.XXXXXX")"
  { grep -v '^COMPOSE_FILE=' .env || true; echo "COMPOSE_FILE=$1"; } > "$tmp"
  chmod --reference=.env "$tmp"; chown --reference=.env "$tmp"
  mv -f "$tmp" .env
}
wait_healthy() { # <container>
  local status=""
  for _ in $(seq 1 "$HEALTH_TRIES"); do
    status="$(docker inspect -f '{{.State.Health.Status}}' "$1" 2>/dev/null || true)"
    [[ "$status" == healthy ]] && return 0
    sleep "${HEALTH_SLEEP:-3}"
  done
  return 1
}
psql_admin() { docker exec -i "$PG_CONTAINER" psql -U postgres -d postgres -X -q -A -t -v ON_ERROR_STOP=1 "$@"; }

# Scripts and units in place (always refreshed, also when archiving is already on).
install -m 755 "$SOURCE_DIR/wal-backup.sh" "$APP_DIR/wal-backup.sh"
install -m 755 "$SOURCE_DIR/pitr-restore.sh" "$APP_DIR/pitr-restore.sh"
install -m 644 "$SOURCE_DIR/$OVERRIDE" "$APP_DIR/$OVERRIDE"
for unit in aquatech-wal-base aquatech-wal-status aquatech-wal-pitr-test; do
  install -m 644 "$SOURCE_DIR/$unit.service" "$SYSTEMD_DIR/$unit.service"
  install -m 644 "$SOURCE_DIR/$unit.timer" "$SYSTEMD_DIR/$unit.timer"
done
systemctl daemon-reload 2>/dev/null || true

already="$(psql_admin -c "SELECT current_setting('archive_mode')" 2>/dev/null || true)"
if [[ "$already" == on && "$old_value" == *"$OVERRIDE"* ]]; then
  log "WAL-archivering stond al aan; scripts en timers zijn vernieuwd."
else
  mkdir -p "$APP_DIR/wal-archive"
  pg_uid="$(docker exec "$PG_CONTAINER" id -u postgres 2>/dev/null || echo 999)"
  [[ "${TEST_AS_USER:-}" == 1 ]] || chown "$pg_uid:$pg_uid" "$APP_DIR/wal-archive"
  chmod 700 "$APP_DIR/wal-archive"
  new_value="$old_value"
  [[ "$new_value" == *"$OVERRIDE"* ]] || new_value="$old_value:$OVERRIDE"
  set_compose_file "$new_value"

  rollback() {
    log "Terugdraaien: archivering uit, $OVERRIDE uit COMPOSE_FILE"
    # Every ALTER SYSTEM in its own call: several statements in one -c form one transaction, which PostgreSQL refuses.
    local setting
    for setting in archive_mode archive_command archive_timeout; do
      psql_admin -c "ALTER SYSTEM RESET $setting" >/dev/null 2>&1 || true
    done
    set_compose_file "$old_value"
    docker compose up -d --force-recreate postgres >/dev/null 2>&1 || true
    wait_healthy "$PG_CONTAINER" || log "Let op: PostgreSQL is na het terugdraaien niet healthy; zie docker compose logs --tail 60 postgres"
    fail "$1"
  }

  log "PostgreSQL opnieuw met de archiefmap (de database is kort niet bereikbaar)"
  docker compose up -d --force-recreate postgres >/dev/null || rollback "docker compose up postgres mislukte."
  wait_healthy "$PG_CONTAINER" || rollback "PostgreSQL werd niet healthy met de archiefmap."
  psql_admin -c "ALTER SYSTEM SET archive_command = '${ARCHIVE_COMMAND//\'/\'\'}'" >/dev/null || rollback "archive_command instellen mislukte."
  psql_admin -c "ALTER SYSTEM SET archive_timeout = 300" >/dev/null || rollback "archive_timeout instellen mislukte."
  psql_admin -c "ALTER SYSTEM SET archive_mode = 'on'" >/dev/null || rollback "archive_mode instellen mislukte."
  # archive_mode needs a restart of PostgreSQL.
  docker restart "$PG_CONTAINER" >/dev/null || rollback "PostgreSQL herstarten mislukte."
  wait_healthy "$PG_CONTAINER" || rollback "PostgreSQL werd niet healthy na het aanzetten van archive_mode."

  # Check: a forced WAL segment must be in the archive within a minute.
  psql_admin -c "SELECT pg_switch_wal()" >/dev/null || rollback "pg_switch_wal mislukte."
  archived=0
  for _ in $(seq 1 "${ARCHIVE_WAIT_TRIES:-20}"); do
    if ls "$APP_DIR"/wal-archive/*.gz >/dev/null 2>&1; then archived=1; break; fi
    sleep "${ARCHIVE_WAIT_SLEEP:-3}"
  done
  (( archived == 1 )) || rollback "er kwam geen WAL-segment in het archief; archive_command werkt niet (zie docker logs $PG_CONTAINER)."
fi

systemctl enable --now aquatech-wal-base.timer aquatech-wal-status.timer aquatech-wal-pitr-test.timer >/dev/null 2>&1 || true
log "Eerste basisback-up maken"
if [[ "${SKIP_FIRST_BASE:-}" != 1 ]]; then bash "$APP_DIR/wal-backup.sh" base || fail "de eerste basisback-up mislukte (zie hierboven); de archivering zelf staat wel aan."; fi
log "Klaar: WAL-archivering staat aan (herstelpunt ~5 minuten), basisback-up elke nacht, status in Beheer > Systeem > Bewaking."
