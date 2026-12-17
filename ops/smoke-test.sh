#!/usr/bin/env bash
# Smoke test of the new stack (CI, or locally): starts compose.yaml + compose.db.yaml with throwaway
# secrets and a fake old app (compose.smoke.yaml) and checks:
#   - the chain web (nginx) -> app (PHP-FPM) -> db: /up and /api/status
#   - the strangler bridge: SPA screen paths give the SPA, everything else reaches the old-app upstream untouched
#   - security headers and noindex on SPA answers, cache headers per kind of file
#   - the edge in front of web (ADR 0155): forwards unchanged, and gives a 503 maintenance page (HTML or JSON) while web is gone
#   - the database roles and Laravel's own schema
#   - the way out (ADR 0059): allowlist in egress.conf = aliases of `uitgang` = every host the backend calls,
#     allowed hosts work through `uitgang`, other names and other SNI names do not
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

# The allowlist exists twice (nginx map, network aliases) and must cover every https:// host the backend calls.
ROOT="$(cd "$OPS/.." && pwd)"
map_hosts="$(sed -n '/map \$ssl_preread_server_name/,/}/p' "$OPS/docker/web/egress.conf" | awk '$2 ~ /:443;$/ {print $1}' | sort -u)"
alias_hosts="$(sed -n '/^  uitgang:/,/^  [a-z]/p' "$OPS/compose.yaml" | sed -n '/aliases:/,/egress:/p' | awk '$1 == "-" {print $2}' | sort -u)"
[ -n "$map_hosts" ] || fail "no hosts found in egress.conf"
[ "$map_hosts" = "$alias_hosts" ] || fail "egress.conf and the aliases of uitgang differ: $(diff <(echo "$map_hosts") <(echo "$alias_hosts") | tr '\n' ' ')"
# Hosts in comments, in config defaults that are never used, only shown to people as a link, or only allowed for the
# visitor's browser in a Content-Security-Policy (the reCAPTCHA script and frame of the shop forms, ShopCaptcha;
# Google Analytics and Clarity measurement hosts of the shop pages, ShopPageState), or JSON-LD vocabulary identifiers
# (schema.org in the shop pages' structured data).
not_called='c.bing.com scripts.clarity.ms developer.mozilla.org docs.github.com recaptcha.google.com schema.org sqs.us-east-1.amazonaws.com tracking.dpd.de www.general-overnight.com www.clarity.ms www.googletagmanager.com www.gstatic.com'
for host in $(grep -rhoE 'https://[a-zA-Z0-9.-]+\.[a-z]{2,}' "$ROOT/backend/app" "$ROOT/backend/config" | sed 's|https://||' | sort -u); do
  case " $not_called " in *" $host "*) continue ;; esac
  grep -qx "$host" <<<"$map_hosts" || fail "backend calls https://$host, which is not in egress.conf + aliases of uitgang"
done
ok "allowlist: egress.conf and the aliases of uitgang match, and cover every host the backend calls"

# Test stack (compose.proef.yaml): its allowlist is a subset of production's and never holds DPD live or Visma.
proef_hosts="$(sed -n '/map \$ssl_preread_server_name/,/}/p' "$OPS/docker/web/egress.proef.conf" | awk '$2 ~ /:443;$/ {print $1}' | sort -u)"
[ -n "$proef_hosts" ] || fail "no hosts found in egress.proef.conf"
extra="$(comm -23 <(echo "$proef_hosts") <(echo "$map_hosts"))"
[ -z "$extra" ] || fail "egress.proef.conf allows hosts production does not: $extra"
if grep -Eq '^(wsshipper\.dpd\.nl|.*vismaonline\.com)$' <<<"$proef_hosts"; then fail "egress.proef.conf must not allow DPD live or Visma"; fi
ok "allowlist proefomgeving: subset of production, no DPD live and no Visma"

compose up -d --wait --wait-timeout 180
ok "stack is up and healthy (migrate done, app, queue, scheduler, ssr, web, hub-edge)"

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

