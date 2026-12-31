# Shared helpers for server tasks. Sourced, not executed.
# shellcheck shell=bash

HUB_ROOT="${HUB_ROOT:-/opt/aquatech-hub}"

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

# Validates the stack name and sets STACK_DIR, REPO_DIR, OPS_DIR.
# Never `aquatech`: that name (project, container, network alias) belongs to the old app.
use_stack() {
  STACK="${1:-}"
  [[ "$STACK" =~ ^hub-(test|prod)$ ]] || die "stacknaam moet hub-test of hub-prod zijn"
  STACK_DIR="$HUB_ROOT/$STACK"
  REPO_DIR="$STACK_DIR/repo"
  OPS_DIR="$REPO_DIR/ops"
}

# The first part of the names of the systemd units of the backup and disk tasks (0005, 0008, 0009, 0010, 0021): `hub`, as on every
# existing server. A production stack with its own database can stand next to hub-test on one VPS (Melding: TAK-0625, ADR 0192)
# and gets names of its own, so installing its units never takes over those of the other stack.
unit_prefix() {
  if [ "$STACK" = hub-prod ] && [ "$(env_get DB_MODE "$STACK_DIR/.env" 2>/dev/null || true)" = eigen ]; then printf hub-prod; else printf hub; fi
}

require_cmd() { for c in "$@"; do command -v "$c" >/dev/null 2>&1 || die "'$c' ontbreekt"; done; }

# Creates an empty secret file when missing (compose requires the file; empty = feature off). Never overwrites.
optional_secret() {
  local file="$STACK_DIR/secrets/$1"
  [ -e "$file" ] && return 0
  ( umask 077; : >"$file" ); chmod 0444 "$file"
  log "lege plaatshouder secrets/$1 aangemaakt"
}

# Percentage free on the Docker data disk (empty when it cannot be determined).
disk_free_pct() {
  df -P "${1:-${DOCKER_DATA_ROOT:-/var/lib/docker}}" 2>/dev/null | awk 'NR==2 { gsub("%", "", $5); print 100 - $5 }' || true
}

# Frees Docker disk space without touching anything in use: only dangling images (no tag, no container) and the
# build cache. Never tagged images, containers, volumes or networks, so no database data and no rollback images.
# Logs the usage before and after.
make_room() {
  local path="${1:-${DOCKER_DATA_ROOT:-/var/lib/docker}}" before after
  before="$(disk_free_pct "$path")"
  log "schijf $path: ${before:-?}% vrij; opruimen van ongebruikte Docker-gegevens"
  docker image prune -f >/dev/null 2>&1 || log "image prune mislukt"
  docker builder prune -f >/dev/null 2>&1 || log "builder prune mislukt"
  after="$(disk_free_pct "$path")"
  log "schijf $path: ${after:-?}% vrij na opruimen (was ${before:-?}%)"
}

# Removes the images of the given repos (the app and web images of the hub stacks) that nothing uses any more.
# Images are pulled by digest, so Docker does not count the old ones as dangling and `image prune` never removes them:
# without this every release stays on disk. Kept: every digest named in images.env / images.prev.env of any stack
# under HUB_ROOT, every `prev-<stack>` tag and every image a container (also a stopped one) still uses. Never `-f`.
# Usage: remove_unused_hub_images <repo>...
remove_unused_hub_images() {
  local keep="" file key ref repo id tag digest used removed=0
  for file in "$HUB_ROOT"/hub-*/images.env "$HUB_ROOT"/hub-*/images.prev.env; do
    [ -f "$file" ] || continue
    for key in APP_IMAGE WEB_IMAGE; do
      ref="$(env_get "$key" "$file" 2>/dev/null || true)"
      [ -n "$ref" ] && keep+=" ${ref#*@}"
    done
  done
  used="$(docker ps -aq 2>/dev/null | xargs -r docker inspect --format '{{.Image}}' 2>/dev/null | sort -u)"
  for repo in "$@"; do
    [ -n "$repo" ] || continue
    while read -r id tag digest; do
      [ -n "$id" ] || continue
      [[ "$tag" == prev-* ]] && continue
      [[ " $keep " == *" $digest "* ]] && continue
      grep -qxF -- "$id" <<<"$used" && continue
      if docker rmi "$id" >/dev/null 2>&1; then removed=$((removed + 1)); fi
    done < <(docker image ls --no-trunc --digests --format '{{.ID}} {{.Tag}} {{.Digest}}' "$repo" 2>/dev/null)
  done
  log "ongebruikte hub-images verwijderd: $removed"
}

