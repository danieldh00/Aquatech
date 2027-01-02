#!/usr/bin/env bash
# Servertaak 0031 — take over the website aquatechservice.nl from its own containers into this Hub (Melding: TAK-0635, ADR 0196).
# Doel:      everything of the website (content, images, settings, keys, all figures with their history) goes from its app container straight
#            into the one of the Hub: nothing is written to disk or shown. Both sides compare a checksum per table, a key and an image
#            included. Then this Hub shows the website too, on the names of the website, and every page of the sitemap is compared with the
#            running website. Visitors notice nothing: they go to the old containers until the address is switched in Cloudflare.
# Gebruik:   sudo ops/servertaken/0031-website-overnemen.sh <hub-prod|hub-test> [--overnemen|--aanvragen|--vergelijken]
#              --overnemen    (default) the above. Run it again just before the switch: it replaces what came over before. After the first
#                             change of the website in the Hub, or once visitors come here, it refuses: the Hub then has newer data.
#              --aanvragen    what visitors asked, with their photos. Each one comes in once, so run it again after the switch for what
#                             arrived in between. Personal data: only with the approval of the owner, and not on a test stand.
#              --vergelijken  only compare the pages; changes nothing
#            On the VPS: `STACK=hub-prod aquatech-servertaken taak 0031 [--aanvragen]`. On apps01: host task 047.
# Vereist:   root; docker; the stack (0001, 0002) and the website (`aquatechservice-site` in SITE_DIR, /opt/aquatechservice-site) on this
#            server, both in a version that knows these commands.
# Duur:      a few minutes; the Hub restarts once, the first time, without visitors noticing (ADR 0190).
# Idempotent: yes, see above.
# Terugdraaien: nothing to undo for visitors. WEBSITE_HOSTS= in <stack>/.env and 0002 --force: the Hub does not show the website any more.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
source "$(dirname "$0")/website-lib.sh"
MODE="${2:---overnemen}"
[[ "$MODE" =~ ^--(overnemen|aanvragen|vergelijken)$ ]] || die "onbekende optie: $MODE (--overnemen, --aanvragen of --vergelijken)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock curl
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001 en 0002"
[ "$MODE" != --aanvragen ] || [ "$STACK" = hub-prod ] || die "aanvragen van echte bezoekers gaan alleen naar hub-prod"

HOST="$(site_host)"
[ -n "$(site_container app)" ] && [ -n "$(site_container web)" ] || die "de website draait niet op deze server"

artisan() { compose exec -T app php artisan "$@" --no-interaction; }
# Before anything changes: does this side know the command? An older version would only give a strange error halfway.
require_command() { # <command of the website> <command of the Hub>
  local known
  # Not in a pipe: grep -q stops at the first match, and pipefail then takes the cut-off list for an error.
  known="$(docker exec "$(site_container app)" php artisan list --raw </dev/null 2>/dev/null)" || true
  grep -q "^$1 " <<<"$known" || die "de website kent $1 nog niet; zet er eerst de nieuwste versie op (aquatechservice-live bijwerken)"
  known="$(artisan list --raw </dev/null 2>/dev/null)" || true
  grep -q "^$2 " <<<"$known" || die "deze Hub kent $2 nog niet; werk de Hub eerst bij"
}

if [ "$MODE" != --vergelijken ]; then
  # No update of either side while the rows go over.
  exec 8>"$SITE_DIR/.lock" 9>"$STACK_DIR/.update.lock"
  flock -w "${LOCK_WAIT:-900}" 8 && flock -w "${LOCK_WAIT:-900}" 9 || die "er loopt nog een update; probeer het later opnieuw"
fi

if [ "$MODE" = --aanvragen ]; then
  require_command website:aanvragen-exporteren website:aanvragen-inlezen
  # pipefail: a side that stops halfway fails the task, and the import then keeps nothing.
  docker exec "$(site_container app)" php artisan website:aanvragen-exporteren </dev/null | artisan website:aanvragen-inlezen \
    || die "overnemen van de aanvragen mislukt; er is niets ingelezen (zie de melding hierboven)"
  log "klaar: de aanvragen staan in de Hub bij Aanvragen"
  exit 0
fi

if [ "$MODE" = --overnemen ]; then
  # The Hub counts the visits itself from the switch on; the old figures would replace them.
  for name in $(site_names); do
    to_hub=0; leads_to_hub "$name" || to_hub=$?
    [ "$to_hub" != 0 ] || die "$name komt al uit bij deze Hub; overnemen zou nieuwere cijfers overschrijven. Alleen --aanvragen en --vergelijken kunnen nog"
    [ "$to_hub" = 1 ] || die "$name geeft geen bruikbaar antwoord, dus niet te zien of bezoekers al bij deze Hub komen; er is niets overgenomen"
  done
  require_command website:exporteren website:inlezen
  docker exec "$(site_container app)" php artisan website:exporteren </dev/null | artisan website:inlezen \
    || die "overnemen mislukt; er is niets ingelezen (zie de melding hierboven)"
  names="$(site_names)"
  if [ "$(env_get WEBSITE_HOSTS "$STACK_DIR/.env")" != "$names" ]; then
    log "deze Hub laat de website nu ook zien, op: $names"
    previous="$(env_get WEBSITE_HOSTS "$STACK_DIR/.env")"
    set_website_hosts "$names"
    HUB_UPDATE_LOCKED=1 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force \
      || { set_website_hosts "$previous"; die "de Hub kon niet herstarten met de website erbij; de instelling is teruggezet en bezoekers merken niets"; }
  fi
fi

if [ "$MODE" = --vergelijken ]; then
  compare_pages "$HOST" || die "de website in de Hub is niet gelijk aan die in de oude containers"
  log "klaar: de pagina's van $HOST zijn in de Hub gelijk"
  exit 0
fi
compare_pages "$HOST" || die "de website in de Hub is niet gelijk aan de huidige; schakel nog niet om"
log "klaar: alles van $HOST staat in de Hub en is gelijk. Bezoekers zien nog de oude containers, tot het adres in Cloudflare is omgezet"