CSP="content-security-policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'"
for path in /app/inloggen /app/inloggen/ /app/beveiliging /app/beveiliging/tweestaps '/app/inloggen?terug=%2Fapp%2F' \
  /app/nieuws /app/klanten '/app/klanten/?id=1' /app/klanten/0193a1c2-7d4e-7f00-8a00-000000000001 /app/debiteuren /app/facturen /app/facturen/instellingen /app/beheer/koppelingen/visma \
  /app/artikelen/overzicht /app/artikelen/artikel/0193a1c2-7d4e-7f00-8a00-000000000001 /app/artikelen/indeling /app/artikelen/prijsfactor /app/artikelen/import-export /app/leveranciers \
  /app/inkooporders /app/inkooporders/nieuw /app/bestelvoorstel \
  /app/beheer/gebruikers /app/beheer/rollen /app/beheer/instellingen /app/beheer/modules /app/beheer/kleuren /app/beheer/documentopmaak /app/koppelen /app/ai-koppeling /app/ai-rapport/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa \
  '/app/wachtwoord-instellen?token=abc&email=a%40example.com' \
  /app/ /app/login /app/werkorders '/app/werkorders/?id=1' /app/planning /app/portaal /app/meldingen /app/klantdossiers /app/orderpick/ontvangen \
  /app/bestellingen /app/retouren /app/zendingen /app/inkoop/vracht /app/profiel /app/eerste-start /app/openbaar/afspraak.html \
  /app/artikelen/samenvoegen /app/beheer/systeem/overname /app/beheer/webshop/inhoud /app/beheer/koppelingen/dpd; do
  out="$(get "$path")" || fail "$path"
  has "$out" '<div id="app"' || fail "$path does not give the SPA: $out"
  if has "$out" 'nep-oude-app'; then fail "$path reached the old app"; fi
done
ok "SPA screen paths (spa-routes.conf) give the SPA's index.html, also below the path and with a query"
out="$(get /app/inloggen)"
has "$out" "$CSP" || fail "CSP missing or different on the SPA"
has "$out" 'x-content-type-options: nosniff' || fail "nosniff missing"
has "$out" 'referrer-policy: same-origin' || fail "Referrer-Policy missing or not same-origin (Sanctum needs the Referer)"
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
for file in logo-white.png logo-icon.png icon.svg; do
  out="$(get "/app/$file" -O /dev/null)" || fail "/app/$file"
  has "$out" 'content-type: image/' || fail "/app/$file is not an image (old app answered?)"
