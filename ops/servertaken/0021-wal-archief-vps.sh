#!/usr/bin/env bash
# Servertaak 0021 — backups on a stack with its own database (the VPS): one day local, the rest in the cloud (ADR 0165).
# Doel:      everything the backups on apps01 do, on a stand-alone stack (DB_MODE=eigen):
#              - nightly encrypted dump (deploy/apps01/localdb/pg-backup.sh against <stack>-db-1, unit hub-pg-dump.timer)
#              - weekly full backup = base backup (servertaak 0009 with BACKUP_CHAIN=off, schedule from the app)
#              - WAL archiving: PostgreSQL's archive_command writes each finished WAL file to <stack>/wal-spool; every
#                five minutes this task compresses, encrypts and signs it into the read-only mirror (backups/wal) and
#                links the newest base backup into backups/base. The app's Drive round uploads both (folders wal/ and
#                base/ next to the dumps) and reports what is on Drive; a local copy goes only when it is on Drive and
#                older than one day. The newest base backup always stays.
#              - the read-only mirror for the app (0005), disk report (0008), retention (0010, KEEP_HUB_DUMPS=1)
#            The restore test does not run here: the home Proxmox pulls the backups through the app (servertaak 0022).
# Gebruik:   sudo ops/servertaken/0021-wal-archief-vps.sh <stack> --installeren|--timer|--diagnose|--sleutel-zetten
#              --sleutel-zetten  reads the master key from stdin (paste it from the vault, then Ctrl-D); only when there
#                                is none yet. Use the SAME key as on the Proxmox (servertaak 0022) and in the vault.
#              --installeren     .env (BACKUP_HOME, BACKUP_CHAIN=off, KEEP_HUB_DUMPS=1), directories, WAL archiving on
#                                (restarts the database once when it was off: the app is away for a few seconds),
#                                units, then 0005, 0008, 0009 and 0010 --installeren and one run.
#              --timer           called by hub-wal.timer: ship WAL, publish the base backup, prune, status
#              --diagnose        read only: units, archiver, spool, mirror, status
# Vereist:   root; DB_MODE=eigen in <stack>/.env; the stack running on a version whose compose.db.yaml mounts
#            /wal-spool (0001 on the new SHA + 0002 --force); the master key (--sleutel-zetten).
# Duur:      seconds; --installeren also makes the first full backup (minutes).
# Idempotent: yes.
# Terugdraaien: `systemctl disable --now hub-wal.timer hub-pg-dump.timer` and remove their units;
#            `ALTER SYSTEM SET archive_mode = off` + database restart stops the archiving. The mirror and the
#            files on Drive stay; nothing in the database changes.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
UNIT_PREFIX="$(unit_prefix)"
MODE="${2:-}"
[[ "$MODE" =~ ^(--installeren|--timer|--diagnose|--sleutel-zetten)$ ]] || die "geef --installeren, --timer, --diagnose of --sleutel-zetten"
[ "$(id -u)" = 0 ] || die "draai als root"
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = eigen ] || die "alleen voor een stack met een eigen database (DB_MODE=eigen); apps01 gebruikt 0009 met de ketens"
require_cmd docker openssl flock gzip find sha256sum

# Sets KEY=value in .env when the key is not there yet; never changes an existing value.
env_default() { # <key> <value>
  grep -qE "^$1=" "$STACK_DIR/.env" && return 0
  printf '%s=%s\n' "$1" "$2" >>"$STACK_DIR/.env"
  log ".env: $1=$2"
}
# Without BACKUP_HOME in .env the key would land in the directory of apps01 (Melding: TAK-0335): use the stack's own.
if [ -z "${OLD_APP_DIR:-}" ] && ! grep -qE '^BACKUP_HOME=' "$STACK_DIR/.env"; then OLD_APP_DIR="$STACK_DIR/server"; fi
# Only once the key is there: 0002 reads BACKUP_HOME as "this stack has backups" and refuses to update without a key.
if [ "$MODE" = --installeren ] && [ -s "${KEY_FILE:-${OLD_APP_DIR:-$(backup_home)}/secrets/master-key}" ]; then
  env_default BACKUP_HOME "$STACK_DIR/server"
  env_default BACKUP_CHAIN off
  env_default KEEP_HUB_DUMPS 1
fi
source "$(dirname "$0")/back-up-lib.sh"

TASK_DIR="$(cd "$(dirname "$0")" && pwd)"
UNITS="${SYSTEMD_DIR:-/etc/systemd/system}"
# Every finished WAL file lands in the spool through this command (inside the database container, as postgres). An
# existing file with the same content counts as done (a retry after a crash); a different one is an error, never
# overwritten.
ARCHIVE_COMMAND='if [ -f /wal-spool/%f ]; then cmp -s %p /wal-spool/%f; else cp %p /wal-spool/%f.tmp && mv /wal-spool/%f.tmp /wal-spool/%f; fi'
ARCHIVE_TIMEOUT="${ARCHIVE_TIMEOUT:-15min}"

