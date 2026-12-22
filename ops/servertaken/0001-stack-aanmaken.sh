#!/usr/bin/env bash
# Servertaak 0001 — stack aanmaken.
# Doel:      mapstructuur, repo-checkout op een vaste commit, geheimen en .env voor één stack van de
#            nieuwe opzet (Laravel + Vue achter nginx). Start niets en raakt de oude app niet aan.
# Gebruik:   sudo APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=<eigen|bestaand> \
#              [DB_HOST=<service> DB_NETWORK=<netwerk> OLD_APP_NETWORK=<netwerk>] [INGRESS=<none|cloudflared>] \
#              ops/servertaken/0001-stack-aanmaken.sh <hub-test|hub-prod> <commit-sha>
# Vereist:   docker + compose-plugin, git, openssl; draaien als root. Vraagt niets: alles komt uit de
#            omgevingsvariabelen hierboven; ontbreekt er een verplichte, dan stopt de taak vóór de eerste wijziging.
# Idempotent: bestaande geheimen en .env worden nooit overschreven. Opnieuw draaien met een nieuwe SHA
#            zet alleen de repo-checkout (compose, servertaken) op die commit.
# Terugdraaien: `docker compose -p <stack> down -v` en de stackmap verwijderen (wist bij DB_MODE=eigen
#            ook de eigen database; bij DB_MODE=bestaand blijft de bestaande server onaangeroerd).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
SHA="${2:-}"
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || die "geef een volledige commit-SHA (40 tekens)"
[ "$(id -u)" = 0 ] || die "draai als root"
REPO_URL="${HUB_REPO_URL:-https://github.com/danieldh00/Aquatech.git}"

# Required settings are only needed for the first run: afterwards the stack's .env is leading.
if [ ! -f "$STACK_DIR/.env" ]; then
  [[ "${APP_URL:-}" =~ ^https://[A-Za-z0-9.-]+$ ]] || die "APP_URL ontbreekt of is ongeldig (https://<hostnaam>, zonder pad)"
  [[ "${APP_DOMAIN:-}" =~ ^[A-Za-z0-9.-]+$ ]] || die "APP_DOMAIN ontbreekt of is ongeldig (alleen de hostnaam)"
  [ "$APP_URL" = "https://$APP_DOMAIN" ] || die "APP_URL en APP_DOMAIN horen bij dezelfde hostnaam"
  check_db_mode "${DB_MODE:-}" "${DB_HOST:-}" "${DB_NETWORK:-}" "${OLD_APP_NETWORK:-}"
  case "${INGRESS:-none}" in
    none) ;;
    cloudflared) [ "$DB_MODE" = eigen ] || die "INGRESS=cloudflared hoort bij een losse stack (DB_MODE=eigen)" ;;
    *) die "INGRESS moet none of cloudflared zijn" ;;
  esac
fi

require_cmd docker git openssl
docker compose version >/dev/null || die "docker compose-plugin ontbreekt"
require_disk

log "map $STACK_DIR"
install -d -m 0750 "$STACK_DIR"
install -d -m 0700 "$STACK_DIR/secrets"

if [ ! -d "$REPO_DIR/.git" ]; then
  log "repo klonen"
  git clone --quiet "$REPO_URL" "$REPO_DIR"
fi
git -C "$REPO_DIR" fetch --quiet origin
git -C "$REPO_DIR" -c advice.detachedHead=false checkout --quiet "$SHA"
log "repo op $(git -C "$REPO_DIR" rev-parse --short HEAD)"

secret() {
  local file="$STACK_DIR/secrets/$1"
  if [ -s "$file" ]; then log "geheim $1 bestaat al"; return; fi
  ( umask 077; eval "$2" >"$file" )
  # 0444 inside a 0700 directory: unreadable for other host users, readable for the container user.
  chmod 0444 "$file"
  log "geheim $1 aangemaakt"
}
secret app_key 'printf "base64:%s" "$(openssl rand -base64 32)"'
secret db_migrate_password 'openssl rand -hex 24'
secret db_app_password 'openssl rand -hex 24'
optional_secret graph_client_secret

if [ ! -f "$STACK_DIR/.env" ]; then
  # Every stack follows `master`: images.yml publishes no other channel yet (Melding: TAK-0329; a default of `stable`
  # for hub-prod made a rebuild on a bare server fail on a tag that does not exist). IMAGE_CHANNEL=stable is still
  # accepted for the day that channel is published.
  channel=master
  case "${IMAGE_CHANNEL:-}" in master | stable | develop) channel="$IMAGE_CHANNEL" ;; '') ;; *) die "IMAGE_CHANNEL moet master, stable of develop zijn" ;; esac
  ( umask 077
    sed -e "s#^STACK_NAME=.*#STACK_NAME=$STACK#" \
        -e "s#^IMAGE_CHANNEL=.*#IMAGE_CHANNEL=$channel#" \
        -e "s#^APP_URL=.*#APP_URL=$APP_URL#" \
        -e "s#^APP_DOMAIN=.*#APP_DOMAIN=$APP_DOMAIN#" \
        -e "s#^SECRETS_DIR=.*#SECRETS_DIR=$STACK_DIR/secrets#" \
        -e "s#^DB_MODE=.*#DB_MODE=$DB_MODE#" \
        -e "s#^INGRESS=.*#INGRESS=${INGRESS:-none}#" \
        -e "s#^DB_HOST=.*#DB_HOST=${DB_HOST:-}#" \
        -e "s#^DB_NETWORK=.*#DB_NETWORK=${DB_NETWORK:-}#" \
        -e "s#^OLD_APP_NETWORK=.*#OLD_APP_NETWORK=${OLD_APP_NETWORK:-}#" \
        "$OPS_DIR/stack.env.example" >"$STACK_DIR/.env.new" )
  chmod 0600 "$STACK_DIR/.env.new"
  mv "$STACK_DIR/.env.new" "$STACK_DIR/.env"
  log ".env aangemaakt (DB_MODE=$DB_MODE)"
else
  log ".env bestaat al; niet gewijzigd"
fi

# Only an own PostgreSQL needs a superuser password; on an existing server that role is not ours.
if [ "$(env_get DB_MODE "$STACK_DIR/.env")" = eigen ]; then
  secret db_superuser_password 'openssl rand -hex 24'
fi
if [ "$(env_get INGRESS "$STACK_DIR/.env")" = cloudflared ]; then
  optional_secret tunnel_token
fi
touch "$STACK_DIR/images.env"

log "klaar. Volgende stap: servertaak 0002 (ops/README.md)."
