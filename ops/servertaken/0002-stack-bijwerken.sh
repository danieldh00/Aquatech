#!/usr/bin/env bash
# Servertaak 0002 — stack bijwerken naar de nieuwste images van zijn kanaal, met migratie en terugval.
# Doel:      kanaal-tag (master of stable) oplossen naar een digest; bij een nieuwe digest: pull,
#            migraties (service migrate, in het eigen schema van Laravel), en dan de nieuwe versie naast de huidige
#            starten. Werkt die (healthcheck en pagina's), dan gaan bezoekers in één keer over en maakt de oude versie
#            haar verzoeken af; werkt die niet, dan heeft geen bezoeker haar gezien (ADR 0190, switch-lib.sh).
#            Draait er nog niets, dan start de stack gewoon.
# Gebruik:   sudo ops/servertaken/0002-stack-bijwerken.sh <hub-test|hub-prod> [--force|--controleren]
#              --controleren  alleen kijken: lost het kanaal op, zet de uitkomst in update/status/status.json (voor
#                             Beheer > Systeem > Updates, servertaak 0006) en installeert niets
# Vereist:   0001 uitgevoerd; root (de stackmap en .env zijn alleen voor root leesbaar). Bij
#            DB_MODE=bestaand: de Docker-netwerken uit .env bestaan en de rollen/het schema staan op de server.
# Idempotent: zonder nieuwe digest gebeurt er niets. Mislukte digests (images.failed.env) worden
#            overgeslagen tot --force of een nieuwere image; de run faalt dan zichtbaar.
# Productie (TAK-0187, TAK-0329): een stack met back-ups (DB_MODE=bestaand, hub-prod, of BACKUP_HOME in .env zoals op
#            de VPS) maakt bij een nieuw app-image eerst een back-up (of neemt de dump van het afgelopen uur) en draait de
#            migraties op proef op een wegwerpkopie daarvan; mislukt dat, dan stopt de update vóór er iets verandert.
#            MIGRATION_DRYRUN=off in .env slaat alleen de proefdraai over.
# Geheugen:  twee versies tegelijk vragen tijdelijk 140 MB extra in rust en meer bij drukte; onder 500 MB vrij wacht de update op de volgende
#            ronde (UPDATE_MIN_MEMORY_MB; --force slaat dit over).
# Let op:    migraties gaan alleen vooruit. Een teruggerolde image draait op het nieuwe schema;
#            migraties zijn daarom altijd achterwaarts compatibel (eerst toevoegen, later verwijderen).
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
source "$(dirname "$0")/switch-lib.sh"
FORCE="${2:-}"
[[ -z "$FORCE" || "$FORCE" == --force || "$FORCE" == --controleren ]] || die "onbekende optie: $FORCE (--force of --controleren)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock
[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
# A caller that already holds the lock sets HUB_UPDATE_LOCKED=1 (servertaak 0004).
if [ "${HUB_UPDATE_LOCKED:-}" != 1 ]; then
  exec 9>"$STACK_DIR/.update.lock"
  # HUB_UPDATE_WAIT (seconds): wait for a running update instead of skipping (a server task must really run).
  if [[ "${HUB_UPDATE_WAIT:-}" =~ ^[0-9]+$ ]]; then
    flock -w "$HUB_UPDATE_WAIT" 9 || die "andere update loopt nog na ${HUB_UPDATE_WAIT}s"
  else
    flock -n 9 || { log "andere update loopt al"; exit 0; }
  fi
fi
require_disk

IMAGE_CHANNEL="$(env_get IMAGE_CHANNEL "$STACK_DIR/.env")"
APP_IMAGE_REPO="$(env_get APP_IMAGE_REPO "$STACK_DIR/.env")"
WEB_IMAGE_REPO="$(env_get WEB_IMAGE_REPO "$STACK_DIR/.env")"
[[ "$IMAGE_CHANNEL" =~ ^(master|stable|develop)$ ]] || die "IMAGE_CHANNEL moet master, stable of develop zijn"
[ -n "$APP_IMAGE_REPO" ] && [ -n "$WEB_IMAGE_REPO" ] || die "APP_IMAGE_REPO/WEB_IMAGE_REPO ontbreken in .env"
APP_URL="$(env_get APP_URL "$STACK_DIR/.env")"; APP_DOMAIN="$(env_get APP_DOMAIN "$STACK_DIR/.env")"
[[ -n "$APP_URL" && -n "$APP_DOMAIN" && "$APP_URL$APP_DOMAIN" != *'<hostnaam>'* ]] || die "vul APP_URL en APP_DOMAIN in $STACK_DIR/.env in"
DB_MODE="$(env_get DB_MODE "$STACK_DIR/.env")"
DB_NETWORK="$(env_get DB_NETWORK "$STACK_DIR/.env")"; OLD_APP_NETWORK="$(env_get OLD_APP_NETWORK "$STACK_DIR/.env")"
check_db_mode "$DB_MODE" "$(env_get DB_HOST "$STACK_DIR/.env")" "$DB_NETWORK" "$OLD_APP_NETWORK"
# The directories shared with the app for Beheer > Systeem > Updates (0006): status is written here (the app reads it),
# request is written by the app (group 82 = www-data in the app image). Created before `up`, otherwise Docker makes
# them root-owned when it creates the mount.
install -d -m 0755 "$STACK_DIR/update" "$STACK_DIR/update/status"
install -d -m 2770 "$STACK_DIR/update/request"
chgrp "${APP_GID:-82}" "$STACK_DIR/update/request" || log "LET OP: groep van update/request niet gezet; de app kan dan geen aanvragen schrijven"
if [ "$DB_MODE" = bestaand ]; then
  # We join the old stack's networks; we never create them (that would hide a typo until the app cannot reach its database).
  for network in "$DB_NETWORK" "$OLD_APP_NETWORK"; do
    docker network inspect "$network" >/dev/null 2>&1 || die "Docker-netwerk $network bestaat niet"
  done
fi
for name in app_key db_migrate_password db_app_password; do
  [ -s "$STACK_DIR/secrets/$name" ] || die "secrets/$name ontbreekt of is leeg; draai eerst 0001"
done
optional_secret graph_client_secret

# Like the old app (B-03, deploy/apps01/update.sh): only images with a cosign signature from images.yml on
# master start. cosign resolves the channel tag and verifies that digest; only then is exactly that digest pulled.
# IMAGE_SIGNATURE=off in the stack's .env skips the check (emergency only, logged).
SIGNATURE="$(env_get IMAGE_SIGNATURE "$STACK_DIR/.env" 2>/dev/null || true)"
SIGNATURE="${SIGNATURE:-required}"
[[ "$SIGNATURE" =~ ^(required|off)$ ]] || die "IMAGE_SIGNATURE moet required of off zijn"
[ "$SIGNATURE" = off ] && log "LET OP: handtekening van de images wordt niet gecontroleerd (IMAGE_SIGNATURE=off)"
[ "$SIGNATURE" = off ] || command -v cosign >/dev/null 2>&1 || die "cosign ontbreekt (oude servertaak 011); zonder handtekeningcontrole start er niets"

# errexit does not apply inside $(...): a failed pull must not fall back to the stale local tag.
# Exit 1 = pull failed, 2 = no valid signature.
resolve() {
  local tag="${2:-$IMAGE_CHANNEL}" digest
  if [ "$SIGNATURE" = off ]; then
    docker pull --quiet "$1:$tag" >/dev/null || return 1
    docker image inspect --format '{{index .RepoDigests 0}}' "$1:$tag"
    return 0
  fi
  # A failed verify is retried: a signature lookup can hit a transient Rekor/TUF/registry error, and images.yml
  # runs before the fix that tags `master` only after signing could still leave a short unsigned window.
  # HUB_SIGN_RETRY_DELAY (seconds, default 20) is the wait between the 3 attempts.
  local attempt
  for attempt in 1 2 3; do
    digest="$(cosign_digest "$1:$tag" "$IMAGE_CHANNEL")" && break
    [ "$attempt" -lt 3 ] || return 2
    log "handtekening van $1:$tag nog niet bevestigd; poging $((attempt + 1)) van 3 over ${HUB_SIGN_RETRY_DELAY:-20}s" >&2
    sleep "${HUB_SIGN_RETRY_DELAY:-20}"
  done
  docker pull --quiet "$1@$digest" >/dev/null || return 1
  printf '%s@%s' "$1" "$digest"
}
# resolve_or_die <repo>: the verified digest, or stop with the reason.
resolve_or_die() {
  local result rc=0
  result="$(resolve "$1")" || rc=$?
  [ "$rc" -ne 2 ] || die "handtekening van $1:$IMAGE_CHANNEL niet bevestigd (images.yml op de branch van kanaal $IMAGE_CHANNEL); niets bijgewerkt"
  [ "$rc" -eq 0 ] || die "pull van $1:$IMAGE_CHANNEL mislukt"
  printf '%s' "$result"
}
# images.yml moves the channel tag per image, seconds apart: a run in between would start a new API with an old SPA
# (Melding: TAK-0336). Both images must come from the same commit; when they differ, look again
# (3 attempts, HUB_PAIR_RETRY_DELAY seconds apart, default 20), then stop visibly without changing anything. An image
# without a commit (built before images.yml set the label) is accepted.
for attempt in 1 2 3; do
  new_app="$(resolve_or_die "$APP_IMAGE_REPO")" || exit 1
  new_web="$(resolve_or_die "$WEB_IMAGE_REPO")" || exit 1
  app_commit="$(image_commit "$new_app")"; web_commit="$(image_commit "$new_web")"
  if [ -z "$app_commit" ] || [ -z "$web_commit" ] || [ "$app_commit" = "$web_commit" ]; then break; fi
  [ "$attempt" -lt 3 ] || die "app-image (${app_commit:0:7}) en web-image (${web_commit:0:7}) komen niet uit dezelfde commit; niets bijgewerkt, de volgende ronde kijkt opnieuw"
  log "app-image (${app_commit:0:7}) en web-image (${web_commit:0:7}) komen niet uit dezelfde commit; opnieuw kijken over ${HUB_PAIR_RETRY_DELAY:-20}s"
  sleep "${HUB_PAIR_RETRY_DELAY:-20}"
done
new_env="APP_IMAGE=$new_app"$'\n'"WEB_IMAGE=$new_web"

# Beheer > Systeem > Updates (servertaak 0006): what runs and what is available, as short build names (the commit the
# image was built from, see APP_VERSION in the Dockerfile). Only when the status directory exists; never fatal.
if [ -d "$STACK_DIR/update/status" ]; then
  write_update_status "$(image_build "$(env_get APP_IMAGE "$STACK_DIR/images.env" 2>/dev/null || true)")" "$(image_build "$new_app")" "$IMAGE_CHANNEL" || true
fi
if [ "$FORCE" = --controleren ]; then
  log "controle klaar: beschikbaar $(image_build "$new_app")"
  exit 0
fi

# A run that was cut off between writing images.env and the end of `up` (power loss, a reboot, the unit's time limit)
# leaves this marker (Melding: TAK-0386). Without it the next run would see the new digests in images.env and report
# "no new images" while the old containers, or none, are running.
BUSY_MARK="$STACK_DIR/.update-bezig"
interrupted=false
if [ -e "$BUSY_MARK" ]; then
  interrupted=true
  log "LET OP: de vorige update is afgebroken; de stack wordt nu alsnog in orde gebracht"
fi

# Images that failed before are not retried every run; the run stays failed so it is visible.
# Retry with --force, or wait for a newer image.
if [ "$FORCE" != --force ] && [ "$new_env" = "$(cat "$STACK_DIR/images.failed.env" 2>/dev/null)" ]; then
  if [ "$interrupted" = true ]; then
    # Cut off while rolling back: finish that, with the images that should run.
    if site_runs; then
      keep_running_version || log "LET OP: de wachtrij en planner starten niet na een afgebroken update"
    else
      if [ "$new_env" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ] && [ -s "$STACK_DIR/images.prev.env" ]; then
        cp "$STACK_DIR/images.prev.env" "$STACK_DIR/images.env"
      fi
      compose up -d --remove-orphans --wait --wait-timeout 240 || log "LET OP: terugrollen na een afgebroken update mislukt"
    fi
    rm -f "$BUSY_MARK"
  fi
  die "deze images zijn eerder mislukt; overgeslagen (gebruik --force om opnieuw te proberen)"
fi

if [ "$FORCE" != --force ] && [ "$interrupted" = false ] && [ "$new_env" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  log "geen nieuwe images ($IMAGE_CHANNEL)"
  exit 0
fi

if [ "$FORCE" != --force ] && site_runs; then
  # A run that was cut off may have left the background work stopped and a second set in memory: first put that right.
  [ "$interrupted" = false ] || keep_running_version || log "LET OP: de wachtrij en planner starten niet na een afgebroken update"
  require_memory
fi

# Stacks with backups (Melding: TAK-0187, TAK-0329): a fresh backup first, then the new image migrates a throw-away
# copy of it. A failure stops here, before anything changes: the running version keeps running and the images are
# marked failed, so the quarter-hour timer does not make a backup every round. MIGRATION_DRYRUN=off in .env skips the
# dry run (emergency only, logged); the backup always runs.
# Which stacks: next to the old database (DB_MODE=bestaand), hub-prod, and a stand-alone stack whose backups are set
# up (BACKUP_HOME in .env, servertaak 0021: the VPS). A bare test stack without backups has nothing to roll back to.
# A first install (no version running yet, e.g. the switch-over in 0004) has nothing to keep and is left alone.
current_app="$(env_get APP_IMAGE "$STACK_DIR/images.env" 2>/dev/null || true)"
has_backups=false
if [ "$DB_MODE" = bestaand ] || [ "$STACK" = hub-prod ] || [ -n "$(env_get BACKUP_HOME "$STACK_DIR/.env" 2>/dev/null || true)" ]; then
  has_backups=true
fi
if [ "$has_backups" = true ] && [ -n "$current_app" ] && [ "$new_app" != "$current_app" ]; then
  source "$(dirname "$0")/back-up-lib.sh"
  if ! pre_update_backup; then
    printf '%s\n' "$new_env" >"$STACK_DIR/images.failed.env"
    die "geen back-up vóór de update ($UPDATE_ERROR); niets bijgewerkt, de huidige versie draait door"
  fi
  log "Voorbereiding: back-up vóór de update $UPDATE_BACKUP ($([ "$UPDATE_BACKUP_NEW" = true ] && echo 'nu gemaakt' || echo 'recent, hergebruikt'))"
  dry_run="$(env_get MIGRATION_DRYRUN "$STACK_DIR/.env" 2>/dev/null || true)"
  if [ "$dry_run" = off ]; then
    log "LET OP: migratie-proefdraai staat uit (MIGRATION_DRYRUN=off)"
  else
    dry_rc=0
    migration_dry_run "$new_app" "$UPDATE_BACKUP" || dry_rc=$?
    case "$dry_rc" in
      0) log "Voorbereiding: $DRYRUN_MESSAGE" ;;
      2) log "LET OP: $DRYRUN_MESSAGE; de update gaat door" ;;
      *)
        printf '%s\n' "$new_env" >"$STACK_DIR/images.failed.env"
        die "migratie-proefdraai mislukt: $DRYRUN_MESSAGE. Niets bijgewerkt, de huidige versie draait door (back-up: $UPDATE_BACKUP)"
        ;;
    esac
  fi