set_key() {
  [ ! -s "$KEY_FILE" ] || die "er staat al een hoofdsleutel in $KEY_FILE; die wordt nooit overschreven"
  install -d -m 0700 "$OLD_APP_DIR" "$OLD_APP_DIR/secrets"
  local tmp
  tmp="$(mktemp "$OLD_APP_DIR/secrets/.sleutel-XXXXXX")"
  log "plak de hoofdsleutel uit de wachtwoordkluis (je ziet niets), druk op Enter en sluit af met Ctrl-D"
  # Never on the screen: echo off while a terminal types the key, back on also after an interruption.
  if [ -t 0 ]; then trap 'stty echo' EXIT; stty -echo; fi
  head -c 4096 | tr -d '\r' >"$tmp"
  if [ -t 0 ]; then stty echo; trap - EXIT; fi
  [ "$(tr -d '[:space:]' <"$tmp" | wc -c)" -ge 32 ] || { rm -f "$tmp"; die "sleutel te kort (minstens 32 tekens); niets opgeslagen"; }
  chmod 0400 "$tmp"; mv -f "$tmp" "$KEY_FILE"
  log "hoofdsleutel opgeslagen in $KEY_FILE (0400, alleen root); vingerafdruk $(sha256sum "$KEY_FILE" | cut -c1-12)"
}

wait_healthy() {
  local attempt
  for attempt in $(seq 1 60); do prod_healthy && return 0; sleep "${READY_POLL_SEC:-2}"; done
  return 1
}

# WAL archiving on in the stack's own PostgreSQL. archive_mode needs a restart; the other settings a reload.
enable_archiving() {
  local uid was
  prod_healthy || die "de database ($PROD_DB_CONTAINER) draait niet (healthy)"
  docker exec "$PROD_DB_CONTAINER" test -d /wal-spool \
    || die "de database heeft nog geen map /wal-spool: zet de stack eerst op de nieuwe versie (0001 op de nieuwe SHA, dan 0002 $STACK --force)"
  uid="$(docker exec "$PROD_DB_CONTAINER" id -u postgres 2>/dev/null | tr -cd '0-9')"
  [[ "$uid" =~ ^[0-9]+$ ]] || die "gebruiker postgres in de database-container onbekend"
  [ ! -L "$WAL_SPOOL_DIR" ] || die "$WAL_SPOOL_DIR is een symlink; weigert"
  install -d -m 0700 "$WAL_SPOOL_DIR" && chown "$uid:$uid" "$WAL_SPOOL_DIR" || die "spoolmap $WAL_SPOOL_DIR klaarzetten mislukt"
  was="$(prod_psql -c 'SHOW archive_mode' | head -n1)"
  prod_psql >/dev/null <<SQL || die "WAL-archivering instellen mislukt"
ALTER SYSTEM SET archive_mode = on;
ALTER SYSTEM SET archive_command = '$ARCHIVE_COMMAND';
ALTER SYSTEM SET archive_timeout = '$ARCHIVE_TIMEOUT';
ALTER SYSTEM SET wal_recycle = off;
SELECT pg_reload_conf();
SQL
  if [ "$was" != on ]; then
    log "database herstarten om archive_mode aan te zetten (de app is een paar seconden weg)"
    docker restart "$PROD_DB_CONTAINER" >/dev/null || die "database herstarten mislukt"
    wait_healthy || die "de database werd niet gezond na de herstart"
  fi
  [ "$(prod_psql -c 'SHOW archive_mode' | head -n1)" = on ] || die "archive_mode staat niet aan"
  # A first WAL file now, so the chain starts and the archiving is checked straight away.
  prod_psql -c 'SELECT pg_switch_wal()' >/dev/null 2>&1 || true
  log "WAL-archivering staat aan (naar $WAL_SPOOL_DIR, uiterlijk elke $ARCHIVE_TIMEOUT een bestand)"
}

install_units() {
  local task="$TASK_DIR/0021-wal-archief-vps.sh" dump="$REPO_DIR/deploy/apps01/localdb/pg-backup.sh"
  [ -f "$dump" ] || die "$dump ontbreekt in de repo-checkout"
  # Two stacks on one server do not dump at the same moment.
  local dump_at=01:30; [ "$UNIT_PREFIX" = hub ] || dump_at=02:00
  cat >"$UNITS/$UNIT_PREFIX-wal.service" <<UNIT
[Unit]
Description=AquaTech WAL-bestanden en basisback-up klaarzetten voor Google Drive (servertaak 0021)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task $STACK --timer
TimeoutStartSec=1800
UNIT
  cat >"$UNITS/$UNIT_PREFIX-wal.timer" <<UNIT
[Unit]
Description=AquaTech WAL-bestanden elke vijf minuten klaarzetten
[Timer]
OnCalendar=*:0/5
Persistent=true
[Install]
WantedBy=timers.target
UNIT
  cat >"$UNITS/$UNIT_PREFIX-pg-dump.service" <<UNIT
[Unit]
Description=AquaTech nachtelijke dump van de database (servertaak 0021)
[Service]
Type=oneshot
Environment=APP_DIR=$OLD_APP_DIR
Environment=PG_CONTAINER=$PROD_DB_CONTAINER
ExecStart=/usr/bin/env bash $dump
TimeoutStartSec=3600
UNIT
  cat >"$UNITS/$UNIT_PREFIX-pg-dump.timer" <<UNIT
[Unit]
Description=AquaTech nachtelijke dump ($dump_at)
[Timer]
OnCalendar=*-*-* $dump_at:00
Persistent=true
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now "$UNIT_PREFIX-wal.timer" "$UNIT_PREFIX-pg-dump.timer"
  log "units $UNIT_PREFIX-wal.timer (elke 5 minuten) en $UNIT_PREFIX-pg-dump.timer ($dump_at) staan aan"
}

