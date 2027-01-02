#!/usr/bin/env bash
# Smoke test of the stack (CI, or locally): starts compose.yaml + compose.db.yaml with throwaway secrets and checks:
#   - the chain web (nginx) -> app (PHP-FPM) -> db: /up and /api/status
#   - routing: every /app/ screen gives the SPA, the old app's API is gone, every shop address is answered by Laravel,
#     and nginx has no upstream other than PHP-FPM (the old app is removed, Melding: TAK-0201)
#   - security headers and noindex on SPA answers, cache headers per kind of file
#   - the edge in front of web (ADR 0155): forwards unchanged, and gives a 503 maintenance page (HTML or JSON) while web is gone
#   - the database roles and Laravel's own schema
#   - an update while visitors keep coming (ADR 0190): switch-test.sh, which runs next to this test with a stack of its own
#   - the way out (ADR 0059): allowlist in egress.conf = aliases of `uitgang` = every host the backend calls,
#     allowed hosts work through `uitgang`, other names and other SNI names do not
# Usage: ops/smoke-test.sh <app-image> <web-image>
set -euo pipefail

[ $# -eq 2 ] || { echo "gebruik: ops/smoke-test.sh <app-image> <web-image>" >&2; exit 2; }
APP_IMAGE="$1" WEB_IMAGE="$2"
OPS="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)" OLD_WEB="hub-smoke-$$-old-web"
export STACK_NAME="hub-smoke-$$" APP_IMAGE WEB_IMAGE SECRETS_DIR="$WORK/secrets"
export APP_URL=http://localhost APP_DOMAIN=localhost DB_DATABASE=aquatech DB_SCHEMA=hub WEBSITE_HOSTS='website.test www.website.test'

mkdir -m 700 "$SECRETS_DIR"
mkdir -p "$WORK/update/status" "$WORK/update/request" "$WORK/backups" "$WORK/wal-spool" "$WORK/edge"   # compose.db.yaml mounts them; Docker would create them root-owned
printf 'base64:%s' "$(head -c 32 /dev/urandom | base64)" >"$SECRETS_DIR/app_key"
for s in db_superuser_password db_migrate_password db_app_password graph_client_secret; do
  head -c 24 /dev/urandom | base64 | tr -d '/+=' >"$SECRETS_DIR/$s"
done
chmod 444 "$SECRETS_DIR"/*

compose() { docker compose -f "$OPS/compose.yaml" -f "$OPS/compose.db.yaml" "$@"; }
cleanup() {
  status=$?
  if [ $status -ne 0 ]; then compose logs --no-color --tail=80 || true; fi
  if [ -n "${SWITCH_PID:-}" ]; then kill "$SWITCH_PID" 2>/dev/null || true; wait "$SWITCH_PID" 2>/dev/null || true; fi
  docker rm -f "$OLD_WEB" >/dev/null 2>&1 || true
  compose down -v --remove-orphans >/dev/null 2>&1 || true
  rm -rf "$WORK"
  exit $status
}
trap cleanup EXIT

fail() { echo "SMOKE FAIL: $*" >&2; exit 1; }
ok() { echo "ok - $*"; }

# The allowlist exists twice (nginx map, network aliases) and must cover every https:// host the backend calls.
ROOT="$(cd "$OPS/.." && pwd)"
map_hosts="$(sed -n '/map \$ssl_preread_server_name/,/}/p' "$OPS/docker/web/egress.conf" | awk '$2 ~ /:443;$/ {print $1}' | sort -u)"
alias_hosts="$(sed -n '/^  uitgang:/,/^  [a-z]/p' "$OPS/compose.yaml" | sed -n '/aliases:/,/egress:/p' | awk '$1 == "-" {print $2}' | sort -u)"
[ -n "$map_hosts" ] || fail "no hosts found in egress.conf"
[ "$map_hosts" = "$alias_hosts" ] || fail "egress.conf and the aliases of uitgang differ: $(diff <(echo "$map_hosts") <(echo "$alias_hosts") | tr '\n' ' ')"
# Hosts in comments, in config defaults that are never used, only shown to people as a link, or only allowed for the
# visitor's browser in a Content-Security-Policy (the reCAPTCHA script and frame of the shop forms, ShopCaptcha;
# Google Analytics, Google Ads and Clarity hosts of the shop pages, ShopPageState), or JSON-LD vocabulary identifiers
# (schema.org in the shop pages' structured data), or links to the privacy policies of Google, Microsoft and Mollie in
# the shop's default privacy and cookie pages (ShopLegalPages, ShopCookieNotice), or the website's own name, its links to the accounts
# of the company, its policy for scripts and the links to the advice of Google, its console and Clarity (App\Domains\Website).
not_called='aquatechservice.nl developers.google.com console.cloud.google.com clarity.microsoft.com www.facebook.com www.linkedin.com static.cloudflareinsights.com wa.me www.instagram.com ad.doubleclick.net googleads.g.doubleclick.net pagead2.googlesyndication.com www.google.nl www.googleadservices.com c.bing.com scripts.clarity.ms developer.mozilla.org docs.github.com policies.google.com privacy.microsoft.com recaptcha.google.com schema.org sqs.us-east-1.amazonaws.com tracking.dpd.de www.general-overnight.com www.googletagmanager.com www.gstatic.com www.mollie.com'
for host in $(grep -rhoE 'https://[a-zA-Z0-9.-]+\.[a-z]{2,}' "$ROOT/backend/app" "$ROOT/backend/config" | sed 's|https://||' | sort -u); do
  case " $not_called " in *" $host "*) continue ;; esac
  grep -qx "$host" <<<"$map_hosts" || fail "backend calls https://$host, which is not in egress.conf + aliases of uitgang"
done
# Called by Laravel itself (the password rule uncompromised()), so the search above does not find it. Without this host every
# leaked password passes unnoticed, because an unreachable check lets a password through (ADR 0013, Melding: TAK-0652).
for list in egress.conf egress.test.conf; do
  grep -qE '^ +api\.pwnedpasswords\.com ' "$OPS/docker/web/$list" || fail "api.pwnedpasswords.com is not in $list: leaked passwords would be accepted"
done
# The address of a phone comes from the browser, so the search above does not find these either (PushDevices, Melding: TAK-0666).
for host in web.push.apple.com fcm.googleapis.com updates.push.services.mozilla.com; do
  grep -qx "$host" <<<"$map_hosts" || fail "$host is not in egress.conf: no push notification would arrive"
done
ok "allowlist: egress.conf and the aliases of uitgang match, and cover every host the backend calls"

# Next to the checks below, because both take minutes and hardly any CPU.
( env -u STACK_NAME -u SECRETS_DIR -u APP_URL -u APP_DOMAIN -u DB_DATABASE -u DB_SCHEMA -u APP_IMAGE -u WEB_IMAGE \
    bash "$OPS/switch-test.sh" "$1" "$2" >"$WORK/switch.log" 2>&1 ) & SWITCH_PID=$!

# A server gets a new image before its server files (compose.yaml), which only follow with a server task. So web must also start with just
# the settings it always had: without the volume and the names of the website (Melding: TAK-0637).
docker run -d --name "$OLD_WEB" --read-only --cap-drop ALL --security-opt no-new-privileges --tmpfs /tmp \
  --tmpfs /etc/nginx/conf.d:uid=101,gid=101 -e APP_UPSTREAM=hub-php-a:9000 "$WEB_IMAGE" >/dev/null
for _ in $(seq 1 20); do old_web="$(docker exec "$OLD_WEB" wget -qO- http://127.0.0.1:8080/app/ 2>/dev/null || true)"; [ -z "$old_web" ] || break; sleep 1; done
grep -q '<div id="app"' <<<"$old_web" || { docker logs "$OLD_WEB" >&2; fail "web does not start with the server files of before the website"; }
ok "web also starts with older server files (no volume for the website)"

compose up -d --wait --wait-timeout 180
ok "stack is up and healthy (migrate done, app, queue, scheduler, ssr, web, hub-edge)"

compose exec -T scheduler sh -c '[ "$UPDATE_STATUS_DIR" = /update/status ] && [ -d /update/status ]' \
  || fail "the scheduler does not see the host status (/update/status), so Bewaking skips the disk and backup checks"
ok "Bewaking (scheduler) reads the host status"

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

# The edge (ADR 0155): the tunnel's origin. It forwards to web unchanged, and while web is gone it answers 503 with a
# maintenance page (never a 502), as JSON for API calls. It must also stay healthy and start without web.
edge_get() { local path="$1"; shift; compose exec -T hub-edge wget -S -qO- "$@" "http://127.0.0.1:8080$path" 2>&1; }
out="$(edge_get /api/status)" || fail "/api/status through the edge"
has "$out" '"status":"ok"' || fail "edge does not forward to web: $out"
has "$out" 'x-robots-tag: noindex' || fail "edge changed or dropped a header of web"
ok "edge forwards to web unchanged"
# busybox wget stops at the status line of a non-200 answer and shows no headers, so the 503 is read raw with nc
# (stdin stays open for a few seconds: busybox nc gives up at the end of its input, before the answer is there).
edge_raw() { # <path> [extra header line]
  compose exec -T hub-edge sh -c "(printf 'GET $1 HTTP/1.0\\r\\nHost: smoke\\r\\n${2:-}\\r\\n'; sleep 7) | nc -w 9 127.0.0.1 8080" 2>&1
}
compose stop web >/dev/null
out="$(edge_raw /app/inloggen)" || true
has "$out" 'HTTP/1.[01] 503' || fail "edge must answer 503 while web is down: $out"
has "$out" 'retry-after: 30' || fail "Retry-After missing on the maintenance page: $out"
has "$out" 'cache-control: no-store' || fail "maintenance page must not be cached"
has "$out" 'x-robots-tag: noindex' || fail "maintenance page must be noindex"
has "$out" 'We zijn zo terug' || fail "maintenance page body missing"
out="$(edge_raw /api/status 'Accept: application/json\r\n')" || true
has "$out" 'HTTP/1.[01] 503' || fail "API call must get a 503 while web is down: $out"
has "$out" '"maintenance":true' || fail "API call must get the JSON maintenance answer: $out"
has "$out" 'content-type: application/json' || fail "JSON maintenance answer must be application/json: $out"
[ "$(compose ps --format '{{.Health}}' hub-edge)" = healthy ] || fail "edge is not healthy while web is down"
compose start web >/dev/null
for _ in $(seq 1 30); do edge_get /api/status >/dev/null 2>&1 && break; sleep 2; done
out="$(edge_get /api/status)" || fail "edge does not recover after web is back"
ok "edge: 503 maintenance page (HTML and JSON, no-store, noindex, Retry-After) while web is down, recovers by itself"

CSP="content-security-policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'"
for path in /app/inloggen /app/inloggen/ /app/beveiliging /app/beveiliging/tweestaps '/app/inloggen?terug=%2Fapp%2F' \
  /app/nieuws /app/klanten '/app/klanten/?id=1' /app/klanten/0193a1c2-7d4e-7f00-8a00-000000000001 /app/debiteuren /app/facturen /app/facturen/instellingen /app/beheer/koppelingen/visma \
  /app/artikelen/overzicht /app/artikelen/artikel/0193a1c2-7d4e-7f00-8a00-000000000001 /app/artikelen/indeling /app/artikelen/prijsfactor /app/artikelen/import-export /app/leveranciers \
  /app/inkooporders /app/inkooporders/nieuw /app/bestelvoorstel \
  /app/beheer/gebruikers /app/beheer/rollen /app/beheer/instellingen /app/beheer/modules /app/beheer/kleuren /app/beheer/documentopmaak /app/koppelen /app/ai-koppeling /app/ai-rapport/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa \
  '/app/wachtwoord-instellen?token=abc&email=a%40example.com' \
  /app/ /app/login /app/werkorders '/app/werkorders/?id=1' /app/planning /app/portaal /app/meldingen /app/klantdossiers /app/orderpick/ontvangen \
  /app/bestellingen /app/retouren /app/zendingen /app/inkoop/vracht /app/profiel /app/eerste-start /app/openbaar/afspraak.html \
  /app/artikelen/samenvoegen /app/beheer/systeem/back-ups /app/beheer/webshop/inhoud /app/beheer/koppelingen/dpd \
  /app/beheer/ /app/hoofdbeheer/ /app/inloggenx /app/bestaat/niet; do
  out="$(get "$path")" || fail "$path"
  has "$out" '<div id="app"' || fail "$path does not give the SPA: $out"
done
out="$(get /app -O /dev/null)" || true
has "$out" 'location: /app/' || fail "/app must redirect to /app/: $out"
for path in /app/api/me /app/api/health /app/api/public/quote; do
  out="$(get "$path" -O /dev/null)" || true
  has "$out" 'HTTP/1.[01] 404' || fail "$path (the old app's API) must be 404: $out"
done
ok "every address under /app/ gives the SPA's index.html (also below a path and with a query), /app redirects, /app/api/ is 404"
out="$(get /app/inloggen)"
has "$out" "$CSP" || fail "CSP missing or different on the SPA"
has "$out" 'x-content-type-options: nosniff' || fail "nosniff missing"
has "$out" 'referrer-policy: same-origin' || fail "Referrer-Policy missing or not same-origin (Sanctum needs the Referer)"
has "$out" 'x-robots-tag: noindex' || fail "X-Robots-Tag missing"
has "$out" 'cache-control: no-cache' || fail "index.html must be no-cache"
ok "security headers, noindex and no-cache on index.html"

# HSTS on every kind of answer (Melding: TAK-0303): the shop, the SPA, the planner, the PWA and Laravel's API answers, only when the
# tunnel reports https. A new location that forgets spa-headers.conf, laravel.conf or planner-headers.conf fails here.
for path in / /app/inloggen /app/beregening/ /pwa/ /api/status; do
  hsts="$(get "$path" --header 'X-Forwarded-Proto: https')" || fail "$path (https)"
  has "$hsts" 'strict-transport-security: max-age=31536000' || fail "$path: Strict-Transport-Security missing over https: $hsts"
  hsts="$(get "$path")" || fail "$path (http)"
  has "$hsts" 'strict-transport-security' && fail "$path: Strict-Transport-Security must not be sent over plain http: $hsts"
done
ok "Strict-Transport-Security on the shop, SPA, planner, PWA and API over https, not over http"

asset="$(grep -o '/app/spa-assets/[A-Za-z0-9._-]*\.js' <<<"$out" | head -n1)"
[ -n "$asset" ] || fail "no /app/spa-assets/ script in index.html (SPA not built with base /app/?)"
out="$(get "$asset")" || fail "$asset"
has "$out" 'cache-control: public, max-age=31536000, immutable' || fail "hashed asset is not immutable"
has "$out" "$CSP" || fail "CSP missing on an asset"
out="$(get /app/huisstijl.css)" || fail "/app/huisstijl.css"
has "$out" 'cache-control: public, max-age=300' || fail "huisstijl.css must be cached briefly"
out="$(get /app/app-shell.css)" || fail "/app/app-shell.css"
for file in logo-white.png logo-icon.png icon.svg; do
  out="$(get "/app/$file" -O /dev/null)" || fail "/app/$file"
  has "$out" 'content-type: image/' || fail "/app/$file is not an image"
done
font="$(compose exec -T web sh -c 'ls /srv/app/fonts/*.woff2 | head -n1')"
out="$(get "/app/fonts/${font##*/}" -O /dev/null)" || fail "font ${font##*/}"
has "$out" 'cache-control: public, max-age=2592000' || fail "fonts must be cached long"
if get /app/spa-assets/bestaat-niet.js >/dev/null; then fail "missing asset must be 404, not the SPA"; fi
ok "hashed assets immutable, css short, fonts long, missing asset is 404"

