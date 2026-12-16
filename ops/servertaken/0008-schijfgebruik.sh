#!/usr/bin/env bash
# Servertaak 0008 — schijfgebruik van de server in kaart brengen en veilig opruimen.
# Doel:      uitzoeken wat de schijf vult (Docker-images, build-cache, back-ups, WAL-archief, databasemap, logs) en
#            met --opruimen alleen weghalen wat nooit data of terugvalmateriaal is: dangling images, build-cache,
#            Docker-images van de hub-repo's die nergens meer in gebruik zijn en niet de huidige/vorige versie zijn,
#            en de systemd-journal boven JOURNAL_MAX. Back-ups, WAL, databases en de oude app blijven onaangeroerd:
#            het rapport laat zien of daar iets te snoeien valt, dat beslis je dan apart.
# Gebruik:   sudo ops/servertaken/0008-schijfgebruik.sh hub-prod [--opruimen]
#              zonder optie: alleen rapporteren (schrijft niets, verwijdert niets).
# Vereist:   root; docker, du, df.
# Idempotent: ja.
# Terugdraaien: niet van toepassing; verwijderde images worden bij de volgende update opnieuw opgehaald.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --opruimen ]] || die "onbekende optie: $MODE (alleen --opruimen)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker du df

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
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
    for key in APP_IMAGE WEB_IMAGE OLD_APP_IMAGE; do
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

report
[ "$MODE" = --opruimen ] || { log "alleen rapport; draai met --opruimen om veilig op te ruimen"; exit 0; }

before="$(disk_free_pct "$DOCKER_ROOT")"
log "== opruimen =="
docker image prune -f >/dev/null 2>&1 || log "image prune mislukt"
docker builder prune -f >/dev/null 2>&1 || log "builder prune mislukt"
for id in $(unused_hub_images); do
  docker rmi "$id" >/dev/null 2>&1 && log "ongebruikt image $id verwijderd" || true
done
command -v journalctl >/dev/null 2>&1 && journalctl --vacuum-size="$JOURNAL_MAX" >/dev/null 2>&1 || true
command -v apt-get >/dev/null 2>&1 && apt-get clean >/dev/null 2>&1 || true
log "schijf: $(disk_free_pct "$DOCKER_ROOT")% vrij (was ${before:-?}%)"