run_timer() {
  local error=""
  exec 7>"$STACK_DIR/.wal.lock"
  flock -n 7 || { log "er loopt al een ronde"; return 0; }
  [ -s "$KEY_FILE" ] || { write_wal_status "Geen hoofdsleutel op de server: WAL-bestanden blijven in de spool (servertaak 0021 --sleutel-zetten)."; return 1; }
  ship_wal || error="$SHIP_ERROR"
  publish_base || error="${error:-De basisback-up kon niet worden klaargezet.}"
  prune_local_copies
  write_wal_status "$error"
  log "WAL: $SHIPPED klaargezet, $PRUNED lokaal opgeruimd${error:+, FOUT: $error}"
  [ -z "$error" ]
}

case "$MODE" in
  --sleutel-zetten) set_key ;;
  --diagnose)
    for unit in "$UNIT_PREFIX-wal.timer" "$UNIT_PREFIX-pg-dump.timer" "$UNIT_PREFIX-back-ups.timer" "$UNIT_PREFIX-back-up-aanvraag.path" "$UNIT_PREFIX-back-ups-zichtbaar.path" "$UNIT_PREFIX-schijfruimte.timer"; do
      printf '  %-30s %s\n' "$unit" "$(systemctl is-active "$unit" 2>/dev/null || true)"
    done
    # The fingerprint to compare with the Proxmox (0022 --diagnose) and the vault; never the key itself.
    echo "  hoofdsleutel: $([ -s "$KEY_FILE" ] && echo "aanwezig, vingerafdruk $(key_fingerprint)" || echo ONTBREEKT) ($KEY_FILE)"
    echo "  app-sleutel: $([ -s "$STACK_DIR/secrets/app_key" ] && echo "aanwezig, vingerafdruk $(app_key_fingerprint)" || echo ONTBREEKT)"
    echo "  archive_mode: $(prod_psql -c 'SHOW archive_mode' 2>/dev/null | head -n1)"
    echo "  archiver: $(prod_psql -c 'SELECT archived_count, failed_count, last_archived_wal, last_failed_wal FROM pg_stat_archiver' 2>/dev/null | head -n1)"
    echo "  spool: $(find "$WAL_SPOOL_DIR" -maxdepth 1 -type f 2>/dev/null | wc -l) bestanden"
    echo "  wal/: $(find "$WAL_OUT_DIR" -maxdepth 1 -name 'wal-*.gz.enc' 2>/dev/null | wc -l) bestanden; base/: $(find "$BASE_OUT_DIR" -maxdepth 1 -name 'base-*.tar.enc' -printf '%f ' 2>/dev/null)"
    [ -f "$STATUS_DIR/wal.json" ] && echo "  wal.json: $(head -c 600 "$STATUS_DIR/wal.json")"
    journalctl -u "$UNIT_PREFIX-wal.service" -u "$UNIT_PREFIX-pg-dump.service" -n 10 --no-pager 2>/dev/null | sed 's/^/    /' || true
    ;;
  --installeren)
    [ -s "$KEY_FILE" ] || die "geen hoofdsleutel in $KEY_FILE: draai eerst $0 $STACK --sleutel-zetten (dezelfde sleutel als op de Proxmox en in de kluis)"
    install -d -m 0700 "$OLD_APP_DIR/backups" "$DUMP_DIR"
    install -d -m 0755 "$UPDATE_DIR" "$STATUS_DIR"
    ensure_cloud_dirs
    enable_archiving
    install_units
    # The rest of the backup set-up of apps01, for this stack: mirror, schedule and restore buttons, disk report, retention.
    for other in 0005-back-ups-zichtbaar.sh 0009-back-ups-beheren.sh 0008-schijfgebruik.sh 0010-schijfruimte-vrijmaken.sh; do
      log "== $other --installeren =="
      bash "$TASK_DIR/$other" "$STACK" --installeren || log "LET OP: $other --installeren gaf een fout; zie hierboven"
    done
    [ -n "$(find "$DUMP_DIR" -maxdepth 1 -name 'hub-*.dump.enc' 2>/dev/null)" ] || systemctl start "$UNIT_PREFIX-pg-dump.service" || log "LET OP: eerste dump mislukt"
    run_timer || true
    log "klaar. Koppel Google Drive in Beheer > Systeem > Back-ups en maak daar het token voor de hersteltest op de Proxmox."
    ;;
  --timer) run_timer ;;
esac
