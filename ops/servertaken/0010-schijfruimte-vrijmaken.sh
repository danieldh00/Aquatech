#!/usr/bin/env bash
# Servertaak 0010 — free disk space on the server with a fixed retention (Melding: TAK-0186).
# Doel:      bring the server back to at least TARGET_FREE_PCT (30%) free, so updates (8 GB limit in lib.sh), backups and
#            the restore test keep working, and keep it there with a daily timer. Only old copies go; what is kept:
#              - nightly dumps of the new stack (backups/postgres/hub-*.dump.enc): the newest KEEP_HUB_DUMPS (7);
#                the physical backup chains of servertaak 0009 are the main backup and are never touched here.
#                With KEEP_HUB_DUMPS below 3 (the VPS keeps 1) a dump beyond that number only goes when the app reported
#                it on Google Drive (update/request/drive-gekopieerd.json). Without that report the newest 3 stay, with a
#                LET OP line: never the only copy, and still bounded so the disk cannot fill up (Melding: TAK-0335)
#              - nightly dumps of the old app (backups/postgres/aquatech-*.dump.enc): the newest KEEP_OLD_DUMPS (3),
#                so the fallback to the old app (0004 --terugval) always has a recent dump
#              - app backups of the old app (aquatech-*.db.enc): the newest KEEP_OLD_APP_BACKUPS (3)
#              - base backups of the old app (backups/basebackup/base-*.tar.gz.enc): the newest KEEP_OLD_BASES (1),
#                and the WAL archive (wal-archive/*.gz) only from the start of the oldest kept base backup
#              - Docker: only images of the hub repos that nothing uses (not current, previous or prev-<stack>); no
#                host-wide prune, never containers, volumes, networks or images of the old app (ops/CLAUDE.md)
#            Never touched: the master key and other secrets, pgdata of any database, the physical chains (fysiek/),
#            the restore-test and status files, the `laatste-geslaagd` marker. Every removed dump also leaves the
#            read-only mirror of servertaak 0005 (hard link), otherwise no space would be freed.
# Gebruik:   sudo ops/servertaken/0010-schijfruimte-vrijmaken.sh <hub-prod|stack with its own database> [--uitvoeren|--installeren]
#              zonder optie   dry run: lists what would go, with sizes and the expected free percentage; removes nothing
#              --uitvoeren    removes it, reports free space before and after, refreshes schijf.json (servertaak 0008)
#              --installeren  daily timer hub-schijfruimte.timer (05:45, before the backups and the 06:15 report) that
#                             runs --uitvoeren, and one run now
# Vereist:   root; docker, du, df, find; servertaak 0005 (mirror) and 0008 (schijf.json) done.
# Duur:      seconds to a minute.
# Idempotent: yes; a second run finds nothing more to remove.
# Terugdraaien: removed copies cannot come back (the newest ones are always kept, Google Drive keeps its own copies).
#            Stop the timer with `systemctl disable --now hub-schijfruimte.timer` and remove the two units in
#            /etc/systemd/system.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
source "$HERE/lib.sh"