# Beregeningsplanner (ADR 0077): own page with its own CSP, also with ?tekenen; vendor files below it.
PLANNER_CSP="content-security-policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval' https://challenges.cloudflare.com https://www.google.com/recaptcha/ https://www.gstatic.com/recaptcha/; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self' data: blob: https://www.google.com/recaptcha/; worker-src 'self' blob:; frame-src https://challenges.cloudflare.com https://www.google.com/recaptcha/ https://recaptcha.google.com/recaptcha/"
for path in /app/beregening/ '/app/beregening/?tekenen=1' '/app/beregening/?plan=0193a1c2-7d4e-7f00-8a00-000000000001'; do
  out="$(get "$path")" || fail "$path"
  has "$out" 'id="btn-menu"' || fail "$path does not give the planner page: $out"
  has "$out" "$PLANNER_CSP" || fail "$path: planner CSP missing or different"
  has "$out" 'cache-control: no-cache' || fail "$path: planner page must be no-cache"
done
out="$(get /app/beregening -O /dev/null)" || true
has "$out" 'location: /app/beregening/' || fail "/app/beregening must redirect to /app/beregening/"
out="$(get /app/beregening/vendor/pdf.min.js -O /dev/null)" || fail "planner vendor file"
has "$out" 'cache-control: public, max-age=604800' || fail "planner vendor files must be cached a week"
ok "planner page with its own CSP, redirect without slash, vendor files below it"

