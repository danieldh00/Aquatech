#!/usr/bin/env bash
# Guards the backup download location in the web container's nginx.conf (Melding: TAK-0345): a base backup is hundreds of
# MB and must be streamed, not spooled to /tmp/fastcgi (tmpfs in the container's memory limit).
# Run: bash ops/servertaken/tests/web-back-up-download.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
CONF="$HERE/../../docker/web/nginx.conf"
block="$(awk '/location \^~ \/api\/backups\/files\/ \{/{f=1} f{print} f&&/^        \}/{exit}' "$CONF")"
fail() { echo "FAIL: $1"; exit 1; }
[ -n "$block" ] || fail "no 'location ^~ /api/backups/files/' block in nginx.conf"
grep -q 'include /etc/nginx/laravel.conf;' <<<"$block" || fail "block does not hand over to Laravel"
grep -q 'fastcgi_buffering off;' <<<"$block" || fail "fastcgi_buffering is not off"
timeout="$(sed -n 's/.*fastcgi_read_timeout \([0-9]*\)s;.*/\1/p' <<<"$block")"
[ "${timeout:-0}" -ge 300 ] || fail "fastcgi_read_timeout below 300s"
echo "ok web-back-up-download"
