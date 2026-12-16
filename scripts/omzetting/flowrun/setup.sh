#!/usr/bin/env bash
# Sandbox for the flow run: one PostgreSQL database with the old app (schema aquatech) and the new app (schema hub)
# on the same seeded data. Never points at production. Run from the repo root: bash scripts/omzetting/flowrun/setup.sh
# Steps: PostgreSQL 16 -> old app on :3300 -> seed (first admin, test environment, test data) -> PHP 8.5 + vendor ->
# new app migrate + takeover (*:import-oud, entrypoint order) -> new app on :8000. Idempotent per step; --fresh drops both schemas.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
HERE="$ROOT/scripts/omzetting/flowrun"
export FLOWRUN_WORK="${FLOWRUN_WORK:-/tmp/flowrun}"
DB=parity PW=pw
DATA_DIR="$FLOWRUN_WORK/data"
mkdir -p "$FLOWRUN_WORK" "$DATA_DIR"
psql_db() { PGPASSWORD=$PW psql -h localhost -U postgres "$DB" -Atc "$1"; }

# 1. PostgreSQL (the sandbox image has PG 16; apt-get update before installing build packages).
pg_ctlcluster 16 main start 2>/dev/null || true
su postgres -c "psql -c \"alter user postgres password '$PW'\"" >/dev/null
su postgres -c "createdb $DB" 2>/dev/null || true
if [ "${1:-}" = "--fresh" ]; then
  kill "$(lsof -ti tcp:3300)" "$(lsof -ti tcp:8000)" 2>/dev/null || true
  psql_db "drop schema if exists aquatech cascade; drop schema if exists hub cascade;"
  rm -rf "$DATA_DIR" "$FLOWRUN_WORK"/*.json "$FLOWRUN_WORK"/flows.jsonl; mkdir -p "$DATA_DIR"
fi

# 2. Old app (hub/) on port 3300, test switches off (2FA, captcha, mail verification), multitenancy on for a test environment.
cd "$ROOT/hub/backend"
[ -d node_modules ] || { npm install --ignore-scripts --no-audit --no-fund >/dev/null; git checkout package-lock.json; }
if ! lsof -ti tcp:3300 >/dev/null; then
  DATABASE_URL="postgres://postgres:$PW@localhost:5432/$DB" DATA_DIR="$DATA_DIR" PORT=3300 SETUP_CODE=setup123 \
    ADMIN_TOTP_REQUIRED=0 CAPTCHA_DISABLED=1 MULTITENANCY=1 SHOP_EMAIL_VERIFICATION=0 \
    nohup node src/server.js > "$FLOWRUN_WORK/old.log" 2>&1 &
  until curl -sf http://localhost:3300/api/health >/dev/null; do sleep 1; done
fi
[ -f "$FLOWRUN_WORK/seed.json" ] || node "$HERE/seed-old.mjs" > "$FLOWRUN_WORK/seed.log"

# 3. PHP 8.5 and vendor/ for the new backend.
bash "$ROOT/scripts/php85-installeren.sh"

# 4. New app: .env on the same database (schema hub), legacy master key of the old app, log mailer, sync queue.
cd "$ROOT/backend"
if [ ! -f .env ]; then
  cp .env.example .env
  sed -i "s/^DB_DATABASE=.*/DB_DATABASE=$DB/; s/^DB_USERNAME=.*/DB_USERNAME=postgres/; s/^DB_PASSWORD=.*/DB_PASSWORD=$PW/; s/^DB_SCHEMA=.*/DB_SCHEMA=hub/; s/^APP_DEBUG=.*/APP_DEBUG=false/; s/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/; s/^MAIL_MAILER=.*/MAIL_MAILER=log/" .env
  echo "LEGACY_MASTER_KEY_FILE=$DATA_DIR/master-key" >> .env
  php artisan key:generate --force >/dev/null
fi
psql_db "create schema if not exists hub"
php artisan migrate --force --no-interaction >/dev/null
# Same order as ops/docker/app/entrypoint.sh.
for step in mail instellingen klanten artikelen artikelmedia voorraad inkoop webshop webshop-inhoud facturen visma \
            factuurbetalingen ai-koppeling offertes planner werkorders meldingen; do
  php artisan "$step:import-oud" --auto --no-interaction > "$FLOWRUN_WORK/import-$step.log" 2>&1 || echo "import $step: see $FLOWRUN_WORK/import-$step.log"
done
php artisan import:nieuws --auto --no-interaction >/dev/null 2>&1 || true
php artisan nieuws:versies-bijwerken --no-interaction >/dev/null 2>&1 || true
lsof -ti tcp:8000 >/dev/null || { nohup php artisan serve --port 8000 > "$FLOWRUN_WORK/new.log" 2>&1 & sleep 3; }
echo "Sandbox ready: old http://localhost:3300/app, new http://127.0.0.1:8000, work folder $FLOWRUN_WORK"