# Mobile app (Melding: TAK-0036): own page at /pwa/ with the SPA CSP, its screens, manifest, icons and service worker.
for path in /pwa/ /pwa/gesprek; do
  out="$(get "$path")" || fail "$path"
  has "$out" 'rel="manifest"' || fail "$path does not give the mobile app page: $out"
  has "$out" 'href="/pwa/manifest.webmanifest"' || fail "$path: manifest must be linked at /pwa/, not below /app/"
  has "$out" 'href="/pwa/icon-192.png"' || fail "$path: home screen icon must be linked at /pwa/"
  has "$out" "$CSP" || fail "$path: CSP missing"
  has "$out" 'cache-control: no-cache' || fail "$path: mobile app page must be no-cache"
done
out="$(get /pwa -O /dev/null)" || true
has "$out" 'location: /pwa/' || fail "/pwa must redirect to /pwa/"
out="$(get /pwa/manifest.webmanifest -O /dev/null)" || fail "/pwa/manifest.webmanifest"
has "$out" 'content-type: application/manifest+json' || fail "manifest has the wrong content type"
out="$(get /pwa/sw.js -O /dev/null)" || fail "/pwa/sw.js"
has "$out" 'content-type: application/javascript' || fail "service worker has the wrong content type"
out="$(get /pwa/icon-192.png -O /dev/null)" || fail "/pwa/icon-192.png"
has "$out" 'content-type: image/png' || fail "icon is not a png"
ok "mobile app page, manifest, service worker and icons"