# Free space in GB (whole, rounded down) on the Docker data disk (empty when it cannot be determined).
disk_free_gb() {
  df -P "${1:-${DOCKER_DATA_ROOT:-/var/lib/docker}}" 2>/dev/null | awk 'NR==2 && $4 ~ /^[0-9]+$/ { print int($4 / 1048576) }' || true
}

# Free space check: refuse to work with less than REQUIRE_DISK_MIN_GB (default 8) GB free on the Docker data disk.
# Tries to clean up first. An absolute bound instead of a percentage (Melding: TAK-0311, audit T-01): a pull plus a
# pre-update dump need a fixed amount of room, whatever the size of the disk; 20% refused updates on a large, healthy disk.
require_disk() {
  local path="${1:-${DOCKER_DATA_ROOT:-/var/lib/docker}}" free min="${REQUIRE_DISK_MIN_GB:-8}"
  [[ "$min" =~ ^[0-9]+$ ]] || die "REQUIRE_DISK_MIN_GB moet een heel getal zijn"
  free="$(disk_free_gb "$path")"
  [[ "$free" =~ ^[0-9]+$ ]] || die "kon vrije ruimte op $path niet bepalen"
  if [ "$free" -lt "$min" ]; then
    make_room "$path"
    free="$(disk_free_gb "$path")"
  fi
  [[ "$free" =~ ^[0-9]+$ ]] && [ "$free" -ge "$min" ] || die "minder dan ${min} GB vrij op $path (${free:-?} GB) ook na opruimen; maak ruimte op de schijf"
}

# Reads one KEY from an env file without executing it (the file is never sourced).
env_get() {
  local key="$1" file="$2" line
  line="$(grep -E "^${key}=" "$file" | tail -n1)" || true
  line="${line#*=}"
  line="${line%\"}"; line="${line#\"}"
  printf '%s' "$line"
}

# Checks DB_MODE and what it needs; values are passed in so both 0001 (environment) and 0002 (.env) use it.
#   eigen     own PostgreSQL in the stack (compose.db.yaml)
#   bestaand  existing server next to the old app (compose.naast-oud.yaml)
check_db_mode() {
  local mode="$1" host="$2" db_network="$3" old_network="$4" name
  case "$mode" in
    eigen) ;;
    bestaand)
      [ -n "$host" ] || die "DB_HOST ontbreekt (verplicht bij DB_MODE=bestaand)"
      [ -n "$db_network" ] || die "DB_NETWORK ontbreekt (verplicht bij DB_MODE=bestaand)"
      [ -n "$old_network" ] || die "OLD_APP_NETWORK ontbreekt (verplicht bij DB_MODE=bestaand)"
      for name in "$host" "$db_network" "$old_network"; do
        [[ "$name" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "ongeldige naam: $name"
      done
      ;;
    *) die "DB_MODE moet eigen of bestaand zijn" ;;
  esac
}

