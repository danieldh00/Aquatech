#!/bin/sh
# Entrypoint of the API image. First argument picks the role:
#   app        PHP-FPM (default)
#   queue      queue workers (database queue: normal and long work)
#   scheduler  Laravel scheduler
#   ssr        Inertia SSR server of the shop pages (Node, ADR 0154); needs no database or Laravel caches
#   migrate    run migrations once, take the old app's settings over (first start) and exit (migration role, see ops/docker/db/)
#   <other>    executed as-is (e.g. `php artisan about`)
# Secrets can be passed as files: <NAME>_FILE=/run/secrets/... sets <NAME> from that file.
set -eu

for var in APP_KEY DB_PASSWORD MAIL_PASSWORD GRAPH_CLIENT_SECRET; do
  file_var="${var}_FILE"
  eval "file=\${$file_var:-}"
  if [ -n "$file" ]; then
    [ -r "$file" ] || { echo "entrypoint: $file_var=$file is not readable" >&2; exit 1; }
    export "$var=$(cat "$file")"
  fi
done

if [ "${1:-app}" = migrate ] && [ -n "${DB_MIGRATE_USERNAME:-}" ]; then
  export DB_USERNAME="$DB_MIGRATE_USERNAME"
  if [ -n "${DB_MIGRATE_PASSWORD_FILE:-}" ]; then
    [ -r "$DB_MIGRATE_PASSWORD_FILE" ] || { echo "entrypoint: DB_MIGRATE_PASSWORD_FILE=$DB_MIGRATE_PASSWORD_FILE is not readable" >&2; exit 1; }
    DB_PASSWORD="$(cat "$DB_MIGRATE_PASSWORD_FILE")"
    export DB_PASSWORD
  fi
fi

if [ "${1:-app}" = ssr ]; then
  exec node /var/www/html/resources/shop-ssr/ssr.mjs
fi

# Caches are built at start because they depend on the runtime environment.
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan event:cache --quiet

case "${1:-app}" in
  app) exec php-fpm --nodaemonize ;;
  queue)
    # Two workers (Melding: TAK-0190): `database` for mail and short jobs, `database_long` for long work (Drive copies
    # and checks, AI lookups, Visma rounds), so mail never waits behind an hour-long job. Each worker starts again
    # after --max-time; on a stop signal every worker gets SIGTERM and finishes its current job first.
    # Each worker gets at most 224M PHP memory, so both together stay below the container's 512m (compose.yaml,
    # Melding: TAK-0305): one heavy job then fails on its own instead of the kernel killing the whole container.
    worker() {
      trap 'kill -TERM "$pid" 2>/dev/null; wait "$pid"; exit 0' TERM INT
      while :; do
        php -d memory_limit=224M artisan queue:work "$@" &
        pid=$!
        wait "$pid" || sleep 5
      done
    }
    worker database --sleep=3 --tries=3 --max-time=3600 --memory=128 &
    normal=$!
    worker database_long --sleep=5 --tries=1 --max-time=3600 --memory=128 &
    long=$!
    trap 'kill -TERM "$normal" "$long" 2>/dev/null; wait "$normal" "$long"; exit 0' TERM INT
    wait
    ;;
  scheduler) exec php artisan schedule:work ;;
  migrate)
    # Laravel lives in its own schema next to the old app's schema. Refuse to migrate anywhere else:
    # a migration that lands in `public` or in the old app's schema must never happen silently.
    want="${DB_SCHEMA:-hub}"
    have="$(php -r '$c = require "bootstrap/cache/config.php"; $p = $c["database"]["connections"]["pgsql"]["search_path"] ?? ""; echo is_array($p) ? implode(",", $p) : $p;')"
    [ "$have" = "$want" ] || { echo "entrypoint: search_path is '$have', expected '$want' (config/database.php must read DB_SCHEMA)" >&2; exit 1; }
    php artisan migrate --force --no-interaction
    # The version log of Nieuws, straight from the release notes in the image; the scheduler keeps it up to date after this.
    php artisan nieuws:versies-bijwerken --no-interaction || true
    exit 0 ;;
  *) exec "$@" ;;
esac