# No old app behind nginx any more (Melding: TAK-0201): its only upstream is PHP-FPM.
conf="$(compose exec -T web nginx -T 2>/dev/null)"
has "$conf" 'fastcgi_pass' || fail "nginx -T did not print the config"
for word in proxy_pass old_app_upstream old_shop 'listen 8082' X-Accel; do
  if has "$conf" "$word"; then fail "nginx config still holds '$word' (old app or storefront)"; fi
done
ok "nginx has no upstream but PHP-FPM: no proxy_pass, no @old_shop, no :8082"
# Backup downloads are streamed, not spooled to /tmp/fastcgi (Melding: TAK-0345).
block="$(compose exec -T web nginx -T 2>/dev/null | awk '/location \^~ \/api\/backups\/files\/ \{/,/^        \}/')"
has "$block" 'fastcgi_buffering off;' || fail "/api/backups/files/ is buffered by nginx: a base backup breaks off"
ok "backup downloads are unbuffered"
# Every other address on / is the shop's, answered by Laravel (Melding: TAK-0183): its 404 page, the redirects of old app
# addresses and of addresses without slash and /sw.js.
for path in /bestaat-niet/ /bestaat/niet /winkelwagen /contact /groothandel /afrekenen /planner /kennisbank /bestelling/abc /bestelling/abc/betalen /bestelling/abc/retour/ /bestelling/abc/account/ /winkel/product/x/ /admin /login /sw.js /manifest.json; do
  out="$(get "$path" || true)"
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "$path got no answer: $out"
done
# The health API (Melding: TAK-0314): /health and /health/logs reach Laravel unredirected and refuse a call without
# token. nginx has no auth of its own, so a 401 can only come from Laravel. Busybox wget prints no headers on an error
# status, so WWW-Authenticate is checked in HealthApiTest. HSTS comes from laravel.conf (`always`), which both
# locations include; the https loop above checks that include through /api/status.
if has "$conf" 'auth_basic\|auth_request'; then fail "nginx must not authenticate itself"; fi
for path in /health /health/logs; do
  out="$(get "$path" -O /dev/null || true)"
  has "$out" 'HTTP/1.[01] 401' || fail "$path without token must be Laravel's 401: $out"
