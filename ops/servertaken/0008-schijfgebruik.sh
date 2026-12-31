#!/usr/bin/env bash
# Servertaak 0008 — schijfgebruik van de server in kaart brengen en veilig opruimen.
# Doel:      uitzoeken wat de schijf vult (Docker-images, build-cache, back-ups, WAL-archief, databasemap, logs) en
#            met --opruimen alleen weghalen wat nooit data of terugvalmateriaal is: Docker-images van de hub-repo's die nergens meer in gebruik zijn en niet de huidige/vorige versie zijn
#            (ook de untagged, op digest opgehaalde), en de systemd-journal boven JOURNAL_MAX. Geen host-brede prune: back-ups, WAL, databases en de oude app (images, build-cache) blijven onaangeroerd:
#            het rapport laat zien of daar iets te snoeien valt, dat beslis je dan apart.
# Gebruik:   sudo ops/servertaken/0008-schijfgebruik.sh hub-prod [--opruimen|--installeren]
#              zonder optie: rapporteren en `backups/schijf.json` schrijven (root:82 0640; de app toont het in Beheer >
#                             Systeem > Back-ups); verwijdert niets.
#              --installeren  zet de systemd-units hub-schijfgebruik.service en .timer (dagelijks 06:15) aan en draait één keer.
# Vereist:   root; docker, du, df.
# Idempotent: ja.
# Terugdraaien: niet van toepassing; verwijderde images worden bij de volgende update opnieuw opgehaald.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
UNIT_PREFIX="$(unit_prefix)"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --opruimen || "$MODE" == --installeren ]] || die "onbekende optie: $MODE (alleen --opruimen of --installeren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker du df

OLD_APP_DIR="${OLD_APP_DIR:-$(backup_home)}"
JOURNAL_MAX="${JOURNAL_MAX:-200M}"
DOCKER_ROOT="${DOCKER_DATA_ROOT:-/var/lib/docker}"

# Prints "size<TAB>path" for the entries one level below $1, largest first (top 12). Missing directory = nothing.
top_dirs() {
  [ -d "$1" ] || return 0
  du -xk --max-depth=1 "$1" 2>/dev/null | sort -rn | head -12 | awk '{ printf "  %8.1f MB  %s\n", $1 / 1024, $2 }'
}

report() {
  log "== schijf: $(disk_free_pct "$DOCKER_ROOT")% vrij op $DOCKER_ROOT =="
  df -h "$DOCKER_ROOT" 2>/dev/null | sed 's/^/  /'
  log "== Docker (docker system df) =="
  docker system df 2>&1 | sed 's/^/  /'
  log "== Docker-images, grootste eerst =="
  docker image ls --format '{{.Size}}\t{{.Repository}}:{{.Tag}}' 2>/dev/null | sed 's/^/  /' | head -25
  log "== $DOCKER_ROOT =="; top_dirs "$DOCKER_ROOT"
  log "== $HUB_ROOT (nieuwe stack) =="; top_dirs "$HUB_ROOT"
  log "== $HUB_ROOT/$STACK/backups (spiegel) =="; top_dirs "$STACK_DIR/backups"
  log "== $OLD_APP_DIR (oude app: back-ups, WAL-archief, pgdata) =="; top_dirs "$OLD_APP_DIR"
  for sub in backups backups/postgres wal-archive backups/basebackup; do
    [ -d "$OLD_APP_DIR/$sub" ] && { log "== $OLD_APP_DIR/$sub =="; top_dirs "$OLD_APP_DIR/$sub" | head -6; }
  done
  log "== logs =="
  du -xsk /var/log 2>/dev/null | awk '{ printf "  %8.1f MB  /var/log\n", $1 / 1024 }'
  command -v journalctl >/dev/null 2>&1 && journalctl --disk-usage 2>/dev/null | sed 's/^/  /'
  log "== container-logs (json-file, > 50 MB) =="
  find "$DOCKER_ROOT/containers" -name '*-json.log*' -size +50M -exec du -h {} + 2>/dev/null | sed 's/^/  /'
}

