#!/usr/bin/env bash
# Servertaak 0023 — apps01 becomes the development environment (ADR 0167).
# Doel:      the stack on apps01 (aquatech.den-hollander.com) follows branch `develop` instead of `master` and keeps a
#            recognisable test data set (TEST- numbers, @example.test addresses) topped up after every update. The VPS
#            stack (develop.aquatechshop.nl) keeps following `master` and never gets test data.
# Gebruik:   sudo ops/servertaken/0023-ontwikkelomgeving.sh <stack> --aanzetten|--uitzetten|--testdata-opnieuw|--testdata-weg|--status
#              --aanzetten         .env: IMAGE_CHANNEL=develop, TESTDATA=aan; then 0002 --force (pulls the develop images,
#                                  restarts with the new settings and fills the test data)
#              --uitzetten         .env: IMAGE_CHANNEL=master, TESTDATA=uit; then 0002 --force. The test data stays; remove
#                                  it first with --testdata-weg if wanted.
#              --testdata-opnieuw  removes the test data set with everything made on top of it while testing, and fills it fresh
#              --testdata-weg      removes the test data set only
#              --status            read only: channel and test data switch
# Vereist:   root; a stack on the existing PostgreSQL server (DB_MODE=bestaand, i.e. apps01). Refuses a stack with its own
#            database (the VPS), so a mistake can never put develop images or test data there. Images of `develop` exist
#            once images.yml publishes them (workflow PR of ADR 0167).
# Duur:      a few minutes (0002 waits for the stack to be healthy).
# Idempotent: yes.
# Terugdraaien: --uitzetten (and --testdata-weg before it). Accounts and real data are never touched.
set -uo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
MODE="${2:-}"
[[ "$MODE" =~ ^(--aanzetten|--uitzetten|--testdata-opnieuw|--testdata-weg|--status)$ ]] ||
  die "geef --aanzetten, --uitzetten, --testdata-opnieuw, --testdata-weg of --status"
[ "$(id -u)" = 0 ] || die "draai als root"
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = bestaand ] ||
  die "alleen voor de stack op apps01 (DB_MODE=bestaand); de VPS volgt master en krijgt nooit testdata"

# Sets KEY=value in .env, replacing an existing line.
env_put() { # <key> <value>
  if grep -qE "^$1=" "$STACK_DIR/.env"; then
    sed -i "s#^$1=.*#$1=$2#" "$STACK_DIR/.env"
  else
    printf '%s=%s\n' "$1" "$2" >>"$STACK_DIR/.env"
  fi
  log ".env: $1=$2"
}

case "$MODE" in
  --status)
    echo "kanaal:   $(env_get IMAGE_CHANNEL "$STACK_DIR/.env")"
    echo "testdata: $(env_get TESTDATA "$STACK_DIR/.env" 2>/dev/null || true)"
    ;;
  --aanzetten | --uitzetten)
    if [ "$MODE" = --aanzetten ]; then
      env_put IMAGE_CHANNEL develop; env_put TESTDATA aan
    else
      env_put IMAGE_CHANNEL master; env_put TESTDATA uit
    fi
    HUB_UPDATE_WAIT=900 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force || die "bijwerken mislukt; zie hierboven"
    log "klaar: $STACK volgt $(env_get IMAGE_CHANNEL "$STACK_DIR/.env")"
    ;;
  --testdata-opnieuw | --testdata-weg)
    [ "$(env_get TESTDATA "$STACK_DIR/.env" 2>/dev/null || true)" = aan ] || die "testdata staat uit; eerst --aanzetten"
    flag="--opnieuw"; [ "$MODE" = --testdata-weg ] && flag="--weg"
    compose exec -T app php artisan testdata:vullen "$flag" --no-interaction || die "testdata $flag mislukt"
    ;;
esac