fi

# Keep the last good version: only move images.env aside when the images really change
# (a --force on the same digests must not overwrite images.prev.env). The marker holds the images that still have to
# prove themselves: after a cut-off run those are in images.env, and images.prev.env already is the last good version.
unproven=false
if [ -s "$BUSY_MARK" ] && [ "$(cat "$BUSY_MARK")" = "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then unproven=true; fi
if [ "$new_env" != "$(cat "$STACK_DIR/images.env" 2>/dev/null)" ]; then
  printf '%s\n' "$new_env" >"$BUSY_MARK"
  [ "$unproven" = true ] || cp "$STACK_DIR/images.env" "$STACK_DIR/images.prev.env" 2>/dev/null || true
elif [ "$unproven" = false ]; then
  : >"$BUSY_MARK"
fi
printf '%s\n' "$new_env" >"$STACK_DIR/images.env"
log "nieuw: ${new_app##*@} / ${new_web##*@}"

# A running site gets the new version next to the old one (switch-lib.sh). Without one there are no visitors to keep: `up`
# runs the one-off `migrate` service first, and the other services only start when it succeeded.
switching=false
if site_runs; then switching=true; fi
start_version() {
  if [ "$switching" = true ]; then switch_version; return; fi
  remove_leftovers
  compose up -d --remove-orphans --wait --wait-timeout 240 || return 1
  record_slot "$(env_get HUB_SLOT "$STACK_DIR/slot.env")"
}
if start_version; then
  log "bijgewerkt en gezond"
  if [ "$switching" = true ]; then write_downtime || true; fi
  rm -f "$STACK_DIR/images.failed.env" "$BUSY_MARK"
  if [ -d "$STACK_DIR/update/status" ]; then
    write_update_status "$(image_build "$new_app")" "$(image_build "$new_app")" "$IMAGE_CHANNEL" || true
  fi
  # Keep the previous images local for a rollback without the registry: a local tag stops
  # `image prune` from removing them. Then drop the dangling images (older builds without a tag or container)
  # and the build cache, so the disk does not fill up update after update. Dangling only: the old app's tagged
  # images stay.
  for key in APP_IMAGE WEB_IMAGE; do
    ref="$(env_get "$key" "$STACK_DIR/images.prev.env" 2>/dev/null || true)"
    [ -z "$ref" ] || docker tag "$ref" "${ref%@*}:prev-$STACK" || log "kon $ref niet als prev taggen"
  done
  docker image prune -f >/dev/null 2>&1 || log "image prune mislukt"
  docker builder prune -f >/dev/null 2>&1 || log "builder prune mislukt"
  # Images pulled by digest are not dangling: remove the old releases that no stack or container uses any more.
  remove_unused_hub_images "$APP_IMAGE_REPO" "$WEB_IMAGE_REPO"
  # Development environment only (ADR 0167): top up the test data set after the update. The app refuses itself
  # without TESTDATA=aan, so this is a second lock, not the only one. A failure never fails the update.
  if [ "$(env_get TESTDATA "$STACK_DIR/.env" 2>/dev/null || true)" = aan ]; then
    compose exec -T app php artisan testdata:vullen --no-interaction || log "testdata aanvullen mislukt (update zelf is goed)"
  fi
  exit 0
fi

log "start mislukt; terug naar vorige images"
printf '%s\n' "$new_env" >"$STACK_DIR/images.failed.env"
# The cause of a failed start, kept in a file before anything is stopped (0003 shows it in the old app, so nobody
# has to scroll back in a terminal): container states, then the last lines of every service.
{
  echo "# start mislukt op $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  compose ps -a --format '{{.Service}}: {{.State}} {{.Status}}' || true
  compose logs --no-color --tail=60 || true
} >"$STACK_DIR/laatste-fout.log" 2>&1
cat "$STACK_DIR/laatste-fout.log"
if [ "$switching" = true ]; then
  background=true
  keep_running_version || background=false
  write_downtime || true
  # The same images with other settings (--force) are not a failed version, and a busy table passes by itself.
  if [ "$TRY_AGAIN" = true ] || [ "$new_env" = "$(cat "$STACK_DIR/images.env")" ]; then rm -f "$STACK_DIR/images.failed.env"; fi
  rm -f "$BUSY_MARK"
  [ "$background" = true ] || die "update mislukt; de site draait door op de vorige versie, maar de wachtrij en planner starten niet"
  die "update mislukt; de vorige versie draait door en bezoekers hebben de nieuwe niet gezien"
fi
if [ -s "$STACK_DIR/images.prev.env" ]; then
  cp "$STACK_DIR/images.prev.env" "$STACK_DIR/images.env"
  rolled_back=true
  compose up -d --remove-orphans --wait --wait-timeout 240 || rolled_back=false
  rm -f "$BUSY_MARK"
  [ "$rolled_back" = true ] || die "ook terugrollen mislukt"
  die "update mislukt, vorige versie draait weer"
fi
# First install that failed: nothing to go back to. Stop our own containers (never the old app's).
compose down --remove-orphans || true
: >"$STACK_DIR/images.env"
rm -f "$BUSY_MARK"
die "update mislukt en er is geen vorige versie; de stack is gestopt"
