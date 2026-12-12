# Shared helpers for server tasks. Sourced, not executed.
# shellcheck shell=bash

HUB_ROOT="${HUB_ROOT:-/opt/aquatech-hub}"

log() { printf '[%s] %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
die() { log "FOUT: $*" >&2; exit 1; }

# Validates the stack name and sets STACK_DIR, REPO_DIR, OPS_DIR.
# Never `aquatech`: that name (project, container, network alias) belongs to the old app.
use_stack() {
  STACK="${1:-}"
  [[ "$STACK" =~ ^hub-(test|prod|proef)$ ]] || die "stacknaam moet hub-test, hub-prod of hub-proef zijn"
  STACK_DIR="$HUB_ROOT/$STACK"
  REPO_DIR="$STACK_DIR/repo"
  OPS_DIR="$REPO_DIR/ops"
}

require_cmd() { for c in "$@"; do command -v "$c" >/dev/null 2>&1 || die "'$c' ontbreekt"; done; }

# Creates an empty secret file when missing (compose requires the file; empty = feature off). Never overwrites.
optional_secret() {
  local file="$STACK_DIR/secrets/$1"
  [ -e "$file" ] && return 0
  ( umask 077; : >"$file" ); chmod 0444 "$file"
  log "lege plaatshouder secrets/$1 aangemaakt"
}

# Free space check: refuse to work with less than 20% free on the Docker data disk.
require_disk() {
  local path="${1:-${DOCKER_DATA_ROOT:-/var/lib/docker}}" free
  free=$(df -P "$path" 2>/dev/null | awk 'NR==2 { gsub("%", "", $5); print 100 - $5 }')
  [[ "$free" =~ ^[0-9]+$ ]] || die "kon vrije ruimte op $path niet bepalen"
  [ "$free" -ge 20 ] || die "minder dan 20% vrij op $path ($free%)"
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
#   proef     own PostgreSQL with a copy of production plus the test overlay (compose.proef.yaml, servertaak 0003);
#             OLD_APP_NETWORK is the tunnel's network, joined by `web` only
check_db_mode() {
  local mode="$1" host="$2" db_network="$3" old_network="$4" name
  case "$mode" in
    eigen) ;;
    proef)
      [ -n "$old_network" ] || die "OLD_APP_NETWORK ontbreekt (verplicht bij DB_MODE=proef: netwerk van de tunnel)"
      [[ "$old_network" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "ongeldige naam: $old_network"
      ;;
    bestaand)
      [ -n "$host" ] || die "DB_HOST ontbreekt (verplicht bij DB_MODE=bestaand)"
      [ -n "$db_network" ] || die "DB_NETWORK ontbreekt (verplicht bij DB_MODE=bestaand)"
      [ -n "$old_network" ] || die "OLD_APP_NETWORK ontbreekt (verplicht bij DB_MODE=bestaand)"
      for name in "$host" "$db_network" "$old_network"; do
        [[ "$name" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || die "ongeldige naam: $name"
      done
      ;;
    *) die "DB_MODE moet eigen, bestaand of proef zijn" ;;
  esac
}

# docker compose with the files that belong to the stack's DB_MODE.
compose() {
  local mode files=(-f "$OPS_DIR/compose.yaml")
  mode="$(env_get DB_MODE "$STACK_DIR/.env")"
  case "$mode" in
    eigen) files+=(-f "$OPS_DIR/compose.db.yaml") ;;
    bestaand) files+=(-f "$OPS_DIR/compose.naast-oud.yaml") ;;
    proef) files+=(-f "$OPS_DIR/compose.db.yaml" -f "$OPS_DIR/compose.proef.yaml") ;;
    *) die "DB_MODE in $STACK_DIR/.env moet eigen, bestaand of proef zijn" ;;
  esac
  docker compose "${files[@]}" --env-file "$STACK_DIR/.env" --env-file "$STACK_DIR/images.env" "$@"
}
