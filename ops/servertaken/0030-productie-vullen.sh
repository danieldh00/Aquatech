#!/usr/bin/env bash
# Servertaak 0030 — fill the new production Hub once and make its first account (ADR 0192).
# Doel:      a production stack (hub-prod) next to the test stand (hub-test) on one VPS starts with the articles, suppliers, prices
#            and choices of the test stand. Customers, orders, accounts, sessions, keys and the content of the new shop stay
#            behind; the module Webshop is off. The app decides what comes along (backend/app/Domains/StartData).
#            The rows go from one app container straight into the other: nothing is written to disk or shown, and the two
#            stacks keep a key of their own. All or nothing. Then the first account (beheerder) is made, when there is none.
# Gebruik:   sudo ops/servertaken/0030-productie-vullen.sh hub-prod
#            On the VPS: part of `aquatech-servertaken productie`.
#            OWNER_EMAIL=<address> gives the address of the first account instead of asking for it; the password is always asked.
# Vereist:   root; docker; both stacks made (0001) and running the same version (0002).
# Duur:      a few minutes, depending on the pictures.
# Idempotent: yes; a Hub that already has articles is left alone, and so is one that has an account.
# Terugdraaien: as long as nobody works in it: `docker compose -p hub-prod down -v`, remove hub-prod/update/status/host-tasks.json (what is
#            done there) and everything in hub-prod/wal-spool (of the old database), and run `aquatech-servertaken productie` again.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker
SOURCE=hub-test
for stack in "$SOURCE" "$STACK"; do
  [ -f "$HUB_ROOT/$stack/.env" ] || die "$HUB_ROOT/$stack/.env ontbreekt; draai eerst 0001 en 0002 voor $stack"
  [ "$(env_get DB_MODE "$HUB_ROOT/$stack/.env")" = eigen ] || die "$stack heeft geen eigen database (DB_MODE=eigen)"
done

# One command in the app container of a stack; stdin and stdout go through.
artisan() { # <stack> <arguments>
  local stack="$1"; shift
  ( use_stack "$stack"; compose exec -T app php artisan "$@" --no-interaction )
}
count() { # <table>: rows in the database of hub-prod
  compose exec -T db psql -X -A -t -v ON_ERROR_STOP=1 -U postgres -d "$DB" -c "select count(*) from $SCHEMA.$1" </dev/null | tr -d '[:space:]'
}
DB="$(env_get DB_DATABASE "$STACK_DIR/.env")"; DB="${DB:-aquatech}"
SCHEMA="$(env_get DB_SCHEMA "$STACK_DIR/.env")"; SCHEMA="${SCHEMA:-hub}"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ && "$SCHEMA" =~ ^[A-Za-z0-9_]+$ ]] || die "ongeldige database- of schemanaam in .env"

# No update of either stack while the rows go over: both must keep the same tables.
exec 8>"$HUB_ROOT/$SOURCE/.update.lock" 9>"$STACK_DIR/.update.lock"
flock -w "${LOCK_WAIT:-900}" 8 && flock -w "${LOCK_WAIT:-900}" 9 || die "er loopt nog een update; probeer het later opnieuw"

articles="$(count articles)" || die "de database van $STACK antwoordt niet; draai eerst 0002"
[[ "$articles" =~ ^[0-9]+$ ]] || die "de database van $STACK antwoordt niet; draai eerst 0002"
if [ "$articles" = 0 ]; then
  log "artikelen, leveranciers, prijzen en instellingen overnemen van $SOURCE"
  # pipefail: a side that stops halfway fails the task, and the import then writes nothing.
  artisan "$SOURCE" startgegevens:exporteren </dev/null | artisan "$STACK" startgegevens:inlezen \
    || die "overnemen mislukt; er is niets ingelezen (zie de melding hierboven)"
  log "overgenomen: $(count articles) artikelen en $(count suppliers) leveranciers"
else
  log "er staan al $articles artikelen in $STACK; niets overgenomen"
fi

if [ "$(count users)" = 0 ]; then
  email="${OWNER_EMAIL:-}"
  if [ -z "$email" ]; then
    printf 'E-mailadres van het eerste account (beheerder): ' >&2
    { read -r email </dev/tty; } 2>/dev/null || die "geen terminal om het e-mailadres te typen; geef OWNER_EMAIL=<adres> mee"
  fi
  [[ "$email" =~ ^[^[:space:]@-][^[:space:]@]*@[^[:space:]@]+$ ]] || die "dat is geen e-mailadres; er is geen account gemaakt"
  # The app asks for the password itself, twice and without showing it.
  { : </dev/tty; } 2>/dev/null || die "geen terminal om het wachtwoord te typen; draai deze taak opnieuw in een terminal"
  compose exec app php artisan auth:create-owner "$email" </dev/tty || die "het account is niet gemaakt; draai de taak opnieuw"
else
  log "er is al een account in $STACK"
fi
log "klaar: log in op $(env_get APP_URL "$STACK_DIR/.env")/app/ en stel tweestapsverificatie in"
