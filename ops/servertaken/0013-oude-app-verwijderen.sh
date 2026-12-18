#!/usr/bin/env bash
# Servertaak 0013 — remove the old app container now that the new stack serves app and webshop on its own (Melding: TAK-0201).
# Goal:      nothing depends on the old app (hub/) any more: nginx sends every address to Laravel or the Vue app, the
#            take-over imports ran once and are no longer started. This task takes the old app off the server after a
#            final backup. The DATA stays: the shared database container (aquatech-postgres, old schema `aquatech` and
#            new schema `hub`), the old data folder, secrets and the task ledger in OLD_APP_DIR, the daily database backup,
#            WAL archiving and the tunnel (aquatech-cloudflared) are kept.
#            Steps: checks → encrypted backup of the whole database (pg-backup.sh; no backup = nothing changes) → old
#            update/restore-test units and the obsolete test environment (hub-proef) off → compose override so the old
#            app never starts again and the tunnel no longer waits for it → old app container and its images removed →
#            take-over rights of app_migrate on the old schema revoked → copy of the old master key in the new stack removed.
# Usage:     sudo ops/servertaken/0013-oude-app-verwijderen.sh hub-prod
#            First time via servertaak 034 (runs 0001 and 0002 on the fixed commit first, then this).
# Requires:  root; hub-prod with DB_MODE=bestaand whose web and hub-edge containers are healthy; the database container
#            PROD_DB_CONTAINER (default aquatech-postgres) running; OLD_APP_DIR (default /opt/apps/aquatech) with
#            COMPOSE_FILE in .env; Docker Compose 2.20.2 or newer.
# Idempotent: yes; a second run makes a new backup and finds nothing else left to do.
# Not undoable by a fallback: 0004 --terugval no longer works afterwards. Restoring the old app means reinstalling it from
#            the last old image; its data is still in the database and data/.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
[ "$#" -le 1 ] || die "onbekende optie: $2"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
OLD_APP_CONTAINER="${OLD_APP_CONTAINER:-aquatech}"
OLD_APP_IMAGE_REPO="${OLD_APP_IMAGE_REPO:-ghcr.io/danieldh00/aquatech}"
OVERRIDE=compose.zonder-oude-app.yml
SHOP_OVERRIDE=compose.shop-api.yml
MARKER="$OLD_APP_DIR/.oude-app-verwijderd"
units="${SYSTEMD_DIR:-/etc/systemd/system}"

[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = bestaand ] || die "DB_MODE in $STACK_DIR/.env moet bestaand zijn"
[ -f "$OLD_APP_DIR/.env" ] || die "oude app-map niet gevonden in $OLD_APP_DIR"

# COMPOSE_FILE of the old compose project: read and write one line, rights and owner of .env stay as they are.
old_compose_files() { sed -n 's/^COMPOSE_FILE=//p' "$OLD_APP_DIR/.env" | tail -n1; }
set_old_compose_files() { # <value>
  local tmp
  tmp="$(mktemp "$OLD_APP_DIR/.env.XXXXXX")"
  { grep -v '^COMPOSE_FILE=' "$OLD_APP_DIR/.env" || true; echo "COMPOSE_FILE=$1"; } >"$tmp"
  chmod --reference="$OLD_APP_DIR/.env" "$tmp"; chown --reference="$OLD_APP_DIR/.env" "$tmp"
  mv -f "$tmp" "$OLD_APP_DIR/.env"
}
# Version of the docker compose plugin as a number (2.20.2 -> 22002); 0 when unknown.
compose_version_number() {
  docker compose version --short 2>/dev/null | sed 's/^v//' \
    | awk -F. '/^[0-9]+\.[0-9]+/ { printf "%d", $1 * 10000 + $2 * 100 + $3; found = 1 } END { if (!found) print 0 }'
}

[[ "$(old_compose_files)" == *compose.yml* ]] || die "COMPOSE_FILE ontbreekt in $OLD_APP_DIR/.env"
[ "$(compose_version_number)" -ge 22002 ] || die "Docker Compose 2.20.2 of nieuwer nodig (nu: $(docker compose version --short 2>/dev/null || echo onbekend))"
docker inspect --format '{{.State.Running}}' "$PROD_DB_CONTAINER" 2>/dev/null | grep -qx true \
  || die "productiedatabase $PROD_DB_CONTAINER draait niet"
# The new stack must carry production on its own before the old app goes.
for service in web hub-edge; do
  id="$(docker ps -q --filter "label=com.docker.compose.project=$STACK" --filter "label=com.docker.compose.service=$service" | head -n1)"
  state="$([ -n "$id" ] && docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$id" 2>/dev/null || true)"
  [[ "$state" == healthy || "$state" == running ]] \
    || die "nieuwe stack: dienst $service draait niet gezond (${state:-niet gevonden}); er is niets veranderd"