done
# Other methods on page addresses: Laravel's 404 page.
for path in /product/x/ /groep/x/ /zoeken/ /pagina/verzenden/ / /bestelling/abc/ /bestelling/abc/retour/; do
  out="$(get "$path" --post-data 'q=1' || true)"
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST $path got no answer: $out"
done
# A Laravel error is answered as it is: no location hands a 5xx elsewhere.
if has "$conf" 'error_page 418 500'; then fail "a location still hands Laravel errors elsewhere"; fi
if has "$conf" 'fastcgi_intercept_errors on'; then fail "a location still intercepts Laravel errors"; fi
ok "every other shop address, other methods and the health API are answered by Laravel"

# Cutover: the old app's MCP and OAuth addresses reach Laravel; old module addresses redirect; the old service worker
# is replaced by one that retires itself.
out="$(get /.well-known/oauth-authorization-server)" || fail "OAuth metadata"
has "$out" '"issuer"' || fail "/.well-known/oauth-authorization-server did not reach Laravel: $out"
out="$(get /.well-known/oauth-protected-resource/app/mcp)" || fail "resource metadata"
has "$out" '"resource"' || fail "/.well-known/oauth-protected-resource/app/mcp did not reach Laravel: $out"
out="$(get /app/mcp)" || true
# GET is refused by Laravel's MCP route itself (405, POST only); the SPA would answer 200.
has "$out" '405 Method Not Allowed' || fail "/app/mcp did not reach Laravel: $out"
# The old invoice webhook address goes to Laravel (TAK-0124); GET is refused there (405, POST only).
out="$(get /app/api/public/invoice-payment/00000000-0000-4000-8000-000000000000/webhook)" || true
has "$out" '405 Method Not Allowed' || fail "the old invoice webhook did not reach Laravel: $out"
for pair in /app/artikelen/=/app/artikelen/overzicht /app/klantdossier/=/app/klantdossiers /app/webshop-bestellingen/=/app/bestellingen; do
  out="$(get "${pair%%=*}" -O /dev/null)" || true
  has "$out" "location: ${pair#*=}" || fail "${pair%%=*} must redirect to ${pair#*=}: $out"
