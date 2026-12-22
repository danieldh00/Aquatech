#!/usr/bin/env bash
# Servertaak 0004 — overstap van de oude app naar de nieuwe stack op dezelfde server (stack hub-prod).
# Doel:      de nieuwe app neemt productie over (ADR 0095, docs/omzetting/cutover.md). De nieuwe stack draait naast de
#            oude op de BESTAANDE PostgreSQL-server, in een eigen schema (`hub`) van dezelfde database; de overname-keten
#            (*:import-oud --auto) leest bij de eerste start het oude schema `aquatech`. De oude app blijft draaien: als
#            achterkant voor de paden die nog niet zijn omgezet, voor de webshop (die nu de nieuwe API gebruikt) en als
#            terugval. Het oude schema wordt alleen gelezen.
#            Stappen: versleutelde back-up (pg-backup.sh, nu ook schema hub) → proefomgeving stoppen (geheugen) →
#            rollen en schema op de bestaande server (docker/db/10-roles.sh) + leesrecht op het oude schema voor de
#            overname → nieuwste images, migraties en overname (0002) → shopsleutel → oude webshop op de nieuwe API →
#            bijwerk-timer (0002 elk kwartier).
# Gebruik:   sudo ops/servertaken/0004-overstap.sh hub-prod [--terugval]
#              --terugval  oude webshop terug op de eigen database, bijwerk-timer uit en de nieuwe stack stoppen. De tunnel wijst daarna
#                          weer naar de oude app (http://aquatech:3300). Wat in de nieuwe app is ingevoerd, staat niet
#                          in de oude database.
#            Eerste keer via servertaak 027 van de oude app (die roept 0001 met DB_MODE=bestaand aan en daarna deze).
# Vereist:   0001 met DB_MODE=bestaand; root; de productiedatabase draait als container PROD_DB_CONTAINER (standaard
#            aquatech-postgres); de oude app in OLD_APP_DIR (standaard /opt/apps/aquatech) met COMPOSE_FILE in .env;
#            minstens HUB_MIN_FREE_MB (standaard 1200) beschikbaar geheugen nadat de proefomgeving is gestopt.
# Idempotent: ja; opnieuw draaien zet rollen, rechten, sleutel en COMPOSE_FILE opnieuw goed en werkt de images bij.
# Na 0013 (servertaak 034, Melding: TAK-0201) is de oude app weg en weigert deze taak, ook --terugval.
# Na afloop (geen servercommando): de public hostname van de productie in Cloudflare naar http://hub-web:8080.
set -euo pipefail
source "$(dirname "$0")/lib.sh"

use_stack "${1:-}"
[ "$STACK" = hub-prod ] || die "deze taak is alleen voor hub-prod"
MODE="${2:-}"
[[ -z "$MODE" || "$MODE" == --terugval ]] || die "onbekende optie: $MODE (alleen --terugval)"
[ "$(id -u)" = 0 ] || die "draai als root"
require_cmd docker flock openssl sha256sum

OLD_APP_DIR="${OLD_APP_DIR:-/opt/apps/aquatech}"
PROD_DB_CONTAINER="${PROD_DB_CONTAINER:-aquatech-postgres}"
LEGACY_MASTER_KEY_SOURCE="${LEGACY_MASTER_KEY_SOURCE:-$OLD_APP_DIR/secrets/master-key}"
HUB_MIN_FREE_MB="${HUB_MIN_FREE_MB:-1200}"
SHOP_OVERRIDE=compose.shop-api.yml

[ -f "$STACK_DIR/.env" ] || die "$STACK_DIR/.env ontbreekt; draai eerst 0001 (servertaak 027 doet dat)"
[ "$(env_get DB_MODE "$STACK_DIR/.env")" = bestaand ] || die "DB_MODE in $STACK_DIR/.env moet bestaand zijn"
[ -f "$OLD_APP_DIR/.env" ] || die "oude app niet gevonden in $OLD_APP_DIR"
# Servertaak 0013 (034) removed the old app: neither the overstap nor the fallback can run any more.
[ ! -e "$OLD_APP_DIR/.oude-app-verwijderd" ] || die "de oude app is verwijderd (servertaak 034); overstap en terugval kunnen niet meer"

