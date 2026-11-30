#!/usr/bin/env bash
# Richt de aparte databaserol voor de draaiende app in (aanvalsanalyse 1.50.4, AV-11; servertaak 021, via servertaken.sh):
# rol aquatech_runtime (alleen lezen en schrijven, lid van aquatech_app, CONNECT en CREATE op de database), een eigen
# wachtwoord in secrets/database-url-runtime, CREATEROLE van de eigenaar af, compose.runtime-role.yml in COMPOSE_FILE en de
# app opnieuw. Is de app daarna niet healthy of verbindt hij niet als aquatech_runtime, dan gaat alles terug zoals het was.
# Draait als root op apps01. Veilig herhaalbaar (een nieuw wachtwoord per keer). Alleen voor de test te wijzigen: APP_DIR,
# OVERRIDE_SOURCE (het nieuwe compose-bestand), PG_CONTAINER, HEALTH_TRIES.
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/apps/aquatech}"
OVERRIDE_SOURCE="${OVERRIDE_SOURCE:?OVERRIDE_SOURCE ontbreekt (pad naar compose.runtime-role.yml)}"
PG_CONTAINER="${PG_CONTAINER:-aquatech-postgres}"
HEALTH_TRIES="${HEALTH_TRIES:-60}"
OVERRIDE="compose.runtime-role.yml"
ROLE="aquatech_runtime"

log() { echo "[runtimerol] $*"; }
fail() { echo "FOUT: $*" >&2; exit 1; }

[[ "$(id -u)" -eq 0 ]] || fail "dit script moet als root draaien."
cd "$APP_DIR" || fail "$APP_DIR bestaat niet."
[[ -f .env ]] || fail ".env ontbreekt in $APP_DIR."
compose_value="$(sed -n 's/^COMPOSE_FILE=//p' .env | tail -n1)"
[[ "$compose_value" == *compose.localdb.yml* ]] || fail "de app draait niet op de eigen PostgreSQL (COMPOSE_FILE zonder compose.localdb.yml); eerst db-local.sh migrate."
[[ -s secrets/database-url-local ]] || fail "secrets/database-url-local (de eigenaar) ontbreekt."
docker inspect -f '{{.State.Running}}' "$PG_CONTAINER" 2>/dev/null | grep -qx true || fail "de container $PG_CONTAINER draait niet."

# Zet COMPOSE_FILE in .env (rechten en eigenaar blijven gelijk).
set_compose_file() {
  local tmp
  tmp="$(mktemp "$APP_DIR/.env.XXXXXX")"
  { grep -v '^COMPOSE_FILE=' .env || true; echo "COMPOSE_FILE=$1"; } > "$tmp"
  chmod --reference=.env "$tmp"; chown --reference=.env "$tmp"
  mv -f "$tmp" .env
}

# Wacht tot de container aquatech healthy is.
wait_healthy() {
  local status=""
  for _ in $(seq 1 "$HEALTH_TRIES"); do
    status="$(docker inspect -f '{{.State.Health.Status}}' aquatech 2>/dev/null || true)"
    [[ "$status" == "healthy" ]] && return 0
    sleep 3
  done
  return 1
}

# Voert SQL uit als superuser in de databasecontainer (SQL via stdin, dus geen wachtwoord in een argument of log).
psql_admin() { docker exec -i -e PGOPTIONS="-c client_min_messages=warning" "$PG_CONTAINER" psql -X -q -A -t -v ON_ERROR_STOP=1 -U postgres -d aquatech; }

log "Rol $ROLE inrichten"
password="$(openssl rand -hex 32)"
psql_admin >/dev/null <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '$ROLE') THEN CREATE ROLE $ROLE LOGIN; END IF;
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'aquatech_app') THEN CREATE ROLE aquatech_app NOLOGIN NOBYPASSRLS; END IF;
END \$\$;
ALTER ROLE $ROLE LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS NOINHERIT PASSWORD '$password';
GRANT aquatech_app TO $ROLE;
GRANT CONNECT, CREATE ON DATABASE aquatech TO $ROLE;
SQL
( umask 077; printf 'postgresql://%s:%s@postgres:5432/aquatech?sslmode=disable' "$ROLE" "$password" > secrets/database-url-runtime.tmp )
unset password
mv -f secrets/database-url-runtime.tmp secrets/database-url-runtime
chown 1000:1000 secrets/database-url-runtime; chmod 400 secrets/database-url-runtime

install -m 644 "$OVERRIDE_SOURCE" "$OVERRIDE"
old_value="$compose_value"
new_value="$old_value"
[[ "$new_value" == *"$OVERRIDE"* ]] || new_value="$old_value:$OVERRIDE"
set_compose_file "$new_value"

# Terug naar de vorige opstelling (eigenaar als DATABASE_URL) als de app niet goed start.
rollback() {
  log "Terugdraaien: $OVERRIDE uit COMPOSE_FILE"
  set_compose_file "${old_value//:$OVERRIDE/}"
  docker compose up -d --force-recreate aquatech >/dev/null 2>&1 || true
  wait_healthy || log "Let op: ook na terugdraaien is de app niet healthy; zie docker compose logs --tail 60 aquatech"
  fail "$1"
}

log "App opnieuw starten met de runtimerol"
# --force-recreate: docker compose ziet een ander geheimenbestand niet als wijziging.
docker compose up -d --force-recreate aquatech >/dev/null || rollback "docker compose up mislukte."
wait_healthy || rollback "de app werd niet healthy met de runtimerol; zie docker compose logs --tail 60 aquatech."
connected="$(psql_admin <<<"SELECT count(*) FROM pg_stat_activity WHERE datname = 'aquatech' AND usename = '$ROLE';")"
[[ "${connected:-0}" -gt 0 ]] || rollback "de app verbindt niet als $ROLE."

# Pas nu de eigenaar beperken: CREATEROLE is niet meer nodig (aquatech_app bestaat en de runtimerol is ingericht).
psql_admin >/dev/null <<<"ALTER ROLE aquatech NOCREATEROLE;"
log "Klaar: de app draait als $ROLE (alleen lezen en schrijven); de eigenaar migreert alleen bij de start en kan geen rollen meer maken."