done
out="$(get /app/sw.js)" || fail "/app/sw.js"
has "$out" 'registration.unregister' || fail "/app/sw.js is not the retiring worker"
has "$out" 'cache-control: no-cache' || fail "/app/sw.js must be no-cache"
ok "old MCP/OAuth addresses reach Laravel, old module addresses redirect, old service worker retires"

# Shop pages in Vue (ADR 0154): the SSR renderer answers on `app` only. The old storefront's view model address is gone.
out="$(get /__shop-vm/product/x/ --header 'X-Shop-View-Model: 1')" || true
has "$out" 'HTTP/1.[01] 404' || fail "/__shop-vm/ must be Laravel's 404: $out"
out="$(compose exec -T app php -r 'echo @file_get_contents("http://hub-ssr-a:13714/health");' 2>&1)" || fail "SSR server not reachable from app: $out"
has "$out" 'OK' || fail "SSR server health from app: $out"
if compose exec -T web wget -qO- -T 3 http://hub-ssr-a:13714/health >/dev/null 2>&1; then fail "web must not reach the SSR server"; fi
out="$(compose exec -T ssr node -e 'process.stdout.write((1234.5).toLocaleString("nl-NL", { minimumFractionDigits: 2 }))' 2>&1)" || fail "SSR node failed: $out"
[ "$out" = "1.234,50" ] || fail "SSR node lacks Dutch ICU data (got '$out', want '1.234,50')"
ok "no view model address, SSR server reachable from app only (hub-ssr-a)"
# Every shop page and its /test/ preview reaches Laravel (any status: the test database has no articles or orders).
for path in / /test/ /product/x/ /groep/x/ /categorie/x/ '/zoeken/?q=slang' /winkelwagen/ /winkelwagen/offerte/ /contact/ /groothandel/ \
  /over-ons/ /pagina/verzenden/ /kennisbank/ /advies/ /beregening/ '/inloggen/?volgende=%2Faccount%2F' /registreren/ /account/ /bestellingen/ \
  '/afrekenen/?gast=1' '/bestelling/abc/?betaald=1' /bestelling/abc/betalen/ /bestelling/abc/factuur.pdf /planner/ \
  /account/offertes/abc/offerte.pdf /bestelling/abc/pakbon.pdf /test/product/x/ /test/winkelwagen/; do
  out="$(get "$path" || true)"
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "$path got no answer: $out"
done
# Every shop form POST is handled by Laravel itself through @shop_form (never re-sent), with and without slash.
for form_path in /winkelwagen/ /winkelwagen /winkelwagen/samen/ /voorraadmelding/ /winkelwagen/offerte/ /winkelwagen/offerte \
  /winkelwagen/projectlijst/ /contact/ /contact /groothandel/ /groothandel /inloggen/ /inloggen /registreren/ /wachtwoord-vergeten/ \
  /wachtwoord-herstellen/ /e-mail-bevestigen/ /account/bevestigen/ /account/zakelijk/ /afrekenen/ /bestelling/abc/retour \
  /bestelling/abc/opnieuw/ /planner/ /winkelwagen/planner/; do
  out="$(get "$form_path" --post-data 'action=add&code=X&qty=1' || true)"
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST $form_path got no answer: $out"
done
out="$(get /bestelling/abc/pakbon --header 'Content-Type: application/pdf' --post-data '%PDF-1.7' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /bestelling/abc/pakbon got no answer: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/afrekenen\/ \{/,/^        \}/')"
has "$conf" 'error_page 419 = @shop_form;' || fail "/afrekenen/: the form does not go to Laravel without fallback"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location @shop_form \{/,/^        \}/')"
if has "$conf" 'fastcgi_intercept_errors'; then fail "@shop_form intercepts errors: a failed form could be sent twice"; fi
# Pages under /account/ that post to their own address need their own location: the account pages below only pass GET.
for own in profiel seizoensherinneringen; do
  conf="$(compose exec -T web nginx -T 2>/dev/null | awk -v start="location ^~ /account/$own/ {" 'index($0, start) { on = 1 } on { print } on && /^        }/ { on = 0 }')"
  has "$conf" 'include /etc/nginx/laravel-fastcgi.conf;' || fail "/account/$own/: its form does not reach Laravel"
  if has "$conf" 'return 418'; then fail "/account/$own/: nginx refuses its form"; fi
done
ok "every shop page, preview and form POST is answered by Laravel; forms are never sent twice"

# Shop files and small shop routes (Melding: TAK-0184): nginx serves the shop's static files with the shop's headers;
# pictures, PDFs, media, the VAT choice, robots.txt and sign-out are Laravel's.
out="$(get '/assets/winkel.css?v=1' -O /dev/null)" || fail "/assets/winkel.css"
has "$out" 'content-type: text/css' || fail "shop css has the wrong content type: $out"
has "$out" 'cache-control: public, max-age=31536000, immutable' || fail "versioned shop css must be immutable: $out"
has "$out" 'x-frame-options: DENY' || fail "shop css lacks the storefront headers: $out"
has "$out" 'cross-origin-resource-policy: same-origin' || fail "shop css may only load on the shop itself: $out"
out="$(get /assets/aquatechshop-logo.png -O /dev/null)" || fail "the logo of the shop for the mails"
has "$out" 'content-type: image/png' || fail "the logo of the shop has the wrong content type: $out"
has "$out" 'cross-origin-resource-policy: cross-origin' || fail "webmail must be able to show the logo of the shop: $out"
out="$(get /assets/winkel.css -O /dev/null)" || fail "/assets/winkel.css without version"
has "$out" 'cache-control: public, max-age=300' || fail "unversioned shop css must be cached briefly: $out"
out="$(get /assets/bestaat-niet.css -O /dev/null)" || true
has "$out" 'HTTP/1.[01] 404' || fail "unknown shop asset must be 404: $out"
out="$(get /assets/winkel.css --post-data=x -O /dev/null)" || true
has "$out" 'HTTP/1.[01] 405' || fail "POST to a shop asset must be 405: $out"
font="$(compose exec -T web sh -c 'ls /srv/shop-assets/fonts/*.woff2 | head -n1')"
out="$(get "/assets/fonts/${font##*/}" -O /dev/null)" || fail "shop font ${font##*/}"
has "$out" 'content-type: font/woff2' || fail "shop font has the wrong content type: $out"
for path in /artikelfoto/x/ /artikel-pdf/x/y.pdf /media/x /btw/incl/ /btw/ /adres/ /robots.txt /sitemap.xml /llms.txt /productfeed.xml /zoeken/suggesties /uitloggen/; do
  out="$(get "$path" -O /dev/null)" || true
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "$path got no answer: $out"
done
out="$(get /uitloggen/ --post-data=x -O /dev/null)" || true
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /uitloggen/ got no answer: $out"
ok "shop static files from nginx; pictures, PDFs, media, VAT choice, search-engine files, suggestions and sign-out from Laravel"

# The website aquatechservice.nl on its own names (ADR 0196): drawn by the SSR server, kept as a file, with the built files of this
# image, its own static files and nothing of the Hub or the shop. This database has no content, so the page of thanks stands for all.
site() { local path="$1"; shift; edge_get "$path" --header 'Host: website.test' "$@"; }
thanks=/bedankt/voor/het/indienen/van/het/contactformulier
out="$(site "$thanks")" || fail "the website does not answer: $out"
has "$out" 'class="topbar' || fail "the page of the website is not drawn on the server: $(head -c 2000 <<<"$out")"
has "$out" 'x-robots-tag: noindex, nofollow' || fail "a test address of the website must be noindex"
has "$out" 'x-page-cache: miss' || fail "X-Page-Cache missing on the website"
has "$(site "$thanks")" 'x-page-cache: hit' || fail "the second visit must come from the page cache"
assets="$(grep -oE '/build/assets/[A-Za-z0-9_.-]+' <<<"$out" | sort -u)"
[ -n "$assets" ] || fail "no built files in the page of the website"
for path in $assets; do
  has "$(site "$path" -O /dev/null)" 'cache-control: public, max-age=31536000, immutable' || fail "$path: app and web image have another build of the website"
done
for path in /css/style.css /fonts/fonts.css /img/favicon.png /robots.txt /favicon.ico /pdf/privacyverklaring-aquatech-service.pdf; do site "$path" >/dev/null || fail "$path of the website"; done
has "$(site '/pdf/Privacyverklaring%20HVT%20Beregening.pdf' -O /dev/null)" 'location: /pdf/privacyverklaring-aquatech-service.pdf' || fail "old name of the PDF must redirect"
for path in /api/status /up /app/ /app/inloggen /pwa/ /assets/shop.css /zoeken/ /storage/images/x.png; do
  has "$(site "$path" -O /dev/null || true)" 'HTTP/1.[01] 404' || fail "$path must not exist on the website"
done
# The contact form with a photo of 9 MB: through the edge, nginx and the memory that a worker of the website has.
photo_form() {
  local name
  for name in first_name last_name message; do printf -- '--smoke\r\nContent-Disposition: form-data; name="%s"\r\n\r\nTest\r\n' "$name"; done
  printf -- '--smoke\r\nContent-Disposition: form-data; name="email"\r\n\r\ntest@example.com\r\n'
  printf -- '--smoke\r\nContent-Disposition: form-data; name="photo"; filename="tuin.png"\r\nContent-Type: image/png\r\n\r\n'
  base64 -d <<<'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
  head -c 9000000 /dev/zero
  printf '\r\n--smoke--\r\n'
}
photo_form >"$WORK/form"
# Raw with nc: busybox wget sends a file as text, up to its first zero byte.
out="$({
  printf 'POST /contact/vraag/indienen HTTP/1.1\r\nHost: website.test\r\nAccept: application/json\r\nConnection: close\r\n'
  printf 'Content-Type: multipart/form-data; boundary=smoke\r\nContent-Length: %s\r\n\r\n' "$(wc -c <"$WORK/form")"
  cat "$WORK/form"
  sleep 5
} | compose exec -T hub-edge nc 127.0.0.1 8080 || true)"
has "$out" '"redirect"' || fail "the contact form of the website: $out"
has "$(edge_get "$thanks" -O /dev/null || true)" 'HTTP/1.[01] 404' || fail "pages of the website must not exist on the Hub"
# The page builder draws pages of the website in the app.
for path in /css/style.css /css/bewerken.css /fonts/fonts.css /img/favicon.png; do has "$(edge_get "$path" -O /dev/null || true)" 'HTTP/1.[01] 200' || fail "$path for the page builder"; done
ok "website: own names, drawn on the server, page cache, built and static files, contact form with a photo, nothing of the Hub or the shop"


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