# COMPOSE_FILE of the old app: read and write one line, rights and owner of .env stay as they are.
old_compose_files() { sed -n 's/^COMPOSE_FILE=//p' "$OLD_APP_DIR/.env" | tail -n1; }
set_old_compose_files() { # <value>
  local tmp
  tmp="$(mktemp "$OLD_APP_DIR/.env.XXXXXX")"
  { grep -v '^COMPOSE_FILE=' "$OLD_APP_DIR/.env" || true; echo "COMPOSE_FILE=$1"; } >"$tmp"
  chmod --reference="$OLD_APP_DIR/.env" "$tmp"; chown --reference="$OLD_APP_DIR/.env" "$tmp"
  mv -f "$tmp" "$OLD_APP_DIR/.env"
}
restart_old_app() { ( cd "$OLD_APP_DIR" && docker compose up -d aquatech >/dev/null ); }

exec 9>"$STACK_DIR/.update.lock"
flock -w 600 9 || die "andere update loopt al"

if [ "$MODE" = --terugval ]; then
  files="$(old_compose_files)"
  if [[ ":$files:" == *":$SHOP_OVERRIDE:"* ]]; then
    files=":$files:"; files="${files//:$SHOP_OVERRIDE:/:}"; files="${files#:}"; files="${files%:}"
    set_old_compose_files "$files"
    restart_old_app
    log "oude webshop leest weer uit de eigen database"
  fi
  # The update timer would start the stack again on the next new image.
  # 0006 (task 028) adds a request watcher that can also start an update; stop both.
  systemctl disable --now hub-prod-bijwerken.timer hub-prod-aanvraag.path >/dev/null 2>&1 || true
  # Images may be unknown when 0002 never ran; stopping needs no image.
  APP_IMAGE=placeholder.invalid/app WEB_IMAGE=placeholder.invalid/web compose stop || true
  log "nieuwe stack gestopt; zet de public hostname in Cloudflare terug naar http://aquatech:3300"
  exit 0
fi

[[ "$(old_compose_files)" == *compose.yml* ]] || die "COMPOSE_FILE ontbreekt in $OLD_APP_DIR/.env"
docker inspect --format '{{.State.Running}}' "$PROD_DB_CONTAINER" 2>/dev/null | grep -qx true \
  || die "productiedatabase $PROD_DB_CONTAINER draait niet"
[ -s "$LEGACY_MASTER_KEY_SOURCE" ] || die "hoofdsleutel van de oude app niet gevonden ($LEGACY_MASTER_KEY_SOURCE)"
require_disk

put_secret() { # <file> <content on stdin>: 0444, written atomically
  ( umask 077; cat >"$1.new" ); chmod 0444 "$1.new"; mv -f "$1.new" "$1"
}
put_secret "$STACK_DIR/secrets/legacy_master_key" <"$LEGACY_MASTER_KEY_SOURCE"
touch "$STACK_DIR/images.env"

# 1. Back-up first (also of schema hub, with the version of pg-backup.sh from this commit). No back-up = no overstap.
install -m 0755 "$REPO_DIR/deploy/apps01/localdb/pg-backup.sh" "$OLD_APP_DIR/pg-backup.sh"
log "versleutelde back-up van de database"
APP_DIR="$OLD_APP_DIR" PG_CONTAINER="$PROD_DB_CONTAINER" bash "$OLD_APP_DIR/pg-backup.sh" \
  || die "back-up mislukt; er is niets veranderd"

# 2. The test stack makes room: production and the new stack together need the memory.
if [ -n "$(docker ps -q --filter label=com.docker.compose.project=hub-proef)" ]; then
  log "proefomgeving stoppen (geheugen); de knop Proefomgeving verversen start hem weer"
  docker ps -q --filter label=com.docker.compose.project=hub-proef | xargs -r docker stop >/dev/null
fi
free_mb="$(awk '/^MemAvailable:/ { print int($2 / 1024) }' "${MEMINFO:-/proc/meminfo}")"
[ "${free_mb:-0}" -ge "$HUB_MIN_FREE_MB" ] \
  || die "te weinig geheugen vrij (${free_mb} MB, nodig ${HUB_MIN_FREE_MB} MB); er is niets veranderd behalve de back-up"

