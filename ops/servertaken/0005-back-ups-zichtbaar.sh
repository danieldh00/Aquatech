#!/usr/bin/env bash
# Servertaak 0005 — de serverback-ups zichtbaar maken in de nieuwe app (ADR 0114).
# Doel:      Beheer > Systeem > Back-ups en de kopie naar Google Drive (ADR 0115) lezen de versleutelde dumps van
#            pg-backup.sh. Die staan in OLD_APP_DIR/backups/postgres, alleen leesbaar voor root (map 0700, bestanden
#            0600; pg-backup.sh zet dat bij elke run zo terug). Deze taak spiegelt de dumps, hun .hmac-bestanden en
#            `laatste-geslaagd` naar STACK_DIR/backups: map root:82 0750, bestanden root:82 0640 (82 = www-data in de
#            app-containers). Daar mounten app, queue en scheduler hem alleen-lezen als /backups (compose.naast-oud.yaml,
#            BACKUP_HOST_DIR). Wat uit de bron verdwijnt (bewaartermijn van pg-backup.sh) verdwijnt ook uit de spiegel.
#            De app krijgt zo nooit root, docker of schrijfrechten op de back-ups.
# Gebruik:   sudo ops/servertaken/0005-back-ups-zichtbaar.sh hub-prod [--installeren]
#              --installeren  zet ook de systemd-units: hub-back-ups-zichtbaar.path (na elke geslaagde back-up) en
#                             hub-back-ups-zichtbaar.timer (elk uur, als vangnet), en spiegelt één keer.
#            Zonder optie: één keer spiegelen (dat doen de units).
# Vereist:   root; de oude app in OLD_APP_DIR (standaard /opt/apps/aquatech) met pg-backup.sh (0004 installeert hem).
# Duur:      seconden (kopieert alleen nieuwe of gewijzigde dumps).
# Idempotent: ja.
# Terugdraaien: `systemctl disable --now hub-back-ups-zichtbaar.path hub-back-ups-zichtbaar.timer`, de units in
#            /etc/systemd/system weghalen en STACK_DIR/backups wissen; de bron wordt nooit aangeraakt.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd flock

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
SOURCE="$OLD_APP_DIR/backups/postgres"
TARGET="$STACK_DIR/backups"
APP_GID="${APP_GID:-82}"
NAME_RE='^(aquatech|hub)-[0-9]{8}-[0-9]{6}\.dump\.enc(\.hmac)?$'

[ -d "$STACK_DIR" ] || die "$STACK_DIR ontbreekt; draai eerst 0001"

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  task="$REPO_DIR/ops/servertaken/0005-back-ups-zichtbaar.sh"
  cat >"$units/hub-back-ups-zichtbaar.service" <<UNIT
[Unit]
Description=AquaTech back-ups zichtbaar maken in de nieuwe app (servertaak 0005)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task hub-prod
TimeoutStartSec=1800
UNIT
  cat >"$units/hub-back-ups-zichtbaar.path" <<UNIT
[Unit]
Description=Na elke geslaagde back-up de spiegel voor de nieuwe app bijwerken
[Path]
PathChanged=$SOURCE/laatste-geslaagd
Unit=hub-back-ups-zichtbaar.service
[Install]
WantedBy=multi-user.target
UNIT
  cat >"$units/hub-back-ups-zichtbaar.timer" <<UNIT
[Unit]
Description=Spiegel van de back-ups elk uur bijwerken (vangnet)
[Timer]
OnCalendar=hourly
Persistent=true
Unit=hub-back-ups-zichtbaar.service
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now hub-back-ups-zichtbaar.path hub-back-ups-zichtbaar.timer
  log "units hub-back-ups-zichtbaar.path en hub-back-ups-zichtbaar.timer staan aan"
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