# Row-level security per organisation (ADR 0162, Melding: TAK-0306): app owns no table and has no BYPASSRLS, so a
# connection without app.tenant_id sees no domain rows, and with it only that organisation's rows.
[ "$(psql_as postgres "SELECT count(*) FROM pg_roles WHERE rolname = 'app' AND rolbypassrls")" = 0 ] || fail "app has BYPASSRLS"
[ "$(psql_as postgres "SELECT count(*) FROM pg_tables WHERE schemaname = 'hub' AND tableowner = 'app'")" = 0 ] || fail "app owns tables"
[ "$(psql_as app 'SELECT count(*) FROM hub.roles')" = 0 ] || fail "app sees domain rows without app.tenant_id"
out="$(psql_as app "SELECT set_config('app.tenant_id', (SELECT id::text FROM hub.tenants ORDER BY created_at LIMIT 1), false); SELECT count(*) FROM hub.roles" | tail -n1)"
[ "$out" -gt 0 ] 2>/dev/null || fail "app sees no rows of its own organisation (got '$out')"
ok "row-level security: app sees only the rows of the organisation its connection sets"

# The role script must be safe to run again (it is reused for an existing server at the cutover).
compose exec -T db sh /docker-entrypoint-initdb.d/10-roles.sh >/dev/null || fail "10-roles.sh is not idempotent"
psql_as app 'SELECT count(*) FROM hub.migrations' >/dev/null || fail "app lost access after a second run of 10-roles.sh"
ok "10-roles.sh can run twice"