# docker compose with the files that belong to the stack's DB_MODE.
compose() {
  local mode files=(-f "$OPS_DIR/compose.yaml")
  mode="$(env_get DB_MODE "$STACK_DIR/.env")"
  case "$mode" in
    eigen) files+=(-f "$OPS_DIR/compose.db.yaml") ;;
    bestaand) files+=(-f "$OPS_DIR/compose.naast-oud.yaml") ;;
    *) die "DB_MODE in $STACK_DIR/.env moet eigen of bestaand zijn" ;;
  esac
  # INGRESS=cloudflared: stand-alone stack on a VPS with its own tunnel container (ADR 0164). Absent or none: the tunnel is not ours.
  case "$(env_get INGRESS "$STACK_DIR/.env")" in
    cloudflared) files+=(-f "$OPS_DIR/compose.tunnel.yaml") ;;
    '' | none) ;;
    *) die "INGRESS in $STACK_DIR/.env moet none of cloudflared zijn" ;;
  esac
  # EGRESS=dicht: the way out has an empty allowlist (a develop stack with a copy of production data, ADR 0164).
  # EGRESS=test: test services only, and only mail that a person sends (ADR 0185).
  case "$(env_get EGRESS "$STACK_DIR/.env")" in
    dicht) files+=(-f "$OPS_DIR/compose.uitgang-dicht.yaml") ;;
    test) files+=(-f "$OPS_DIR/compose.uitgang-test.yaml") ;;
    '' | open) ;;
    *) die "EGRESS in $STACK_DIR/.env moet open, dicht of test zijn" ;;
  esac
  # Which of the two sets of app, ssr and web containers is meant (HUB_SLOT, ADR 0190); absent until the first update with it.
  local slot=()
  [ ! -f "$STACK_DIR/slot.env" ] || slot=(--env-file "$STACK_DIR/slot.env")
  # Shared with the app (read-only status, writable requests) for Beheer > Systeem > Updates (0006).
  UPDATE_HOST_DIR="$STACK_DIR/update" docker compose "${files[@]}" --env-file "$STACK_DIR/.env" --env-file "$STACK_DIR/images.env" ${slot[@]+"${slot[@]}"} "$@"
}

# The build name of an app image: the commit it was built from (APP_VERSION=0.0.0-<sha>, images.yml), 7 characters.
# Without that variable the first 12 characters of the digest; empty for an empty or unknown image.
image_build() {
  local image="${1:-}" version
  [ -n "$image" ] || return 0
  version="$(docker image inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$image" 2>/dev/null | sed -n 's/^APP_VERSION=0\.0\.0-\([0-9a-f]\{7,40\}\)$/\1/p' | head -n1)" || true
  if [ -n "$version" ]; then printf '%s' "${version:0:7}"; return 0; fi
  case "$image" in *@sha256:*) image="${image##*@sha256:}"; printf '%s' "${image:0:12}" ;; esac
}

# The full commit an image was built from: the label images.yml sets, else APP_VERSION of the app image. Empty when the
# image carries neither (built before the label existed).
image_commit() {
  docker image inspect --format '{{index .Config.Labels "org.opencontainers.image.revision"}}{{println}}{{range .Config.Env}}{{println .}}{{end}}' "$1" 2>/dev/null \
    | sed -nE 's/^(APP_VERSION=0\.0\.0-)?([0-9a-f]{40})$/\2/p' | head -n1 || true
}

# Restart count and out-of-memory flag per compose service of this stack, as a JSON list for status.json (Bewaking
# check `containers`, Melding: TAK-0311). `[]` when Docker gives nothing. Only plain service names; never fatal.
container_health_json() {
  local ids name restarts oom out=""
  ids="$(docker ps -aq --filter "label=com.docker.compose.project=$STACK" 2>/dev/null || true)"
  if [ -n "$ids" ]; then
    while read -r name restarts oom; do
      [[ "$name" =~ ^[a-z0-9_.-]{1,40}$ && "$restarts" =~ ^[0-9]+$ ]] || continue
      [ "$oom" = true ] || oom=false
      out+="${out:+,}{\"name\":\"$name\",\"restarts\":$restarts,\"oom\":$oom}"
    done < <(xargs -r docker inspect --format '{{index .Config.Labels "com.docker.compose.service"}} {{.RestartCount}} {{.State.OOMKilled}}' <<<"$ids" 2>/dev/null || true)
  fi
  printf '[%s]' "$out"
}

