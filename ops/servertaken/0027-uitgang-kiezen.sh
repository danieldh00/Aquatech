#!/usr/bin/env bash
# Servertaak 0027 — choose what a develop stack with a copy of production may reach (ADR 0185, Melding: TAK-0580).
# Doel:      --microsoft lets the app reach login.microsoftonline.com and graph.microsoft.com and nothing else, so setting up and
#            signing in with Microsoft work. Every mail stays in the log and all other services stay closed.
#            --dicht closes the way out completely again (as 0017 sets it). Without an option: only shows the state.
# Gebruik:   sudo ops/servertaken/0027-uitgang-kiezen.sh hub-test [--microsoft|--dicht|--status]
#            On the VPS: aquatech-servertaken taak 0027 --microsoft
# Vereist:   root; docker; hub-test with DB_MODE=eigen (0001, 0002) and a closed way out (0017). Never for hub-prod, and never
#            from or to EGRESS=open: that is go-live.
# Duur:      a few minutes; the app restarts once, with the backup and checks of 0002.
# Idempotent: yes; the current choice again changes nothing.
# Terugdraaien: the other option. When the start fails, .env goes back by itself.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-test ] || die "deze taak is alleen voor hub-test (nooit voor productie)"
case "${2:---status}" in
  --microsoft) WANTED=microsoft ;;
  --dicht) WANTED=dicht ;;
  --status) WANTED="" ;;
  *) die "onbekende optie: $2 (--microsoft, --dicht of --status)" ;;
esac
[ "$(id -u)" = 0 ] || die "draai als root"
ENV_FILE="$STACK_DIR/.env"
[ -f "$ENV_FILE" ] || die "$ENV_FILE ontbreekt"
[ "$(env_get DB_MODE "$ENV_FILE")" = eigen ] || die "alleen voor een stack met een eigen database (DB_MODE=eigen)"

NOW="$(env_get EGRESS "$ENV_FILE")"; NOW="${NOW:-open}"
if [ -z "$WANTED" ]; then log "uitgang van $STACK: $NOW"; exit 0; fi
case "$NOW" in
  dicht | microsoft) ;;
  *) die "de uitgang staat op '$NOW'; deze taak kiest alleen tussen dicht en microsoft (servertaak 0017 zet hem dicht)" ;;
esac
if [ "$NOW" = "$WANTED" ]; then log "de uitgang staat al op $WANTED; niets te doen"; exit 0; fi
require_cmd docker

# One write for all lines, so .env is never half changed.
BACKUP="$(mktemp "$STACK_DIR/.env.0027.XXXXXX")"; trap 'rm -f "$BACKUP" "$ENV_FILE.new"' EXIT
cp -p "$ENV_FILE" "$BACKUP"
( umask 077
  grep -v -E '^(EGRESS|MAIL_MAILER|MAIL_SETTINGS_WIN)=' "$BACKUP" >"$ENV_FILE.new" || true
  printf 'EGRESS=%s\nMAIL_MAILER=log\nMAIL_SETTINGS_WIN=false\n' "$WANTED" >>"$ENV_FILE.new" )
chmod --reference="$BACKUP" "$ENV_FILE.new"; chown --reference="$BACKUP" "$ENV_FILE.new"
mv -f "$ENV_FILE.new" "$ENV_FILE"
log "uitgang: $NOW -> $WANTED; mail blijft in het log. De app herstart nu"
# Wait for a running timer update instead of skipping.
if ! HUB_UPDATE_WAIT=900 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force; then
  cp -p "$BACKUP" "$ENV_FILE.new"; mv -f "$ENV_FILE.new" "$ENV_FILE"
  compose up -d uitgang app queue scheduler >/dev/null 2>&1 || log "herstarten met de oude keuze is niet gelukt; draai servertaak 0002 --force"
  die "starten is mislukt; de uitgang staat weer op $NOW"
fi
if [ "$WANTED" = microsoft ]; then
  log "klaar. De app bereikt nu alleen Microsoft. Mail gaat nog steeds alleen naar het log."
else
  log "klaar. Er gaat niets meer naar buiten."
fi
