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
    worker() {
      trap 'kill -TERM "$pid" 2>/dev/null; wait "$pid"; exit 0' TERM INT
      while :; do
        php artisan queue:work "$@" &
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
    # First start after the switch-over: take what the old app had over by itself, without commands on the server
    # (ADR 0047). Runs once, only while nothing is set here, and never stops the start.
    # Order matters (docs/omzetting/cutover.md, App\Domains\Status\Takeover): mail, customers, articles and suppliers,
    # then stock and purchasing, then the orders. Every step is idempotent and remembers its outcome, so a restart
    # in the middle only does what is still open.
    php artisan mail:import-oud --auto --no-interaction || true
    php artisan instellingen:import-oud --auto --no-interaction || true
    php artisan klanten:import-oud --auto --no-interaction || true
    php artisan artikelen:import-oud --auto --no-interaction || true
    # Pictures and PDFs of the articles (ADR 0146): after the articles; they wait on LEGACY_MASTER_KEY_FILE.
    php artisan artikelmedia:import-oud --auto --no-interaction || true
    # Stock and purchasing wait until the articles and suppliers are here and come before the orders of the webshop
    # (ADR 0036, 0037).
    php artisan voorraad:import-oud --auto --no-interaction || true
    php artisan inkoop:import-oud --auto --no-interaction || true
    # Stock counts with lines and entries (TAK-0098): after the stock, so the movements of the closed counts are here.
    php artisan tellingen:import-oud --auto --no-interaction || true
    # The orders of the old webshop come last: they link to the customers and articles (ADR 0049).
    php artisan webshop:import-oud --auto --no-interaction || true
    # Blocks, menu tree, pages and pictures of the shop (ADR 0138); the pictures wait on LEGACY_MASTER_KEY_FILE.
    php artisan webshop-inhoud:import-oud --auto --no-interaction || true
    # Invoices wait until the customers are here (ADR 0050); the orders of the webshop come before them when they land.
    php artisan facturen:import-oud --auto --no-interaction || true
    # Visma after the invoices: which invoices already are in Visma (ADR 0051), so none goes there twice.
    php artisan visma:import-oud --auto --no-interaction || true
    # Online invoice payments, sent payment reminders and their settings (ADR 0053): after the invoices and the settings.
    php artisan factuurbetalingen:import-oud --auto --no-interaction || true
    # Connected AI apps (ADR 0065): matched to their user on e-mail; one whose user is not here yet comes at a later start.
    php artisan ai-koppeling:import-oud --auto --no-interaction || true
    # Quotes after the invoices (ADR 0070): ids, answers and the links the customers already have stay the same.
    php artisan offertes:import-oud --auto --no-interaction || true
    # Plans after the customers (owner by id) and the staff (owner by e-mail); a plan whose owner is not here yet waits (ADR 0075).
    php artisan planner:import-oud --auto --no-interaction || true
    # Werkorders en uren na klanten en voorraad (ADR 0080).
    php artisan werkorders:import-oud --auto --no-interaction || true
    # Meldingen van klanten met foto's (ADR 0100): na de werkorders; foto's wachten op LEGACY_MASTER_KEY_FILE.
    php artisan meldingen:import-oud --auto --no-interaction || true
    # Nieuwsberichten and the visits ("gezien") after the staff accounts: authors and readers are matched on e-mail address.
    php artisan import:nieuws --auto --no-interaction || true
    # Plan timeline, AI usage and audit log (TAK-0098): after the staff accounts and the plans; rows keep their id.
    php artisan historie:import-oud --auto --no-interaction || true
    # The version log of Nieuws, straight from the release notes in the image; the scheduler keeps it up to date after this.
    php artisan nieuws:versies-bijwerken --no-interaction || true
    exit 0 ;;
  *) exec "$@" ;;
esac