# Whether the server files of this stack (compose files and server tasks in the checkout) are older than the app that runs:
# `true`, `false` or `null` when it cannot be told (Melding: TAK-0539). An update only replaces the images; the checkout
# moves with `aquatech-servertaken bijwerken`. Only for a stack that follows master or stable: a `develop` stack runs newer
# work than the fixed command can fetch. The checkout itself is not touched, only its known commits.
OPS_RUN_PATHS=(ops/compose.yaml ops/compose.db.yaml ops/compose.tunnel.yaml ops/compose.naast-oud.yaml ops/compose.uitgang-dicht.yaml
  ops/compose.uitgang-test.yaml ops/docker/web/egress.test.conf ops/docker/db ops/docker/edge ops/servertaken/lib.sh ops/servertaken/switch-lib.sh ops/servertaken/back-up-lib.sh ops/servertaken/0002-stack-bijwerken.sh
  ops/servertaken/0005-back-ups-zichtbaar.sh ops/servertaken/0006-updaten-vanuit-de-app.sh ops/servertaken/0008-schijfgebruik.sh
  ops/servertaken/0009-back-ups-beheren.sh ops/servertaken/0010-schijfruimte-vrijmaken.sh ops/servertaken/0021-wal-archief-vps.sh
  deploy/apps01/localdb/pg-backup.sh)
ops_behind() { # <channel>
  local image commit head
  [ "$1" != develop ] || { printf null; return 0; }
  image="$(env_get APP_IMAGE "$STACK_DIR/images.env" 2>/dev/null || true)"
  [ -n "$image" ] && commit="$(image_commit "$image")" && [ -n "$commit" ] || { printf null; return 0; }
  head="$(git -C "$REPO_DIR" rev-parse --verify --quiet HEAD 2>/dev/null)" || { printf null; return 0; }
  if ! git -C "$REPO_DIR" cat-file -e "$commit^{commit}" 2>/dev/null; then
    timeout 60 git -C "$REPO_DIR" fetch --quiet origin "$commit" 2>/dev/null || { printf null; return 0; }
  fi
  if [ "$(git -C "$REPO_DIR" show -s --format=%ct "$commit" 2>/dev/null || echo 0)" -gt "$(git -C "$REPO_DIR" show -s --format=%ct "$head" 2>/dev/null || echo 0)" ] \
    && ! git -C "$REPO_DIR" diff --quiet "$head" "$commit" -- "${OPS_RUN_PATHS[@]}" 2>/dev/null; then printf true; else printf false; fi
}

# Writes `<stack>/update/status/status.json` in one go (world-readable, the app mounts it read-only):
# current build, available build, the moment of this check and the channel. A failed check message is added
# by 0006 (`checkError`). Never writes through a symlink.
write_update_status() { # <current> <available> <channel>
  local dir="$STACK_DIR/update/status" tmp free free_gb
  [ -d "$dir" ] && [ ! -L "$dir" ] || return 0
  tmp="$(mktemp "$dir/.status.XXXXXX")"
  free="$(disk_free_pct)"; [[ "$free" =~ ^[0-9]+$ ]] || free=null
  free_gb="$(disk_free_gb)"; [[ "$free_gb" =~ ^[0-9]+$ ]] || free_gb=null
  printf '{"current":"%s","available":"%s","checkedAt":"%s","channel":"%s","diskFreePct":%s,"diskFreeGb":%s,"opsBehind":%s,"containers":%s}\n' "$1" "$2" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$3" "$free" "$free_gb" "$(ops_behind "$3")" "$(container_health_json)" >"$tmp"
  chmod 644 "$tmp"; mv -f "$tmp" "$dir/status.json"
}

# Backup tasks (0005, 0008, 0009, 0010, 0021) run on production next to the old app's PostgreSQL (hub-prod,
# DB_MODE=bestaand on apps01) or on a stand-alone stack with its own database (DB_MODE=eigen: the VPS, ADR 0165, or a
# rebuilt server). Anything else is refused.
require_backup_stack() {
  [ "$STACK" = hub-prod ] && return 0
  [ "$(env_get DB_MODE "$STACK_DIR/.env" 2>/dev/null || true)" = eigen ] && return 0
  die "deze taak is alleen voor hub-prod of een stack met een eigen database (DB_MODE=eigen)"
}

