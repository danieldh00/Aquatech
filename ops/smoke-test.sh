#!/usr/bin/env bash
# Smoke test of the new stack (CI, or locally): starts compose.yaml + compose.db.yaml with throwaway
# secrets and a fake old app (compose.smoke.yaml) and checks:
#   - the chain web (nginx) -> app (PHP-FPM) -> db: /up and /api/status
#   - the strangler bridge: SPA screen paths give the SPA, everything else reaches the old-app upstream untouched
#   - security headers and noindex on SPA answers, cache headers per kind of file
#   - the database roles and Laravel's own schema
# Usage: ops/smoke-test.sh <app-image> <web-image>
set -euo pipefail

[ $# -eq 2 ] || { echo "gebruik: ops/smoke-test.sh <app-image> <web-image>" >&2; exit 2; }
APP_IMAGE="$1" WEB_IMAGE="$2"
OPS="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"
export STACK_NAME="hub-smoke-$$" APP_IMAGE WEB_IMAGE SECRETS_DIR="$WORK/secrets"
export APP_URL=http://localhost APP_DOMAIN=localhost DB_DATABASE=aquatech DB_SCHEMA=hub

mkdir -m 700 "$SECRETS_DIR"
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" >"$SECRETS_DIR/app_key"
for s in db_superuser_password db_migrate_password db_app_password graph_client_secret; do
  head -c 24 /dev/urandom | base64 | tr -d '/+=' >"$SECRETS_DIR/$s"
done
chmod 444 "$SECRETS_DIR"/*

compose() { docker compose -f "$OPS/compose.yaml" -f "$OPS/compose.db.yaml" -f "$OPS/compose.smoke.yaml" "$@"; }
cleanup() {
  status=$?
  if [ $status -ne 0 ]; then compose logs --no-color --tail=80 || true; fi
  compose down -v --remove-orphans >/dev/null 2>&1 || true
  rm -rf "$WORK"
  exit $status
}
trap cleanup EXIT

fail() { echo "SMOKE FAIL: $*" >&2; exit 1; }
ok() { echo "ok - $*"; }

compose up -d --wait --wait-timeout 180
ok "stack is up and healthy (migrate done, app, queue, scheduler, web)"

# get <path> [wget options]: response headers and body in one text (headers first).
get() { local path="$1"; shift; compose exec -T web wget -S -qO- "$@" "http://127.0.0.1:8080$path" 2>&1; }
# Capture first, then grep: `get | grep -q` can fail under pipefail when grep exits early (SIGPIPE).
has() { grep -qi -- "$2" <<<"$1"; }

out="$(get /up)" || fail "/up"
ok "/up through nginx and PHP-FPM"
out="$(get /api/status)" || fail "/api/status"
has "$out" '"status":"ok"' || fail "/api/status body: $out"
has "$out" 'x-robots-tag: noindex' || fail "noindex missing on the API"
ok "/api/status from Laravel, with noindex"

CSP="content-security-policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'"
for path in /app/inloggen /app/inloggen/ /app/beveiliging /app/beveiliging/tweestaps '/app/inloggen?terug=%2Fapp%2F' \
  /app/nieuws /app/klanten '/app/klanten/?id=1' /app/klanten/0193a1c2-7d4e-7f00-8a00-000000000001 /app/debiteuren /app/facturen /app/facturen/instellingen /app/beheer/koppelingen/visma \
  /app/artikelen/overzicht /app/artikelen/artikel/0193a1c2-7d4e-7f00-8a00-000000000001 /app/artikelen/indeling /app/artikelen/prijsfactor /app/artikelen/import-export /app/leveranciers \
  /app/inkooporders /app/inkooporders/nieuw /app/bestelvoorstel \
  /app/beheer/gebruikers /app/beheer/rollen /app/beheer/instellingen /app/beheer/modules /app/beheer/kleuren /app/beheer/documentopmaak /app/koppelen /app/ai-koppeling \
  '/app/wachtwoord-instellen?token=abc&email=a%40example.com'; do
  out="$(get "$path")" || fail "$path"
  has "$out" '<div id="app"' || fail "$path does not give the SPA: $out"
  if has "$out" 'nep-oude-app'; then fail "$path reached the old app"; fi
done
ok "SPA screen paths (spa-routes.conf) give the SPA's index.html, also below the path and with a query"
out="$(get /app/inloggen)"
has "$out" "$CSP" || fail "CSP missing or different on the SPA"
has "$out" 'x-content-type-options: nosniff' || fail "nosniff missing"
has "$out" 'referrer-policy: no-referrer' || fail "Referrer-Policy missing"
has "$out" 'x-robots-tag: noindex' || fail "X-Robots-Tag missing"
has "$out" 'cache-control: no-cache' || fail "index.html must be no-cache"
ok "security headers, noindex and no-cache on index.html"

asset="$(grep -o '/app/spa-assets/[A-Za-z0-9._-]*\.js' <<<"$out" | head -n1)"
[ -n "$asset" ] || fail "no /app/spa-assets/ script in index.html (SPA not built with base /app/?)"
out="$(get "$asset")" || fail "$asset"
has "$out" 'cache-control: public, max-age=31536000, immutable' || fail "hashed asset is not immutable"
has "$out" "$CSP" || fail "CSP missing on an asset"
out="$(get /app/huisstijl.css)" || fail "/app/huisstijl.css"
has "$out" 'cache-control: public, max-age=300' || fail "huisstijl.css must be cached briefly"
out="$(get /app/app-shell.css)" || fail "/app/app-shell.css"
font="$(compose exec -T web sh -c 'ls /srv/app/fonts/*.woff2 | head -n1')"
out="$(get "/app/fonts/${font##*/}" -O /dev/null)" || fail "font ${font##*/}"
has "$out" 'cache-control: public, max-age=2592000' || fail "fonts must be cached long"
if get /app/spa-assets/bestaat-niet.js >/dev/null; then fail "missing asset must be 404, not the old app or the SPA"; fi
ok "hashed assets immutable, css short, fonts long, missing asset is 404"

