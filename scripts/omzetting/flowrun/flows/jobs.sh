#!/usr/bin/env bash
# F7: runs every scheduled job of the new app once (schedule:test per name) and reports errors in the Laravel log.
set -uo pipefail
cd "$(dirname "$0")/../../../../backend"
: > storage/logs/laravel.log
php artisan schedule:list --no-ansi | sed -E 's/^ *[^ ]+ +[^ ]+ +[^ ]+ +[^ ]+ +[^ ]+ +//; s/ \.+.*$//; s/ +Next Due.*$//; s/^php artisan //' | while read -r name; do
  [ -z "$name" ] && continue
  if php artisan schedule:test --name="$name" --no-ansi > /dev/null 2>&1; then echo "$name => DONE"; else echo "$name => FAIL"; fi
done
echo "ERROR lines in log: $(grep -c ERROR storage/logs/laravel.log)"
