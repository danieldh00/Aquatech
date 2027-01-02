#!/usr/bin/env bash
# Servertaak 0033 — bring the article data and the stock of the production Hub up to date with the test stand (ADR 0200).
# Doel:      articles, suppliers, prices, specifications, pictures, documents and stock that were entered on the test stand (hub-test)
#            go to the production Hub (hub-prod), which is in use. Rows are matched on their id; customers, requests, mail, the website,
#            users, settings and documents of hub-prod are not touched. The rows go from one app container straight into the other.
#            All or nothing, and afterwards every row and all stock is compared (backend/app/Domains/StartData/ArticleDataTakeover.php).
# Gebruik:   sudo ops/servertaken/0033-artikelen-overnemen.sh hub-prod [--proef|--overnemen|--terug] [--vervangen]
#              --proef      (default) does everything in one transaction and takes it back: shows the numbers and what stands in the way
#              --overnemen  the real thing, after a back-up of the whole database and an encrypted copy of the article data as it was
#              --terug      puts that newest copy back: only the article data and the stock, so requests of after the move stay.
#                           Articles deleted after the move come back too
#              --vervangen  also replaces what was changed in hub-prod itself since both were equal; without it such a change stops the task
#            On the VPS: `STACK=hub-prod aquatech-servertaken taak 0033 [--overnemen]`. The trial is also VPS task 019.
# Vereist:   root; docker; both stacks (0001) on the same version (0002); the master key (0021).
# Duur:      a few minutes, depending on the pictures. Meanwhile nobody can change articles or stock in hub-prod; reading goes on.
# Idempotent: yes; a second run only brings over what changed since.
# Terugdraaien: --terug.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
source "$(dirname "$0")/back-up-lib.sh"
MODE=--proef REPLACE=()
for argument in "${@:2}"; do
  case "$argument" in
    --proef | --overnemen | --terug) MODE="$argument" ;;
    --vervangen) REPLACE=(--vervangen) ;;
    *) die "onbekende optie: $argument (--proef, --overnemen, --terug of --vervangen)" ;;
  esac
done
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock openssl
SOURCE=hub-test
COPY_DIR="${COPY_DIR:-$OLD_APP_DIR/backups/artikelen}"
COPY_KEEP_DAYS=30
for stack in "$SOURCE" "$STACK"; do
  [ -f "$HUB_ROOT/$stack/.env" ] || die "$HUB_ROOT/$stack/.env ontbreekt; draai eerst 0001 en 0002 voor $stack"
done

# One command in the app container of a stack; stdin and stdout go through.
artisan() { # <stack> <arguments>
  local stack="$1"; shift
  ( use_stack "$stack"; compose exec -T app php artisan "$@" --no-interaction )
}
require_command() { # <stack> <command>
  local known
  # Not in a pipe: grep -q stops at the first match, and pipefail then takes the cut-off list for an error.
  known="$(artisan "$1" list --raw </dev/null 2>/dev/null)" || true
  grep -q "^$2 " <<<"$known" || die "$1 kent $2 nog niet; werk beide Hubs eerst bij"
}

# No update of either stack while the rows go over: both must keep the same tables.
exec 8>"$HUB_ROOT/$SOURCE/.update.lock" 9>"$STACK_DIR/.update.lock"
flock -w "${LOCK_WAIT:-900}" 8 && flock -w "${LOCK_WAIT:-900}" 9 || die "er loopt nog een update; probeer het later opnieuw"

articles="$(prod_psql -c "select count(*) from $SCHEMA.articles" </dev/null | tr -d '[:space:]')" || die "de database van $STACK antwoordt niet"
[[ "$articles" =~ ^[0-9]+$ ]] || die "de database van $STACK antwoordt niet"
if [ "$articles" = 0 ]; then log "$STACK heeft nog geen artikelen; die vult servertaak 0030"; exit 0; fi
require_command "$STACK" artikelgegevens:overnemen

if [ "$MODE" = --proef ]; then
  require_command "$SOURCE" artikelgegevens:exporteren
  log "proefronde: wat zou er van $SOURCE naar $STACK gaan"
  artisan "$SOURCE" artikelgegevens:exporteren </dev/null | artisan "$STACK" artikelgegevens:overnemen --proef ${REPLACE[@]+"${REPLACE[@]}"} \
    || die "de proefronde is niet gelukt; er is niets gewijzigd (zie de melding hierboven)"
  log "klaar: er is niets gewijzigd"
  exit 0
fi

# The newest copy before the back-up, so --terug names what it puts back before anything else happens.
if [ "$MODE" = --terug ]; then
  copy="$(find "$COPY_DIR" -maxdepth 1 -type f -name 'artikelen-*.enc' 2>/dev/null | sort | tail -n1)"
  [ -n "$copy" ] || die "er is geen kopie van voor het overnemen; er is niets gewijzigd"
  check_mac "$copy" || die "de kopie $(basename "$copy") is beschadigd of van een andere sleutel; er is niets gewijzigd"
fi

log "eerst een back-up van de hele database van $STACK"
PRE_UPDATE_BACKUP_MAX_MINUTES=0 pre_update_backup || die "$UPDATE_ERROR; er is niets gewijzigd"
log "back-up gemaakt: $UPDATE_BACKUP"

if [ "$MODE" = --terug ]; then
  log "de artikelgegevens van $(basename "$copy") terugzetten"
  decrypt_file "$copy" | artisan "$STACK" artikelgegevens:overnemen --terugzetten ${REPLACE[@]+"${REPLACE[@]}"} \
    || die "terugzetten mislukt; er is niets gewijzigd (zie de melding hierboven)"
  log "klaar: artikelen en voorraad van $STACK staan weer zoals voor het overnemen"
  exit 0
fi

require_command "$SOURCE" artikelgegevens:exporteren
SPACE_ERROR=""
enough_space_for $(( $(file_kb "$DUMP_DIR/$UPDATE_BACKUP") * 2 )) "$OLD_APP_DIR" "de kopie van de artikelgegevens" || die "$SPACE_ERROR; er is niets gewijzigd"
install -d -m 0700 "$COPY_DIR"
find "$COPY_DIR" -maxdepth 1 -type f \( -name 'artikelen-*.enc' -o -name 'artikelen-*.enc.hmac' -o -name '.bezig-*' \) -mtime "+$COPY_KEEP_DAYS" -delete
copy="$COPY_DIR/artikelen-$(date -u +%Y%m%d-%H%M%S).enc"; making="$COPY_DIR/.bezig-$$"
trap 'rm -f "$making"' EXIT
( umask 077; artisan "$STACK" artikelgegevens:exporteren </dev/null | encrypt >"$making" ) || die "de kopie van de artikelgegevens is niet gemaakt; er is niets gewijzigd"

log "artikelen, leveranciers, prijzen en voorraad overnemen van $SOURCE"
# pipefail: a side that stops halfway fails the task, and the import then writes nothing.
artisan "$SOURCE" artikelgegevens:exporteren </dev/null | artisan "$STACK" artikelgegevens:overnemen ${REPLACE[@]+"${REPLACE[@]}"} \
  || die "overnemen mislukt; er is niets gewijzigd (zie de melding hierboven)"
# Only now it is the copy to go back to: after a failed run the older one still is.
( umask 077; mac_of "$making" >"$copy.hmac" ); mv -f "$making" "$copy"
log "klaar: terug kan met --terug (kopie $(basename "$copy"), $COPY_KEEP_DAYS dagen)"