# Images of the hub repos that are not used by a container and are not the pinned (images.env), previous
# (images.prev.env) or prev-<stack>-tagged version. Digest references stay as long as images.env names them.
unused_hub_images() {
  local keep="" key file ref repo line
  for file in images.env images.prev.env; do
    for key in APP_IMAGE WEB_IMAGE; do
      ref="$(env_get "$key" "$STACK_DIR/$file" 2>/dev/null || true)"
      [ -n "$ref" ] && keep+=" ${ref#*@}"
    done
  done
  local used; used="$(docker ps -a --format '{{.Image}}' 2>/dev/null | sort -u)"
  for repo in "$(env_get APP_IMAGE_REPO "$STACK_DIR/.env")" "$(env_get WEB_IMAGE_REPO "$STACK_DIR/.env")"; do
    [ -n "$repo" ] || continue
    docker image ls --digests --format '{{.ID}} {{.Tag}} {{.Digest}}' "$repo" 2>/dev/null | while read -r id tag digest; do
      [[ "$tag" == prev-* ]] && continue
      [[ " $keep " == *" $digest "* ]] && continue
      grep -qF -- "$id" <<<"$used" && continue
      echo "$id"
    done
  done | sort -u
}

# Kilobytes used by a path (0 when it does not exist).
size_kb() { [ -e "$1" ] || { echo 0; return; }; du -xsk "$1" 2>/dev/null | awk '{ print $1 + 0 }'; }

# Writes backups/schijf.json for the app in one go (temp file + mv): free percentage, disk size and the main users.
publish() {
  local target="$STACK_DIR/backups" tmp="$STACK_DIR/backups/.schijf.nieuw" total used free_pct parts="" name kb
  [ -d "$target" ] && [ ! -L "$target" ] || { log "geen $target; schijf.json overgeslagen"; return 0; }
  read -r total used < <(df -Pk "$DOCKER_ROOT" 2>/dev/null | awk 'NR==2 { print $2, $3 }')
  free_pct="$(disk_free_pct "$DOCKER_ROOT")"; [[ "$free_pct" =~ ^[0-9]+$ ]] || free_pct=null
  while IFS='|' read -r name kb; do
    parts+="${parts:+,}{\"name\":\"$name\",\"mb\":$(( kb / 1024 ))}"
  done <<EOL
Docker (images, containers, volumes)|$(size_kb "$DOCKER_ROOT")
Nieuwe stack (back-upspiegel, status)|$(size_kb "$HUB_ROOT")
Oude app: back-ups|$(size_kb "$OLD_APP_DIR/backups")
Oude app: WAL-archief|$(size_kb "$OLD_APP_DIR/wal-archive")
Oude app: database (pgdata)|$(size_kb "$OLD_APP_DIR/pgdata")
Logs (/var/log)|$(size_kb /var/log)
EOL
  printf '{"checked_at":"%s","free_pct":%s,"total_mb":%d,"used_mb":%d,"images":%d,"parts":[%s]}\n' \
    "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$free_pct" "$(( ${total:-0} / 1024 ))" "$(( ${used:-0} / 1024 ))" \
    "$(docker image ls -q 2>/dev/null | wc -l)" "$parts" >"$tmp"
  chown "root:${APP_GID:-82}" "$tmp"; chmod 0640 "$tmp"; mv -f "$tmp" "$target/schijf.json"
  log "schijf.json geschreven"
}

if [ "$MODE" = --installeren ]; then
  units="${SYSTEMD_DIR:-/etc/systemd/system}"
  task="$REPO_DIR/ops/servertaken/0008-schijfgebruik.sh"
  cat >"$units/$UNIT_PREFIX-schijfgebruik.service" <<UNIT
[Unit]
Description=AquaTech schijfgebruik (servertaak 0008)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $task $STACK
UNIT
  cat >"$units/$UNIT_PREFIX-schijfgebruik.timer" <<UNIT
[Unit]
Description=Dagelijks schijfgebruik rapporteren
[Timer]
OnCalendar=*-*-* 06:15:00
Persistent=true
Unit=$UNIT_PREFIX-schijfgebruik.service
[Install]
WantedBy=timers.target
UNIT
  systemctl daemon-reload
  systemctl enable --now "$UNIT_PREFIX-schijfgebruik.timer"
  log "unit $UNIT_PREFIX-schijfgebruik.timer staat aan (dagelijks 06:15)"
fi

report
publish
[ "$MODE" = --opruimen ] || { log "alleen rapport; draai met --opruimen om veilig op te ruimen"; exit 0; }

before="$(disk_free_pct "$DOCKER_ROOT")"
log "== opruimen =="
for id in $(unused_hub_images); do
  docker rmi "$id" >/dev/null 2>&1 && log "ongebruikt image $id verwijderd" || true
done
command -v journalctl >/dev/null 2>&1 && journalctl --vacuum-size="$JOURNAL_MAX" >/dev/null 2>&1 || true
log "schijf: $(disk_free_pct "$DOCKER_ROOT")% vrij (was ${before:-?}%)"
publish