# 3. Roles and schema on the existing server (10-roles.sh, idempotent, leaves the old schema and its grants alone).
#    Passwords go in as files in a private temporary directory inside the database container, removed afterwards.
db="$(env_get DB_DATABASE "$STACK_DIR/.env")"; schema="$(env_get DB_SCHEMA "$STACK_DIR/.env")"
inside="/tmp/hub-rollen-$$"
docker exec "$PROD_DB_CONTAINER" sh -c "umask 077 && mkdir -p '$inside'"
trap 'docker exec "$PROD_DB_CONTAINER" rm -rf "$inside" >/dev/null 2>&1 || true' EXIT
docker exec -i "$PROD_DB_CONTAINER" sh -c "cat >'$inside/migrate'" <"$STACK_DIR/secrets/db_migrate_password"
docker exec -i "$PROD_DB_CONTAINER" sh -c "cat >'$inside/app'" <"$STACK_DIR/secrets/db_app_password"
docker exec -i "$PROD_DB_CONTAINER" sh -c "cat >'$inside/10-roles.sh'" <"$REPO_DIR/ops/docker/db/10-roles.sh"
log "rollen app_migrate en app, schema $schema"
docker exec -e APP_DB_NAME="$db" -e APP_DB_SCHEMA="$schema" -e POSTGRES_USER=postgres \
  -e APP_MIGRATE_PASSWORD_FILE="$inside/migrate" -e APP_DB_PASSWORD_FILE="$inside/app" \
  "$PROD_DB_CONTAINER" sh "$inside/10-roles.sh" || die "rollen of schema aanmaken mislukt"
docker exec "$PROD_DB_CONTAINER" rm -rf "$inside"

# The takeover reads the old schema as app_migrate. Its row security only has policies for the old app's roles, so
# without BYPASSRLS app_migrate would read zero rows (docs/omzetting/cutover.md). Read only: no other right.
prod_psql() { docker exec -i "$PROD_DB_CONTAINER" psql -X -q -v ON_ERROR_STOP=1 -U postgres -d "$db" "$@"; }
prod_psql <<'SQL'
ALTER ROLE app_migrate BYPASSRLS;
GRANT USAGE ON SCHEMA aquatech TO app_migrate;
GRANT SELECT ON ALL TABLES IN SCHEMA aquatech TO app_migrate;
SQL

# 4. Images, migrations and the takeover (entrypoint migrate), health check, rollback of images on failure.
log "nieuwste images starten (migraties en overname)"
HUB_UPDATE_LOCKED=1 bash "$(dirname "$0")/0002-stack-bijwerken.sh" "$STACK" --force

# 5. Shop key for the old webshop (ADR 0061): the new app only stores the SHA-256.
key_file="$OLD_APP_DIR/secrets/shop-api-key"
[ -s "$key_file" ] || printf 'shp_%s' "$(openssl rand -hex 32)" | put_secret "$key_file"
token="$(cat "$key_file")"
hash="$(printf '%s' "$token" | sha256sum | cut -d' ' -f1)"
prod_psql -v hash="$hash" -v hint="${token: -4}" -v schema="$schema" <<'SQL'
INSERT INTO :"schema".shop_clients (id, tenant_id, name, token_hash, token_hint, created_at, updated_at)
SELECT gen_random_uuid(), (SELECT id FROM :"schema".tenants ORDER BY created_at LIMIT 1), 'Webshop', :'hash', :'hint', now(), now()
WHERE NOT EXISTS (SELECT 1 FROM :"schema".shop_clients WHERE token_hash = :'hash');
SQL

# 6. The old webshop reads from the new API (override in COMPOSE_FILE, like servertaak 021).
install -m 0644 "$REPO_DIR/deploy/apps01/$SHOP_OVERRIDE" "$OLD_APP_DIR/$SHOP_OVERRIDE"
files="$(old_compose_files)"
[[ ":$files:" == *":$SHOP_OVERRIDE:"* ]] || set_old_compose_files "$files:$SHOP_OVERRIDE"
restart_old_app
log "oude webshop leest uit de nieuwe API"

# 7. New images roll out by themselves, like the old app's update timer: 0002 every quarter of an hour (rolls back on a
#    failed start). --terugval switches it off again.
units="${SYSTEMD_DIR:-/etc/systemd/system}"
cat >"$units/hub-prod-bijwerken.service" <<UNIT
[Unit]
Description=AquaTech nieuwe app: nieuwste images (servertaak 0002)
[Service]
Type=oneshot
ExecStart=/usr/bin/env bash $REPO_DIR/ops/servertaken/0002-stack-bijwerken.sh hub-prod
TimeoutStartSec=900
UNIT
cat >"$units/hub-prod-bijwerken.timer" <<UNIT
[Unit]
Description=AquaTech nieuwe app elk kwartier bijwerken
[Timer]
OnCalendar=*:11/15
Persistent=true
[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now hub-prod-bijwerken.timer
log "hub-prod-bijwerken.timer staat aan (elk kwartier nieuwe images)"

log "klaar. Laatste stap (Cloudflare, geen servercommando): public hostname $(env_get APP_DOMAIN "$STACK_DIR/.env") naar http://hub-web:8080"
log "terugval: 0004-overstap.sh hub-prod --terugval en de hostname terug naar http://aquatech:3300"