# Everything else goes to the old app, with Host and X-Forwarded-* kept, and without our headers.
for path in / /app/ '/app/offertes/?id=1' /app/beheer/ /app/inloggenx /app/api/me /api/health /winkelwagen; do
  out="$(get "$path" --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "$path"
  has "$out" "nep-oude-app uri=$path host=hub.example.test proto=https " || fail "$path did not reach the old app unchanged: $out"
  if has "$out" 'content-security-policy'; then fail "$path: old-app answer got our CSP"; fi
  if has "$out" 'x-robots-tag'; then fail "$path: old-app answer got our X-Robots-Tag"; fi
done
ok "unknown paths, the webshop root, /app/api/ and /api/health reach the old app, unchanged and without our headers"

psql_as() { compose exec -T db psql -v ON_ERROR_STOP=1 -qtA -U "$1" -d aquatech -c "$2"; }
[ "$(psql_as postgres "SELECT count(*) FROM pg_roles WHERE rolname IN ('app','app_migrate') AND (rolsuper OR rolcreaterole OR rolcreatedb)")" = 0 ] ||
  fail "app roles have elevated rights"
[ "$(psql_as postgres "SELECT count(*) FROM pg_tables WHERE schemaname = 'hub' AND tablename = 'migrations'")" = 1 ] ||
  fail "migrations did not land in schema hub"
[ "$(psql_as postgres "SELECT count(*) FROM pg_tables WHERE schemaname NOT IN ('hub', 'pg_catalog', 'information_schema')")" = 0 ] ||
  fail "Laravel created tables outside schema hub"
psql_as app 'SELECT count(*) FROM hub.migrations' >/dev/null || fail "app cannot read tables"
# Default privileges must give app DML on tables that app_migrate created (sessions, cache, jobs).
psql_as app "INSERT INTO hub.cache (key, value, expiration) VALUES ('smoke', 'x', 0); UPDATE hub.cache SET value = 'y' WHERE key = 'smoke'; DELETE FROM hub.cache WHERE key = 'smoke'" >/dev/null ||
  fail "app cannot write rows"
if psql_as app 'CREATE TABLE hub.smoke_should_fail (id int)' >/dev/null 2>&1; then fail "app can create tables"; fi
if psql_as app 'DROP TABLE hub.migrations' >/dev/null 2>&1; then fail "app can drop tables"; fi
if psql_as app 'CREATE SCHEMA smoke_should_fail' >/dev/null 2>&1; then fail "app can create schemas"; fi
ok "database: tables only in schema hub, app has DML only, nobody is superuser"

# The role script must be safe to run again (it is reused for an existing server at the cutover).
compose exec -T db sh /docker-entrypoint-initdb.d/10-roles.sh >/dev/null || fail "10-roles.sh is not idempotent"
psql_as app 'SELECT count(*) FROM hub.migrations' >/dev/null || fail "app lost access after a second run of 10-roles.sh"
ok "10-roles.sh can run twice"

echo "SMOKE OK"