# Where the host's own backup files and the master key live (dumps in backups/postgres, key in secrets/master-key).
# apps01 and the noodherstel runbook: /opt/apps/aquatech. The VPS sets BACKUP_HOME in the stack's .env (0021).
backup_home() {
  local home=""
  [ -f "$STACK_DIR/.env" ] && home="$(env_get BACKUP_HOME "$STACK_DIR/.env" 2>/dev/null || true)"
  [[ "$home" =~ ^/[A-Za-z0-9/_.-]+$ ]] || home=/opt/apps/aquatech
  printf '%s' "$home"
}

# The digest (sha256:...) of <repo:tag> when it carries a cosign signature of images.yml on master (B-03). Prints
# nothing and returns 1 when the signature is not confirmed. Used by 0002 (update) and 0022 (restore test).
# The signer must be images.yml on the branch of the channel (ADR 0167): a `master` or `stable` stack only accepts
# images built from master, so a build of `develop` can never start on the VPS, whatever tag it was given. A `develop`
# stack accepts both (develop is master plus newer work).
cosign_identity() { # <channel>
  case "$1" in
    develop) printf '%s' '^https://github\.com/danieldh00/[Aa]quatech/\.github/workflows/(nieuw-)?images\.yml@refs/heads/(develop|master)$' ;;
    *) printf '%s' '^https://github\.com/danieldh00/[Aa]quatech/\.github/workflows/(nieuw-)?images\.yml@refs/heads/master$' ;;
  esac
}
cosign_digest() { # <repo:tag> [channel]
  local output digest
  output="$(cosign verify \
    --certificate-identity-regexp "$(cosign_identity "${2:-master}")" \
    --certificate-oidc-issuer 'https://token.actions.githubusercontent.com' "$1" 2>/dev/null)" || return 1
  digest="$(grep -oE '"docker-manifest-digest": *"sha256:[0-9a-f]{64}"' <<<"$output" | grep -oE 'sha256:[0-9a-f]{64}' | sort -u)"
  [[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]] || return 1
  printf '%s' "$digest"
}

# Installs cosign at a fixed version with a SHA-256 known in advance (the same as host task 011 in
# deploy/apps01/pve/servertaken.sh). COSIGN_URL/COSIGN_SHA256/COSIGN_BIN only for tests.
COSIGN_VERSION="v3.1.4"
install_cosign() {
  local arch sha url dir bin="${COSIGN_BIN:-/usr/local/bin/cosign}"
  case "$(uname -m)" in
    x86_64 | amd64) arch=amd64; sha=424e2c97d0b45fd7a6b608a87f090f35633f4c23ece5f092d48bba11aaf4bbfa ;;
    aarch64 | arm64) arch=arm64; sha=ade83b7aac62e131cacfe96d958948b2150cc9efec46a570a2649b8e27dedad2 ;;
    *) die "onbekende processorarchitectuur $(uname -m)" ;;
  esac
  url="${COSIGN_URL:-https://github.com/sigstore/cosign/releases/download/$COSIGN_VERSION/cosign-linux-$arch}"
  sha="${COSIGN_SHA256:-$sha}"
  dir="$(mktemp -d)"
  curl -fsSL -m 300 "$url" -o "$dir/cosign" || { rm -rf "$dir"; die "ophalen van cosign mislukt"; }
  [ "$(sha256sum "$dir/cosign" | cut -d' ' -f1)" = "$sha" ] || { rm -rf "$dir"; die "de SHA-256 van cosign klopt niet; niet geïnstalleerd"; }
  install -m 755 "$dir/cosign" "$bin"; rm -rf "$dir"
  "$bin" version >/dev/null 2>&1 || die "cosign start niet na de installatie"
}
