#!/usr/bin/env bash
# SessionStart for the new stack (backend/, frontend/); runs next to the existing SessionStart hooks.
#  1. PostgreSQL test database (app_test, role app) on 127.0.0.1:5432, as backend/phpunit.xml expects
#  2. frontend dependencies (npm ci) and backend dependencies (composer install) when missing
#  3. one line when the local PHP is older than the project asks for
# Every step is best effort: a failure is reported in one line, never fatal, so the session always starts.
# Does not touch TEST_DATABASE_URL (that one belongs to hub/) and does not enable .githooks/.
set -uo pipefail

[ "${GITHUB_ACTIONS:-}" = "true" ] && exit 0
[ "${AQUATECH_HOOKS_OFF:-}" = "1" ] && exit 0

ROOT="${CLAUDE_PROJECT_DIR:-$(git rev-parse --show-toplevel 2>/dev/null || pwd)}"
cd "$ROOT" || exit 0
[ -d backend ] || [ -d frontend ] || exit 0

DB_USER=app DB_PASS=app DB_NAME=app_test DB_HOST=127.0.0.1 DB_PORT=5432
note() { printf '[nieuwe stack] %s\n' "$*"; }
limited() { if command -v timeout >/dev/null 2>&1; then timeout "$@"; else shift; "$@"; fi; }

# 1. PostgreSQL
pg_up() { pg_isready -q -h "$DB_HOST" -p "$DB_PORT" 2>/dev/null; }
if ! pg_up && command -v pg_lsclusters >/dev/null 2>&1; then
  read -r ver cluster _ < <(pg_lsclusters --no-header 2>/dev/null | head -n1)
  if [ -n "${ver:-}" ]; then limited 30 pg_ctlcluster "$ver" "$cluster" start >/dev/null 2>&1; fi
fi
if pg_up; then
  if [ "$(id -u)" = 0 ] && command -v runuser >/dev/null 2>&1; then
    as_pg() { limited 20 runuser -u postgres -- psql -v ON_ERROR_STOP=1 -qtAc "$1" 2>/dev/null; }
    [ "$(as_pg "SELECT 1 FROM pg_roles WHERE rolname='$DB_USER'")" = 1 ] ||
      as_pg "CREATE ROLE $DB_USER LOGIN PASSWORD '$DB_PASS'"
    [ "$(as_pg "SELECT 1 FROM pg_database WHERE datname='$DB_NAME'")" = 1 ] ||
      as_pg "CREATE DATABASE $DB_NAME OWNER $DB_USER"
  fi
  if PGPASSWORD="$DB_PASS" PGCONNECT_TIMEOUT=5 psql -h "$DB_HOST" -p "$DB_PORT" -U "$DB_USER" -d "$DB_NAME" -qtAc 'SELECT 1' >/dev/null 2>&1; then
    note "PostgreSQL: $DB_NAME (rol $DB_USER) op $DB_HOST:$DB_PORT"
  else
    note "PostgreSQL draait, maar $DB_NAME (rol $DB_USER) is niet bereikbaar; backend-tests falen tot die bestaat."
  fi
else
  note "PostgreSQL niet bereikbaar op $DB_HOST:$DB_PORT; backend-tests falen tot er een database draait."
fi

# 1b. PHP 8.5 (the backend asks for it; Ubuntu 24.04 has 8.3). From the archives in the project files this takes
# well under a minute; without them it would take 10+ minutes, so then only a hint (scripts/php85-installeren.sh).
if [ -f backend/composer.json ] && [ -x scripts/php85-installeren.sh ] && [ "$(id -u)" = 0 ] &&
  ! php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' 2>/dev/null; then
  if compgen -G "/mnt/project-files/tools/php-8.5.*-linux-$(uname -m).tar.gz" >/dev/null &&
    compgen -G "/mnt/project-files/tools/vendor-$(sha1sum backend/composer.lock | cut -c1-12).tar.gz.part-*" >/dev/null; then
    if limited 300 bash scripts/php85-installeren.sh >/dev/null 2>&1; then
      hash -r
      note "PHP 8.5 + vendor/ klaar: php artisan test en PHPStan draaien lokaal"
    else
      note "PHP 8.5 installeren mislukt; draai bash scripts/php85-installeren.sh"
    fi
  else
    note "PHP 8.5 ontbreekt; bash scripts/php85-installeren.sh installeert het (eerste keer ~15 min, daarna uit archief)"
  fi
fi

# 1c. Enable the pre-push hook (Pint + PHPStan + ESLint on changed files): style and type errors were the most common
# reason CI failed, and they are caught here in seconds. A clone that already sets hooksPath keeps its own value.
if [ -d .githooks ] && [ -z "$(git config --get core.hooksPath 2>/dev/null)" ]; then
  git config core.hooksPath .githooks 2>/dev/null && note "pre-push hook aan (lint + PHPStan op gewijzigde bestanden)"
fi

# 2. dependencies
if [ -f frontend/package-lock.json ] && [ ! -f frontend/node_modules/.package-lock.json ]; then
  # Older npm versions can fail on a lockfile written by npm 11; fall back to npx npm@11.
  npm_cmd=(npm)
  [ "$(npm --version 2>/dev/null | cut -d. -f1)" -ge 11 ] 2>/dev/null || npm_cmd=(npx --yes npm@11)
  if (cd frontend && limited 600 "${npm_cmd[@]}" ci --no-audit --no-fund --loglevel=error >/dev/null 2>&1); then
    note "frontend: npm ci klaar"
  else
    note "frontend: npm ci mislukt; draai het handmatig (cd frontend && npm ci)."
  fi
fi
if [ -f backend/composer.lock ] && [ ! -f backend/vendor/autoload.php ]; then
  if ! command -v composer >/dev/null 2>&1; then
    note "backend: composer ontbreekt; vendor/ is niet geïnstalleerd."
  elif (cd backend && limited 600 composer install --no-interaction --no-progress --quiet >/dev/null 2>&1); then
    note "backend: composer install klaar"
  else
    note "backend: composer install mislukt; draai het handmatig (cd backend && composer install)."
  fi
fi

# 3. PHP version
if [ -f backend/composer.json ]; then
  wanted="$(grep -m1 -oE '"php"[[:space:]]*:[[:space:]]*"[^"]*"' backend/composer.json | grep -oE '[0-9]+\.[0-9]+' | head -n1)"
  if ! command -v php >/dev/null 2>&1; then
    note "PHP ontbreekt; het project vraagt PHP ${wanted:-?}. Backend-tests draaien alleen in CI."
  else
    have="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null)"
    if [ -n "$wanted" ] && [ -n "$have" ] && [ "$(printf '%s\n%s\n' "$wanted" "$have" | sort -V | head -n1)" != "$wanted" ]; then
      note "lokaal draait PHP $have, het project vraagt PHP $wanted: tests kunnen lokaal afwijken, CI is leidend."
    fi
  fi
fi
exit 0