# The way out (ADR 0059), from the app container (internet-facing PHP-FPM): an allowed host works with its real
# certificate, a host that is not listed cannot even be resolved, and another SNI name through `uitgang` is refused.
php_in() { compose exec -T "$1" php -r "$2" 2>/dev/null; }
out="$(php_in app '$s = @stream_socket_client("tls://api.pdok.nl:443", $e, $m, 15); echo $s ? "open" : "closed";')" || true
[ "$out" = open ] || fail "app cannot reach an allowed host through uitgang (got: $out)"
out="$(php_in app '$s = @stream_socket_client("tls://example.com:443", $e, $m, 5); echo $s ? "open" : "closed";')" || true
[ "$out" = closed ] || fail "app reaches a host that is not on the allowlist"
out="$(php_in app '$c = stream_context_create(["ssl" => ["peer_name" => "example.com", "verify_peer" => false]]); $s = @stream_socket_client("tls://api.pdok.nl:443", $e, $m, 10, STREAM_CLIENT_CONNECT, $c); echo $s ? "open" : "closed";')" || true
[ "$out" = closed ] || fail "uitgang forwards an SNI name that is not on the allowlist"
out="$(php_in queue '$s = @stream_socket_client("tls://example.com:443", $e, $m, 5); echo $s ? "open" : "closed";')" || true
[ "$out" = closed ] || fail "queue reaches a host that is not on the allowlist"
ok "way out: allowed host works end to end, other hosts and other SNI names are refused (app and queue)"

rc=0; wait "$SWITCH_PID" || rc=$?; SWITCH_PID=""
grep -E '^(ok|SWITCH|   [0-9])' "$WORK/switch.log" || true
[ "$rc" = 0 ] || { tail -n 120 "$WORK/switch.log"; fail "an update while visitors keep coming (switch-test.sh)"; }

echo "SMOKE OK"
