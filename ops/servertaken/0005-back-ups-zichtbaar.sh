#!/usr/bin/env bash
# Servertaak 0005 — make the server backups visible in the app (ADR 0114).
# Doel:      Beheer > Systeem > Back-ups and the copy to Google Drive (ADR 0115) read the encrypted dumps of
#            pg-backup.sh. They live in <backup home>/backups/postgres, readable for root only (directory 0700, files
#            0600; pg-backup.sh resets that on every run). This task mirrors the dumps, their .hmac files and
#            `laatste-geslaagd` to STACK_DIR/backups: directory root:82 0750, files root:82 0640 (82 = www-data in the
#            app containers). App, queue and scheduler mount it read-only as /backups (compose.naast-oud.yaml,
#            BACKUP_HOST_DIR; compose.db.yaml on a stack with its own database). What leaves the source (retention of
#            pg-backup.sh) leaves the mirror too; the subfolders wal/ and base/ of servertaak 0021 are not touched.
#            The app never gets root, docker or write access to the backups.
#            <backup home> is /opt/apps/aquatech on apps01, BACKUP_HOME from .env on the VPS (servertaak 0021).
# Gebruik:   sudo ops/servertaken/0005-back-ups-zichtbaar.sh <hub-prod|stack with its own database> [--installeren]
#              --installeren  also sets the systemd units: hub-back-ups-zichtbaar.path (after every successful backup)
#                             and hub-back-ups-zichtbaar.timer (hourly, as a safety net), and mirrors once.
#            Without option: mirror once (what the units do).
# Vereist:   root; pg-backup.sh writing to <backup home>/backups/postgres (0004 on apps01, 0021 on the VPS).
# Duur:      seconds (copies only new or changed dumps).
# Idempotent: yes.
# Terugdraaien: `systemctl disable --now hub-back-ups-zichtbaar.path hub-back-ups-zichtbaar.timer`, remove the units
#            in /etc/systemd/system and empty STACK_DIR/backups; the source is never touched.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
UNIT_PREFIX="$(unit_prefix)"
require_backup_stack
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd flock

OLD_APP_DIR="${OLD_APP_DIR:-$(backup_home)}"
SOURCE="$OLD_APP_DIR/backups/postgres"
TARGET="$STACK_DIR/backups"
APP_GID="${APP_GID:-82}"
NAME_RE='^(aquatech|hub)-[0-9]{8}-[0-9]{6}\.dump\.enc(\.hmac)?$'

[ -d "$STACK_DIR" ] || die "$STACK_DIR ontbreekt; draai eerst 0001"

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  task="$REPO_DIR/ops/servertaken/0005-back-ups-zichtbaar.sh"
  cat >"$units/$UNIT_PREFIX-back-ups-zichtbaar.service" <<UNIT
[Unit]
Description=AquaTech back-ups zichtbaar maken in de nieuwe app (servertaak 0005)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task $STACK
TimeoutStartSec=1800
UNIT
  cat >"$units/$UNIT_PREFIX-back-ups-zichtbaar.path" <<UNIT
[Unit]
Description=Na elke geslaagde back-up de spiegel voor de nieuwe app bijwerken
[Path]
PathChanged=$SOURCE/laatste-geslaagd
Unit=$UNIT_PREFIX-back-ups-zichtbaar.service
[Install]
WantedBy=multi-user.target
UNIT
  cat >"$units/$UNIT_PREFIX-back-ups-zichtbaar.timer" <<UNIT
[Unit]
Description=Spiegel van de back-ups elk uur bijwerken (vangnet)
[Timer]
OnCalendar=hourly
Persistent=true
Unit=$UNIT_PREFIX-back-ups-zichtbaar.service
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now "$UNIT_PREFIX-back-ups-zichtbaar.path" "$UNIT_PREFIX-back-ups-zichtbaar.timer"
  log "units $UNIT_PREFIX-back-ups-zichtbaar.path en $UNIT_PREFIX-back-ups-zichtbaar.timer staan aan"
fi

[ -d "$SOURCE" ] && [ ! -L "$SOURCE" ] || die "geen back-upmap $SOURCE (draai eerst pg-backup.sh, servertaak 0004)"

exec 9>"$STACK_DIR/.back-ups-zichtbaar.lock"
flock -w 600 9 || die "een andere spiegelronde loopt al"

[ ! -L "$TARGET" ] || die "$TARGET is een symlink; weigert"
mkdir -p "$TARGET"
chown "root:$APP_GID" "$TARGET"
chmod 0750 "$TARGET"

copied=0
for path in "$SOURCE"/*; do
  name="${path##*/}"
  [[ "$name" =~ $NAME_RE || "$name" == laatste-geslaagd ]] || continue
  [ -f "$path" ] && [ ! -L "$path" ] || continue
  dest="$TARGET/$name"
  # The mirror is a hard link to the dump: no second copy on disk (the dumps are gigabytes). It shares the inode, so the
  # source file gets the mirror's owner and mode too (root:APP_GID 0640); the source directory itself stays 0700 root.
  # Already the same file: nothing to do.
  if [ -f "$dest" ] && [ ! -L "$dest" ] && [ "$path" -ef "$dest" ]; then
    continue
  fi
  rm -f "$TARGET/.$name.nieuw"
  if ! ln "$path" "$TARGET/.$name.nieuw" 2>/dev/null; then
    # Another file system cannot link: copy, unless the copy there is already up to date.
    if [ -f "$dest" ] && [ ! -L "$dest" ] && [ "$(stat -c %s "$path")" = "$(stat -c %s "$dest")" ] && [ ! "$path" -nt "$dest" ]; then
      continue
    fi
    cp --preserve=timestamps "$path" "$TARGET/.$name.nieuw"
  fi
  chown "root:$APP_GID" "$TARGET/.$name.nieuw"
  chmod 0640 "$TARGET/.$name.nieuw"
  mv -f "$TARGET/.$name.nieuw" "$dest"
  copied=$((copied + 1))
done

removed=0
for dest in "$TARGET"/* "$TARGET"/.*.nieuw; do
  [ -e "$dest" ] || [ -L "$dest" ] || continue
  name="${dest##*/}"
  if [[ "$name" == .*.nieuw ]] || [ -L "$dest" ] || { [[ "$name" =~ $NAME_RE ]] && [ ! -e "$SOURCE/$name" ]; }; then
    rm -f "$dest"
    removed=$((removed + 1))
  fi
done

log "spiegel bijgewerkt: $copied gekopieerd, $removed verwijderd ($TARGET, alleen-lezen in de app als /backups)"
