#!/usr/bin/env bash
# Servertaak 0027 — make a develop stack with a copy of production a test stand, or close it (ADR 0185, Melding: TAK-0580).
# Doel:      --test lets the app reach Microsoft and every service with a test environment (DPD, GO!, Visma, Mollie with a test key),
#            so everything can be tested. Mail that a person sends with a button really goes out; everything the system sends by
#            itself stays in the log. With an address, automatic mail to just that address goes out too.
#            --dicht closes the way out completely again (as 0017 sets it). Without an option: only shows the state.
# Gebruik:   sudo ops/servertaken/0027-uitgang-kiezen.sh hub-test [--test [address]|--dicht|--status]
#            On the VPS: aquatech-servertaken taak 0027 --test
# Vereist:   root; docker; hub-test with DB_MODE=eigen (0001, 0002) and a closed way out (0017). Never for hub-prod, and never
#            from or to EGRESS=open: that is go-live.
# Duur:      a few minutes; the app restarts once, with the backup and checks of 0002.
# Idempotent: yes; the current choice again only checks that the containers run with it. --test without an address keeps the
#            address chosen before.
# Terugdraaien: the other option. When the start fails, .env goes back by itself.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-test ] || die "deze taak is alleen voor hub-test (nooit voor productie)"
case "${2:---status}" in
  --test) WANTED=test ;;
  --dicht) WANTED=dicht ;;
  --status) WANTED="" ;;
  *) die "onbekende optie: $2 (--test, --dicht of --status)" ;;
esac
MAIL_TO="${3:-}"
[ -z "$MAIL_TO" ] || [ "$WANTED" = test ] || die "een mailadres hoort alleen bij --test"
[ -z "$MAIL_TO" ] || [[ "$MAIL_TO" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$ ]] || die "dit is geen geldig mailadres"
[ "$(id -u)" = 0 ] || die "draai als root"
ENV_FILE="$STACK_DIR/.env"
[ -f "$ENV_FILE" ] || die "$ENV_FILE ontbreekt"
[ "$(env_get DB_MODE "$ENV_FILE")" = eigen ] || die "alleen voor een stack met een eigen database (DB_MODE=eigen)"

NOW="$(env_get EGRESS "$ENV_FILE")"; NOW="${NOW:-open}"
NOW_TO="$(env_get TESTSTAND_MAIL_TO "$ENV_FILE")"
if [ -z "$WANTED" ]; then log "uitgang van $STACK: $NOW"; [ -z "$NOW_TO" ] || log "automatische mail gaat alleen naar: $NOW_TO"; exit 0; fi
case "$NOW" in
  dicht | test) ;;
  *) die "de uitgang staat op '$NOW'; deze taak kiest alleen tussen dicht en test (servertaak 0017 zet hem dicht)" ;;
esac
[ "$WANTED" = dicht ] || MAIL_TO="${MAIL_TO:-$NOW_TO}"
require_cmd docker
if [ "$NOW" = "$WANTED" ] && [ "$NOW_TO" = "$MAIL_TO" ]; then
  # A run that was cut off may have left the containers on the old choice; compose restarts only what differs.
  compose up -d uitgang app queue scheduler >/dev/null || die "de containers starten niet met uitgang $WANTED; draai servertaak 0002 --force"
  log "de uitgang staat op $WANTED; niets te wijzigen"; exit 0
fi

# One write for all lines, so .env is never half changed.
BACKUP="$(mktemp "$STACK_DIR/.env.0027.XXXXXX")"; trap 'rm -f "$BACKUP" "$ENV_FILE.new"' EXIT
cp -p "$ENV_FILE" "$BACKUP"
( umask 077
  grep -v -E '^(EGRESS|MAIL_MAILER|MAIL_SETTINGS_WIN|TESTSTAND_MAIL_TO)=' "$BACKUP" >"$ENV_FILE.new" || true
  printf 'EGRESS=%s\nMAIL_MAILER=log\nMAIL_SETTINGS_WIN=false\nTESTSTAND_MAIL_TO=%s\n' "$WANTED" "$MAIL_TO" >>"$ENV_FILE.new" )
chmod --reference="$BACKUP" "$ENV_FILE.new"; chown --reference="$BACKUP" "$ENV_FILE.new"
mv -f "$ENV_FILE.new" "$ENV_FILE"
log "uitgang: $NOW -> $WANTED. De app herstart nu"
# Wait for a running timer update instead of skipping.
if ! HUB_UPDATE_WAIT=900 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force; then
  cp -p "$BACKUP" "$ENV_FILE.new"; mv -f "$ENV_FILE.new" "$ENV_FILE"
  compose up -d uitgang app queue scheduler >/dev/null 2>&1 || log "herstarten met de oude keuze is niet gelukt; draai servertaak 0002 --force"
  die "starten is mislukt; de uitgang staat weer op $NOW"
fi
if [ "$WANTED" = test ]; then
  log "klaar. Koppelingen werken met testaccounts en Microsoft werkt echt."
  log "LET OP: mail die iemand met een knop verstuurt, gaat echt naar het ingevulde adres. Automatische mail blijft in het log."
  [ -z "$MAIL_TO" ] || log "Automatische mail aan alleen $MAIL_TO komt wel aan."
else
  log "klaar. Er gaat niets meer naar buiten."
fi