done
font="$(compose exec -T web sh -c 'ls /srv/app/fonts/*.woff2 | head -n1')"
out="$(get "/app/fonts/${font##*/}" -O /dev/null)" || fail "font ${font##*/}"
has "$out" 'cache-control: public, max-age=2592000' || fail "fonts must be cached long"
if get /app/spa-assets/bestaat-niet.js >/dev/null; then fail "missing asset must be 404, not the old app or the SPA"; fi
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

# The shop pages in Vue are on by default (Daniël 2026-12-17); the hand-over checks below need them off, so switch them
# off in the test database and wait until the switch cache (5 s) has expired.
compose exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach (["Product", "Browse", "Search", "Cart", "Contact", "Wholesale", "Cms", "Home", "Account", "Checkout"] as $page) { app(App\Domains\Settings\Settings::class)->set("shopVue".$page, false); } echo "switches off";' 2>&1 | grep -q 'switches off' || fail "could not switch the shop pages off for the hand-over checks"
sleep 7
# Everything else goes to the old app, with Host and X-Forwarded-* kept, and without our headers.
for path in / /app/beheer/ /app/beheer/beheer.js /app/hoofdbeheer/ /app/inloggenx /app/api/me /api/health /winkelwagen; do
  out="$(get "$path" --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "$path"
  has "$out" "nep-oude-app uri=$path host=hub.example.test proto=https " || fail "$path did not reach the old app unchanged: $out"
  if has "$out" 'content-security-policy'; then fail "$path: old-app answer got our CSP"; fi
  if has "$out" 'x-robots-tag'; then fail "$path: old-app answer got our X-Robots-Tag"; fi
done
ok "unknown paths, the webshop root, /app/api/ and /api/health reach the old app, unchanged and without our headers"

# Cutover: the old app's MCP and OAuth addresses reach Laravel; old module addresses redirect; the old service worker
# is replaced by one that retires itself.
out="$(get /.well-known/oauth-authorization-server)" || fail "OAuth metadata"
has "$out" '"issuer"' || fail "/.well-known/oauth-authorization-server did not reach Laravel: $out"
out="$(get /.well-known/oauth-protected-resource/app/mcp)" || fail "resource metadata"
has "$out" '"resource"' || fail "/.well-known/oauth-protected-resource/app/mcp did not reach Laravel: $out"
out="$(get /app/mcp)" || true
if has "$out" 'nep-oude-app'; then fail "/app/mcp reached the old app"; fi
# GET is refused by Laravel's MCP route itself (405, POST only); the fake old app would answer 200.
has "$out" '405 Method Not Allowed' || fail "/app/mcp did not reach Laravel: $out"
# The old invoice webhook address goes to Laravel (TAK-0124); GET is refused there (405, POST only).
out="$(get /app/api/public/invoice-payment/00000000-0000-4000-8000-000000000000/webhook)" || true
if has "$out" 'nep-oude-app'; then fail "the old invoice webhook reached the old app"; fi
has "$out" '405 Method Not Allowed' || fail "the old invoice webhook did not reach Laravel: $out"
for pair in /app/artikelen/=/app/artikelen/overzicht /app/klantdossier/=/app/klantdossiers /app/webshop-bestellingen/=/app/bestellingen; do
  out="$(get "${pair%%=*}" -O /dev/null)" || true
  has "$out" "location: ${pair#*=}" || fail "${pair%%=*} must redirect to ${pair#*=}: $out"
done
out="$(get /app/sw.js)" || fail "/app/sw.js"
has "$out" 'registration.unregister' || fail "/app/sw.js is not the retiring worker"
has "$out" 'cache-control: no-cache' || fail "/app/sw.js must be no-cache"
ok "old MCP/OAuth addresses reach Laravel, old module addresses redirect, old service worker retires"

# Shop pages in Vue (ADR 0154): view models only on the internal :8082, the SSR renderer answers on `web`.
out="$(get /__shop-vm/product/x/ --header 'X-Shop-View-Model: 1')" || true
has "$out" '404 Not Found' || fail "/__shop-vm/ must be 404 on :8080: $out"
if has "$out" 'nep-oude-app'; then fail "/__shop-vm/ on :8080 reached the old app"; fi
out="$(get /__SHOP-VM/product/x/ --header 'X-Shop-View-Model: 1')" || true
has "$out" '404 Not Found' || fail "/__SHOP-VM/ (other case) must be 404 on :8080: $out"
out="$(compose exec -T web wget -S -qO- http://127.0.0.1:8082/__shop-vm/product/x/ 2>&1)" || true
has "$out" 'nep-oude-app' || fail ":8082 /__shop-vm/ must reach the old app: $out"
out="$(compose exec -T web wget -S -qO- http://127.0.0.1:8082/app/ 2>&1)" || true
has "$out" '404 Not Found' || fail ":8082 must serve /__shop-vm/ only: $out"
out="$(compose exec -T app php -r 'echo @file_get_contents("http://hub-ssr:13714/health");' 2>&1)" || fail "SSR server not reachable from app: $out"
has "$out" 'OK' || fail "SSR server health from app: $out"
if compose exec -T web wget -qO- -T 3 http://hub-ssr:13714/health >/dev/null 2>&1; then fail "web must not reach the SSR server"; fi
out="$(compose exec -T ssr node -e 'process.stdout.write((1234.5).toLocaleString("nl-NL", { minimumFractionDigits: 2 }))' 2>&1)" || fail "SSR node failed: $out"
[ "$out" = "1.234,50" ] || fail "SSR node lacks Dutch ICU data (got '$out', want '1.234,50')"
ok "shop view models internal only (:8082), SSR server reachable from app only (hub-ssr)"
# The real product page goes through Laravel; with its switch off (default) nginx serves the old page for the same
# request via X-Accel-Redirect @old_shop, unchanged and without our headers (ADR 0154 addendum).
out="$(get '/product/x/?v=A1' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/product/x/"
has "$out" 'nep-oude-app uri=/product/x/?v=A1 host=hub.example.test proto=https ' || fail "/product/ with the switch off did not reach the old app unchanged: $out"
if has "$out" 'x-accel-redirect'; then fail "/product/: X-Accel-Redirect leaked to the visitor"; fi
if has "$out" 'x-robots-tag'; then fail "/product/: old-app answer got our X-Robots-Tag"; fi
out="$(get /product/x/ --post-data 'q=1')" || fail "POST /product/x/"
has "$out" 'nep-oude-app uri=/product/x/ ' || fail "POST /product/ did not go straight to the old app: $out"
has "$out" 'method=POST len=3' || fail "POST /product/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location \/product\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/product/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/product/: error_page misses a status that must fall back"
ok "/product/ with the switch off is the old page, unchanged"
# The category pages (TAK-0155) follow the same pattern with their own switch.
out="$(get '/categorie/x/?voorraad=1' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/categorie/x/"
has "$out" 'nep-oude-app uri=/categorie/x/?voorraad=1 host=hub.example.test proto=https ' || fail "/categorie/ with the switch off did not reach the old app unchanged: $out"
out="$(get /groep/x/ --post-data 'q=1')" || fail "POST /groep/x/"
has "$out" 'method=POST len=3' || fail "POST /groep/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location ~ \^\/\(groep\|categorie\)\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/groep/ and /categorie/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/groep/ and /categorie/: error_page misses a status that must fall back"
ok "/groep/ and /categorie/ with the switch off are the old page, unchanged"
# The search page (TAK-0158): the page itself falls back like the others; the suggestions are Laravel's (TAK-0184).
out="$(get '/zoeken/?q=slang' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/zoeken/"
has "$out" 'nep-oude-app uri=/zoeken/?q=slang host=hub.example.test proto=https ' || fail "/zoeken/ with the switch off did not reach the old app unchanged: $out"
out="$(get '/zoeken/suggesties/?q=sl')" || true
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "/zoeken/suggesties/ got no answer: $out"
if has "$out" 'nep-oude-app'; then fail "/zoeken/suggesties/ reached the old app"; fi
out="$(get /zoeken/ --post-data 'q=1')" || fail "POST /zoeken/"
has "$out" 'method=POST len=3' || fail "POST /zoeken/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/zoeken\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/zoeken/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/zoeken/: error_page misses a status that must fall back"
ok "/zoeken/ with the switch off is the old page, unchanged"
out="$(get '/winkelwagen/' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/winkelwagen/"
has "$out" 'nep-oude-app uri=/winkelwagen/ host=hub.example.test proto=https ' || fail "/winkelwagen/ with the switch off did not reach the old app unchanged: $out"
out="$(get '/winkelwagen/offerte/')" || fail "/winkelwagen/offerte/"
has "$out" 'nep-oude-app uri=/winkelwagen/offerte/ ' || fail "/winkelwagen/offerte/ did not go to the old app: $out"
# The cart actions, Vaak samen besteld and the stock alert are Laravel's (TAK-0184), with and without slash.
for form_path in /winkelwagen/ /winkelwagen /winkelwagen/samen/ /voorraadmelding/; do
  out="$(get "$form_path" --post-data 'action=add&code=X&qty=1' || true)"
  has "$out" 'HTTP/1.1 ' || fail "POST $form_path gave no answer: $out"
  ! has "$out" 'nep-oude-app' || fail "POST $form_path went to the old app: $out"
done
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/winkelwagen\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/winkelwagen/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/winkelwagen/: error_page misses a status that must fall back"
ok "/winkelwagen/ with the switch off is the old page, unchanged"
out="$(get '/contact/' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/contact/"
has "$out" 'nep-oude-app uri=/contact/ host=hub.example.test proto=https ' || fail "/contact/ with the switch off did not reach the old app unchanged: $out"
out="$(get '/contact')" || fail "/contact"
has "$out" 'nep-oude-app uri=/contact ' || fail "/contact without slash did not reach the old app: $out"
out="$(get /contact/ --post-data 'name=X&message=hallo hallo')" || fail "POST /contact/"
has "$out" 'method=POST len=' || fail "POST /contact/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/contact\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/contact/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/contact/: error_page misses a status that must fall back"
ok "/contact/ with the switch off is the old page, unchanged"
out="$(get '/groothandel/' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/groothandel/"
has "$out" 'nep-oude-app uri=/groothandel/ host=hub.example.test proto=https ' || fail "/groothandel/ with the switch off did not reach the old app unchanged: $out"
out="$(get '/groothandel')" || fail "/groothandel"
has "$out" 'nep-oude-app uri=/groothandel ' || fail "/groothandel without slash did not reach the old app: $out"
out="$(get /groothandel/ --post-data 'name=X&message=hallo hallo')" || fail "POST /groothandel/"
has "$out" 'method=POST len=' || fail "POST /groothandel/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/groothandel\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/groothandel/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/groothandel/: error_page misses a status that must fall back"
ok "/groothandel/ with the switch off is the old page, unchanged"
# The login and Mijn account pages (TAK-0168): with the switch off every page is the old one, the forms keep their body.
out="$(get '/inloggen/?volgende=%2Faccount%2F' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/inloggen/"
has "$out" 'nep-oude-app uri=/inloggen/?volgende=%2Faccount%2F host=hub.example.test proto=https ' || fail "/inloggen/ with the switch off did not reach the old app unchanged: $out"
# The account forms and PDFs (TAK-0176) are answered by Laravel itself, never by the old app (any status is fine here).
for form_path in /account/offertes/abc/offerte.pdf /bestelling/abc/pakbon.pdf; do
  out="$(get "$form_path" || true)"
  has "$out" 'HTTP/1.1 ' || fail "$form_path gave no answer: $out"
  ! has "$out" 'nep-oude-app' || fail "$form_path went to the old app: $out"
done
out="$(get /bestelling/abc/opnieuw/ --post-data 'x=1' || true)"
! has "$out" 'nep-oude-app' || fail "POST /bestelling/abc/opnieuw/ went to the old app: $out"
# The account forms are Laravel's too (TAK-0184): with and without slash, never the old app.
for form_path in /inloggen/ /inloggen /registreren/ /wachtwoord-vergeten/ /wachtwoord-herstellen/ /e-mail-bevestigen/ /account/bevestigen/ /account/zakelijk/; do
  out="$(get "$form_path" --post-data 'login=a&password=b' || true)"
  has "$out" 'HTTP/1.1 ' || fail "POST $form_path gave no answer: $out"
  ! has "$out" 'nep-oude-app' || fail "POST $form_path went to the old app: $out"
done
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location ~ \^\/\(inloggen\|/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/inloggen/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "/inloggen/: error_page misses a status that must fall back"
ok "/inloggen/ and Mijn account with the switch off are the old pages, unchanged"
# The CMS pages (TAK-0161): with the switch off every page is the old one, other methods too, and a Laravel failure falls back.
out="$(get '/kennisbank/tips/waterdruk/?q=a' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/kennisbank/"
has "$out" 'nep-oude-app uri=/kennisbank/tips/waterdruk/?q=a host=hub.example.test proto=https ' || fail "/kennisbank/ with the switch off did not reach the old app unchanged: $out"
for cms_path in /over-ons/ /pagina/verzenden/ /advies/ /kennisbank; do
  out="$(get "$cms_path")" || fail "$cms_path"
  has "$out" "nep-oude-app uri=$cms_path " || fail "$cms_path did not reach the old app: $out"
done
out="$(get /pagina/verzenden/ --post-data 'q=1')" || fail "POST /pagina/"
has "$out" 'method=POST len=3' || fail "POST /pagina/ lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location ~ \^\/\(over-ons\|pagina\|kennisbank\|advies\)\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "CMS pages: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "CMS pages: error_page misses a status that must fall back"
ok "CMS pages with the switch off are the old pages, unchanged"
# The home page (TAK-0163): with the switch off / is the old page, a POST too, and a Laravel failure falls back.
out="$(get / --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/"
has "$out" 'nep-oude-app uri=/ host=hub.example.test proto=https ' || fail "/ with the switch off did not reach the old app unchanged: $out"
out="$(get / --post-data 'q=1')" || fail "POST /"
has "$out" 'method=POST len=3' || fail "POST / lost its method or body on the way to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "home: a Laravel 500 is not intercepted"
has "$conf" 'error_page 418 500 502 503 504 = @old_shop;' || fail "home: error_page misses a status that must fall back"
ok "home page with the switch off is the old page, unchanged"
# Checkout and the order page (TAK-0179): with the switch off the pages are the old ones; the checkout form goes through
# Laravel to the storefront's internal address with its body, and that location never falls back (no second submit).
out="$(get '/afrekenen/?gast=1' --header 'Host: hub.example.test' --header 'X-Forwarded-Proto: https')" || fail "/afrekenen/"
has "$out" 'nep-oude-app uri=/afrekenen/?gast=1 host=hub.example.test proto=https ' || fail "/afrekenen/ with the switch off did not reach the old app unchanged: $out"
out="$(get '/bestelling/abc/?betaald=1')" || fail "/bestelling/abc/"
has "$out" 'nep-oude-app uri=/bestelling/abc/?betaald=1 ' || fail "/bestelling/abc/ with the switch off did not reach the old app: $out"
for order_path in /afrekenen /bestelling/abc /bestelling/abc/betalen; do
  out="$(get "$order_path")" || fail "$order_path"
  has "$out" "nep-oude-app uri=$order_path " || fail "$order_path did not reach the old app: $out"
done
# The payment redirect and the invoice PDF are handled by Laravel itself (TAK-0181): any answer, never the storefront's handler.
for order_path in /bestelling/abc/betalen/ /bestelling/abc/factuur.pdf; do
  out="$(get "$order_path" || true)"
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "$order_path got no answer: $out"
  if has "$out" "uri=/__shop-vm$order_path"; then fail "$order_path went to the storefront's handler: $out"; fi
  if has "$out" "nep-oude-app uri=$order_path "; then fail "$order_path went to the old app: $out"; fi
done
# The checkout form is handled by Laravel itself (TAK-0181): it reaches Laravel (any answer) and never the storefront
# or the old app with its body.
out="$(get /afrekenen/ --post-data 'name=Jan&email=jan%40example.test' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /afrekenen/ got no answer: $out"
if has "$out" 'method=POST'; then fail "POST /afrekenen/ went to the storefront or the old app with its body: $out"; fi
# The return form and the packing slip upload are handled by Laravel itself (TAK-0181): they reach Laravel (any answer)
# and never the storefront with their body; their GET stays with the old app.
out="$(get /bestelling/abc/retour --post-data 'q=1' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /bestelling/abc/retour got no answer: $out"
if has "$out" 'method=POST'; then fail "POST /bestelling/abc/retour went to the old app with its body: $out"; fi
out="$(get /bestelling/abc/pakbon --header 'Content-Type: application/pdf' --post-data '%PDF-1.7' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /bestelling/abc/pakbon got no answer: $out"
if has "$out" 'method=POST'; then fail "POST /bestelling/abc/pakbon went to the old app with its body: $out"; fi
out="$(get /bestelling/abc/retour/)" || fail "GET /bestelling/abc/retour/"
has "$out" 'nep-oude-app uri=/bestelling/abc/retour/ ' || fail "GET /bestelling/abc/retour/ did not go to the old app: $out"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location = \/afrekenen\/ \{/,/^        \}/')"
has "$conf" 'fastcgi_intercept_errors on;' || fail "/afrekenen/: a Laravel 500 is not intercepted"
has "$conf" 'error_page 419 = @shop_form;' || fail "/afrekenen/: the form does not go to Laravel without fallback"
conf="$(compose exec -T web nginx -T 2>/dev/null | awk '/location @shop_form \{/,/^        \}/')"
if has "$conf" 'fastcgi_intercept_errors'; then fail "@shop_form intercepts errors: a failed form could be sent twice"; fi
ok "checkout and order page with the switch off are the old pages; the checkout form, the order forms, payment redirect and invoice stay in Laravel"
out="$(get '/planner/?account=1')" || fail "/planner/"
has "$out" 'nep-oude-app uri=/planner/?account=1 ' || fail "/planner/ with the account switch off did not reach the old app: $out"
# The sign-up form and "Alles in winkelwagen" are handled by Laravel itself (TAK-0181): never the storefront with a body.
out="$(get /planner/ --post-data 'displayName=Jan' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /planner/ got no answer: $out"
if has "$out" 'method=POST'; then fail "POST /planner/ went to the old app with its body: $out"; fi
out="$(get /winkelwagen/planner/ --post-data 'q%3AABC=1' || true)"
has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "POST /winkelwagen/planner/ got no answer: $out"
if has "$out" 'method=POST'; then fail "POST /winkelwagen/planner/ went to the old app with its body: $out"; fi
ok "planner sign-up page with the switch off is the old page; its forms stay in Laravel"

# Shop files and small shop routes leave the old app (Melding: TAK-0184): nginx serves the storefront's static files with
# the storefront's headers; pictures, PDFs, media, the VAT choice, robots.txt and sign-out are Laravel's.
out="$(get '/assets/winkel.css?v=1' -O /dev/null)" || fail "/assets/winkel.css"
has "$out" 'content-type: text/css' || fail "shop css has the wrong content type: $out"
has "$out" 'cache-control: public, max-age=31536000, immutable' || fail "versioned shop css must be immutable: $out"
has "$out" 'x-frame-options: DENY' || fail "shop css lacks the storefront headers: $out"
if has "$out" 'nep-oude-app'; then fail "/assets/winkel.css reached the old app"; fi
out="$(get /assets/winkel.css -O /dev/null)" || fail "/assets/winkel.css without version"
has "$out" 'cache-control: public, max-age=300' || fail "unversioned shop css must be cached briefly: $out"
out="$(get /assets/bestaat-niet.css -O /dev/null)" || true
has "$out" 'HTTP/1.[01] 404' || fail "unknown shop asset must be 404: $out"
if has "$out" 'nep-oude-app'; then fail "unknown shop asset reached the old app"; fi
out="$(get /assets/winkel.css --post-data=x -O /dev/null)" || true
has "$out" 'HTTP/1.[01] 405' || fail "POST to a shop asset must be 405: $out"
font="$(compose exec -T web sh -c 'ls /srv/shop-assets/fonts/*.woff2 | head -n1')"
out="$(get "/assets/fonts/${font##*/}" -O /dev/null)" || fail "shop font ${font##*/}"
has "$out" 'content-type: font/woff2' || fail "shop font has the wrong content type: $out"
for path in /artikelfoto/x/ /artikel-pdf/x/y.pdf /media/x /btw/incl/ /btw/ /adres/ /robots.txt /sitemap.xml /llms.txt /productfeed.xml /zoeken/suggesties /uitloggen/; do
  out="$(get "$path" -O /dev/null)" || true
  has "$out" 'HTTP/1.[01] [0-9][0-9][0-9]' || fail "$path got no answer: $out"
  if has "$out" 'nep-oude-app'; then fail "$path reached the old app"; fi
done
out="$(get /uitloggen/ --post-data=x -O /dev/null)" || true
if has "$out" 'nep-oude-app'; then fail "POST /uitloggen/ reached the old app"; fi
ok "shop static files from nginx; pictures, PDFs, media, VAT choice, search-engine files, suggestions and sign-out never reach the old app"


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

echo "SMOKE OK"
