#!/usr/bin/env bash
# Servertaak 0032 — remove the old containers of aquatechservice.nl after this Hub took over the website (Melding: TAK-0635, ADR 0196).
# Doel:      two steps with time in between, because the second one cannot be undone:
#              --stoppen      checks that visitors really come to this Hub, takes over what visitors asked until now once more (0031), makes a
#                             last back-up, and then stops and removes the containers and their timers. The data, the keys and the back-ups
#                             stay on the disk, so the old website can come back in a few minutes.
#              --verwijderen  at least 30 days later: removes its database, files, images, keys and back-ups. After 30 days no back-up of the
#                             website is allowed to exist any more anyhow: they hold personal data.
# Gebruik:   sudo ops/servertaken/0032-oude-website-opruimen.sh hub-prod --stoppen|--verwijderen
#            On the VPS: `STACK=hub-prod aquatech-servertaken taak 0032 --stoppen`.
#            Only with the approval of the owner. Both steps ask for a word in the terminal; YES=1 answers it.
# Vereist:   root; docker; curl; 0031 done and the address switched in Cloudflare.
# Duur:      a few minutes.
# Idempotent: yes.
# Terugdraaien: after --stoppen: bash /opt/aquatechservice-site/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh --force (starts everything again, the
#            timers too) and the address back in Cloudflare. After --verwijderen: not possible.
# Let op:    the Proxmox host fetches the back-ups of the live site every night (aquatechservice-kopie.timer) and keeps its own copies. Those
#            are not on this server, so this task does not touch them; see docs/website-overzetten.md.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
source "$(dirname "$0")/website-lib.sh"
MODE="${2:-}"
[[ "$MODE" =~ ^--(stoppen|verwijderen)$ ]] || die "geef --stoppen of --verwijderen mee"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker curl systemctl
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt"
[ "$SITE_DIR" != / ] && [[ "$SITE_DIR" == /*/* ]] || die "ongeldige SITE_DIR"
if [ ! -d "$SITE_DIR" ]; then log "de oude website staat niet (meer) op deze server; niets te doen"; exit 0; fi

KEEP_DAYS=30
STOPPED="$SITE_DIR/.gestopt"
# The last requests and the back-up are done; from here on only stopping is left, also when that breaks off halfway.
SAVED="$SITE_DIR/.stoppen-bezig"
UNITS=(aquatechservice-site.timer aquatechservice-site-backup.timer aquatechservice-site-request.path)

confirm() { # <question> <word>
  local answer=""
  [ "${YES:-}" != 1 ] || return 0
  printf '%s Typ %s: ' "$1" "$2" >&2
  { read -r answer </dev/tty; } 2>/dev/null || die "geen terminal om te bevestigen; niets gedaan"
  [ "$answer" = "$2" ] || die "niet bevestigd; niets gedaan"
}

# Visitors must be here already. /login of the website only sends people to this Hub when this Hub answers.
hub="$(env_get APP_URL "$STACK_DIR/.env")"; hub="${hub%/}"
shown=" $(env_get WEBSITE_HOSTS "$STACK_DIR/.env") "
for name in $(site_names); do
  [[ "$shown" == *" $name "* ]] || die "deze Hub laat $name niet zien; draai eerst 0031"
  target="$(curl -s -m 20 -o /dev/null -w '%{redirect_url}' "https://$name/login" || true)"
  # Laravel leaves the slash at the end of a redirect out.
  [ "${target%/}" = "$hub/app" ] || die "$name komt nog niet uit bij deze Hub; zet eerst het adres om in Cloudflare"
  [ "$(curl -s -m 20 -o /dev/null -w '%{http_code}' "https://$name/" || true)" = 200 ] || die "$name geeft geen pagina; er is niets gestopt"
done

if [ "$MODE" = --stoppen ]; then
  if [ -z "$(docker ps -aq --filter "label=com.docker.compose.project=$SITE_PROJECT")" ] && [ -f "$STOPPED" ]; then log "de oude containers zijn al weg sinds $(cat "$STOPPED")"; exit 0; fi
  confirm "De oude containers van de website stoppen? De gegevens blijven nog $KEEP_DAYS dagen staan." stoppen
  # A website that runs (again) can have new requests, and its 30 days start again.
  if [ -n "$(site_container app)" ] && [ -n "$(site_container web)" ]; then rm -f "$SAVED" "$STOPPED"; fi
  if [ ! -f "$SAVED" ]; then
    log "laatste aanvragen van de oude website overnemen"
    bash "$(dirname "$0")/0031-website-overnemen.sh" "$STACK" --aanvragen
    log "laatste back-up van de oude website"
    bash "$SITE_DIR/repo/vps/scripts/0008-nieuwe-site-bijwerken.sh" --backup || die "de laatste back-up is mislukt; er is niets gestopt"
    : >"$SAVED"
  fi
  # First the timers, or the next round starts everything again.
  systemctl disable --now "${UNITS[@]}" >/dev/null 2>&1 || die "de timers van de oude website konden niet uit; er is niets gestopt"
  docker compose -p "$SITE_PROJECT" down --remove-orphans || die "niet alle oude containers zijn gestopt; draai deze taak opnieuw"
  date -u +%F >"$STOPPED"; rm -f "$SAVED"
  log "klaar: de oude containers zijn weg. De gegevens staan nog in $SITE_DIR en in de volumes; opruimen kan vanaf $(date -u -d "+$KEEP_DAYS days" +%F) met --verwijderen"
  exit 0
fi

[ -f "$STOPPED" ] || die "de oude containers zijn nog niet gestopt; draai eerst --stoppen"
since="$(cat "$STOPPED")"
[[ "$since" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || die "onleesbare datum in $STOPPED"
[ "$(date -u +%s)" -ge "$(date -u -d "$since +$KEEP_DAYS days" +%s)" ] || die "de oude containers zijn pas sinds $since weg; verwijderen kan vanaf $(date -u -d "$since +$KEEP_DAYS days" +%F)"
[ -z "$(docker ps -q --filter "label=com.docker.compose.project=$SITE_PROJECT")" ] || die "de oude website draait weer; draai eerst --stoppen"
confirm "De database, bestanden, sleutels en back-ups van de oude website voorgoed verwijderen?" verwijderen
docker ps -aq --filter "label=com.docker.compose.project=$SITE_PROJECT" | xargs -r docker rm >/dev/null
for kind in volume network; do
  docker "$kind" ls -q --filter "label=com.docker.compose.project=$SITE_PROJECT" | xargs -r docker "$kind" rm >/dev/null || die "een $kind van de oude website is nog in gebruik; draai deze taak opnieuw"
done
for repo in aquatechservice-app aquatechservice-web; do
  docker image ls --format '{{.Repository}}:{{.Tag}}' "$repo" | xargs -r docker image rm >/dev/null 2>&1 || log "niet alle images van $repo zijn weg"
done
docker buildx rm aquatechservice >/dev/null 2>&1 || true
rm -f "${SYSTEMD_DIR:-/etc/systemd/system}"/aquatechservice-site{,-backup,-request}.{service,timer,path}
systemctl daemon-reload
rm -rf -- "$SITE_DIR"
log "klaar: van de oude website staat niets meer op deze server"