done
require_disk

exec 9>"$STACK_DIR/.update.lock"
flock -w 600 9 || die "andere update loopt al"

# 1. Final backup of the whole database (old schema aquatech and new schema hub). No backup = nothing changes.
install -m 0755 "$REPO_DIR/deploy/apps01/localdb/pg-backup.sh" "$OLD_APP_DIR/pg-backup.sh"
log "laatste versleutelde back-up van de database (oud en nieuw schema)"
APP_DIR="$OLD_APP_DIR" PG_CONTAINER="$PROD_DB_CONTAINER" bash "$OLD_APP_DIR/pg-backup.sh" \
  || die "back-up mislukt; er is niets veranderd"

# 2. Units that update or test the old app, and the obsolete test environment that ran next to it. The database backup
#    (aquatech-pg-backup.timer) and WAL archiving stay on.
old_units=(aquatech-update.timer aquatech-update.path aquatech-restore-test.timer aquatech-restore-test.path
  aquatech-restore-test-drive.path hub-proef-bijwerken.timer hub-proef-verversen.path)
for unit in "${old_units[@]}"; do
  if [ -e "$units/$unit" ]; then
    systemctl disable --now "$unit" >/dev/null 2>&1 || true
    log "$unit uitgezet"
  fi
done
if [ -n "$(docker ps -q --filter label=com.docker.compose.project=hub-proef)" ]; then
  log "proefomgeving stoppen (draaide de oude app mee); de gegevens blijven staan"
  docker ps -q --filter label=com.docker.compose.project=hub-proef | xargs -r docker stop >/dev/null
fi

# 3. The old app never starts again via compose and the tunnel no longer waits for it; the old webshop override goes out.
install -m 0644 "$REPO_DIR/deploy/apps01/$OVERRIDE" "$OLD_APP_DIR/$OVERRIDE"
files=":$(old_compose_files):"
files="${files//:$SHOP_OVERRIDE:/:}"
[[ "$files" == *":$OVERRIDE:"* ]] || files="$files$OVERRIDE:"
files="${files#:}"; files="${files%:}"
[ "$files" = "$(old_compose_files)" ] || { set_old_compose_files "$files"; log "COMPOSE_FILE oude map: $files"; }

# 4. Old app container and its images. The container's data folder (data/) is a bind mount and stays.
if docker inspect "$OLD_APP_CONTAINER" >/dev/null 2>&1; then
  log "oude app-container $OLD_APP_CONTAINER stoppen en verwijderen"
  docker stop "$OLD_APP_CONTAINER" >/dev/null || true
  docker rm "$OLD_APP_CONTAINER" >/dev/null || die "verwijderen van container $OLD_APP_CONTAINER mislukt"
fi
for image in $(docker image ls -q "$OLD_APP_IMAGE_REPO" 2>/dev/null | sort -u); do
  docker image rm "$image" >/dev/null 2>&1 || log "image $image nog in gebruik; blijft staan"
done

# 5. app_migrate read the old schema only for the one-off take-over (0004); that right goes.
db="$(env_get DB_DATABASE "$STACK_DIR/.env")"
docker exec -i "$PROD_DB_CONTAINER" psql -X -q -v ON_ERROR_STOP=1 -U postgres -d "$db" <<'SQL' || die "rechten intrekken mislukt"
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'app_migrate') THEN
    IF EXISTS (SELECT 1 FROM pg_namespace WHERE nspname = 'aquatech') THEN
      REVOKE SELECT ON ALL TABLES IN SCHEMA aquatech FROM app_migrate;
      REVOKE USAGE ON SCHEMA aquatech FROM app_migrate;
    END IF;
    ALTER ROLE app_migrate NOBYPASSRLS;
  END IF;
END
$$;
SQL
log "app_migrate leest het oude schema niet meer"

# 6. The new stack no longer mounts the old master key (compose.naast-oud.yaml); its copy goes. The original stays in
#    OLD_APP_DIR/secrets (needed to read old backups).
if [ -e "$STACK_DIR/secrets/legacy_master_key" ]; then
  rm -f "$STACK_DIR/secrets/legacy_master_key"
  log "kopie van de oude hoofdsleutel uit de nieuwe stack verwijderd"
fi

date -u +%Y-%m-%dT%H:%M:%SZ >"$MARKER"
log "klaar: oude app verwijderd. Database, back-ups, WAL, tunnel en $OLD_APP_DIR/data blijven staan."