use_stack "${1:-}"
UNIT_PREFIX="$(unit_prefix)"
MODE="${2:-}"
require_backup_stack
[[ -z "$MODE" || "$MODE" == --uitvoeren || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --uitvoeren of --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker du df find

# OLD_APP_DIR, DUMP_DIR, MIRROR_DIR and drive_copied.
source "$HERE/back-up-lib.sh"
BASE_DIR="${BASE_DIR:-$OLD_APP_DIR/backups/basebackup}"
WAL_DIR="${WAL_DIR:-$OLD_APP_DIR/wal-archive}"
OLD_APP_BACKUP_DIRS="${OLD_APP_BACKUP_DIRS:-$OLD_APP_DIR/backups $OLD_APP_DIR/data/backups}"
DOCKER_ROOT="${DOCKER_DATA_ROOT:-/var/lib/docker}"
# The VPS keeps one day locally (ADR 0165): KEEP_HUB_DUMPS=1 in the stack's .env (servertaak 0021 sets it).
KEEP_HUB_DUMPS="${KEEP_HUB_DUMPS:-$(env_get KEEP_HUB_DUMPS "$STACK_DIR/.env" 2>/dev/null || true)}"
KEEP_HUB_DUMPS="${KEEP_HUB_DUMPS:-7}"
KEEP_OLD_DUMPS="${KEEP_OLD_DUMPS:-3}"
KEEP_OLD_APP_BACKUPS="${KEEP_OLD_APP_BACKUPS:-3}"
KEEP_OLD_BASES="${KEEP_OLD_BASES:-1}"
TARGET_FREE_PCT="${TARGET_FREE_PCT:-30}"
for number in "$KEEP_HUB_DUMPS" "$KEEP_OLD_DUMPS" "$KEEP_OLD_APP_BACKUPS" "$KEEP_OLD_BASES"; do
  [[ "$number" =~ ^[0-9]+$ ]] && (( number >= 1 )) || die "elke KEEP_* moet minstens 1 zijn (de nieuwste kopie blijft altijd)"
done

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  cat >"$units/$UNIT_PREFIX-schijfruimte.service" <<UNIT
[Unit]
Description=AquaTech schijfruimte vrijmaken (servertaak 0010)
[Service]
Type=oneshot
Environment=OLD_APP_DIR=$OLD_APP_DIR
ExecStart=/usr/bin/env bash $REPO_DIR/ops/servertaken/0010-schijfruimte-vrijmaken.sh $STACK --uitvoeren
UNIT
  cat >"$units/$UNIT_PREFIX-schijfruimte.timer" <<UNIT
[Unit]
Description=Dagelijks oude back-upkopieen opruimen
[Timer]
OnCalendar=*-*-* 05:45:00
Persistent=true
Unit=$UNIT_PREFIX-schijfruimte.service
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now "$UNIT_PREFIX-schijfruimte.timer"
  log "unit $UNIT_PREFIX-schijfruimte.timer staat aan (dagelijks 05:45)"
  MODE=--uitvoeren
fi

# Size of a path in KB (0 when missing).
size_kb() { [ -e "$1" ] || { echo 0; return; }; du -xsk "$1" 2>/dev/null | awk '{ print $1 + 0 }'; }

CANDIDATES=()
# Adds the files matching <glob> in <dir> beyond the newest <keep> (by name: the names carry the time) to CANDIDATES.
beyond_newest() { # <dir> <glob> <keep>
  local dir="$1" index=0 file
  [ -d "$dir" ] && [ ! -L "$dir" ] || return 0
  while read -r file; do
    [ -n "$file" ] || continue
    index=$((index + 1))
    (( index > $3 )) || continue
    CANDIDATES+=("$file")
  done < <(find "$dir" -maxdepth 1 -type f -name "$2" 2>/dev/null | sort -r)
}

# Dumps that are only on this server: at least this many stay when KEEP_HUB_DUMPS is lower.
KEEP_UNCOPIED_DUMPS=3
if (( KEEP_HUB_DUMPS >= KEEP_UNCOPIED_DUMPS )); then
  beyond_newest "$DUMP_DIR" 'hub-*.dump.enc' "$KEEP_HUB_DUMPS"
else
  copied="$(drive_copied)"; index=0; uncopied=0
  while read -r file; do
    [ -n "$file" ] || continue
    index=$((index + 1))
    (( index > KEEP_HUB_DUMPS )) || continue
    if (( index > KEEP_UNCOPIED_DUMPS )) || grep -qxF -- "${file##*/}" <<<"$copied"; then CANDIDATES+=("$file"); else uncopied=$((uncopied + 1)); fi
  done < <(find "$DUMP_DIR" -maxdepth 1 -type f -name 'hub-*.dump.enc' 2>/dev/null | sort -r)
  (( uncopied == 0 )) || log "LET OP: $uncopied dump(s) meer dan $KEEP_HUB_DUMPS bewaard, want ze staan nog niet op Google Drive (koppel Drive in Beheer > Systeem > Back-ups)"
fi
beyond_newest "$DUMP_DIR" 'aquatech-*.dump.enc' "$KEEP_OLD_DUMPS"
for dir in $OLD_APP_BACKUP_DIRS; do beyond_newest "$dir" 'aquatech-*.db.enc' "$KEEP_OLD_APP_BACKUPS"; done
beyond_newest "$BASE_DIR" 'base-*.tar.gz.enc' "$KEEP_OLD_BASES"

# WAL before the start of the oldest base backup that stays is not needed for any recovery.
oldest_start=""
while read -r base; do
  [ -n "$base" ] || continue
  for candidate in "${CANDIDATES[@]}"; do [ "$candidate" = "$base" ] && continue 2; done
  start="$(tr -cd '0-9A-F' <"$base.startwal" 2>/dev/null || true)"
  [[ "$start" =~ ^[0-9A-F]{24}$ ]] || continue
  [[ -z "$oldest_start" || "$start" < "$oldest_start" ]] && oldest_start="$start"
done < <(find "$BASE_DIR" -maxdepth 1 -type f -name 'base-*.tar.gz.enc' 2>/dev/null)
WAL_COUNT=0
if [ -n "$oldest_start" ] && [ -d "$WAL_DIR" ] && [ ! -L "$WAL_DIR" ]; then
  while read -r wal; do
    [ -n "$wal" ] || continue
    name="${wal##*/}"; name="${name%.gz}"
    [[ "$name" < "$oldest_start" ]] || continue
    CANDIDATES+=("$wal"); WAL_COUNT=$((WAL_COUNT + 1))
  done < <(find "$WAL_DIR" -maxdepth 1 -type f -regextype posix-extended -regex '.*/[0-9A-F]{24}\.gz' 2>/dev/null)
fi

# KB freed: the mirror of servertaak 0005 shares the inode, so its link is removed together with the dump.
total_kb=0
for file in "${CANDIDATES[@]}"; do total_kb=$((total_kb + $(size_kb "$file"))); done

free_before="$(disk_free_pct "$DOCKER_ROOT")"
read -r disk_total disk_avail < <(df -Pk "$DOCKER_ROOT" 2>/dev/null | awk 'NR==2 { print $2, $4 }')
expected=""
if [[ "${disk_total:-}" =~ ^[0-9]+$ ]] && (( disk_total > 0 )); then
  expected=$(( (disk_avail + total_kb) * 100 / disk_total ))
fi

log "== retentie: nieuwe-stack-dumps $KEEP_HUB_DUMPS, oude-app-dumps $KEEP_OLD_DUMPS, oude-app-back-ups $KEEP_OLD_APP_BACKUPS, basisback-ups $KEEP_OLD_BASES (+ WAL vanaf de oudste) =="
for file in "${CANDIDATES[@]}"; do
  case "$file" in "$WAL_DIR"/*) continue ;; esac
  printf '  %8.1f MB  %s\n' "$(awk -v kb="$(size_kb "$file")" 'BEGIN { print kb / 1024 }')" "$file"
done
(( WAL_COUNT == 0 )) || log "  plus $WAL_COUNT WAL-bestanden van voor ${oldest_start}"
log "te verwijderen: ${#CANDIDATES[@]} bestanden, $(( total_kb / 1024 )) MB; nu ${free_before:-?}% vrij, daarna ongeveer ${expected:-?}% (plus ongebruikte hub-images)"

if [ "$MODE" != --uitvoeren ]; then
  log "proefdraai: niets verwijderd; draai met --uitvoeren om op te ruimen"
  exit 0
fi

removed=0
for file in "${CANDIDATES[@]}"; do
  name="${file##*/}"
  rm -f -- "$file" "$file.hmac" "$file.startwal" || continue
  case "$file" in
    "$DUMP_DIR"/*) [ -d "$MIRROR_DIR" ] && [ ! -L "$MIRROR_DIR" ] && rm -f -- "$MIRROR_DIR/$name" "$MIRROR_DIR/$name.hmac" ;;
  esac
  removed=$((removed + 1))
done
log "verwijderd: $removed bestanden"

for repo in "$(env_get APP_IMAGE_REPO "$STACK_DIR/.env" 2>/dev/null || true)" "$(env_get WEB_IMAGE_REPO "$STACK_DIR/.env" 2>/dev/null || true)"; do
  [ -n "$repo" ] && remove_unused_hub_images "$repo"
done

free_after="$(disk_free_pct "$DOCKER_ROOT")"
log "schijf: ${free_after:-?}% vrij (was ${free_before:-?}%)"
if [[ "$free_after" =~ ^[0-9]+$ ]] && (( free_after < TARGET_FREE_PCT )); then
  log "LET OP: nog onder $TARGET_FREE_PCT% vrij; zie het rapport van servertaak 0008 voor de grootste gebruikers (pgdata, Docker)"
fi
if [ -f "$HERE/0008-schijfgebruik.sh" ]; then
  bash "$HERE/0008-schijfgebruik.sh" "$STACK" >/dev/null 2>&1 && log "schijf.json ververst (servertaak 0008)" || log "schijf.json verversen mislukt"
fi
exit 0
