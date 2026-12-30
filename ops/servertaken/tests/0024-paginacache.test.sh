#!/usr/bin/env bash
# Tests the page cache of the WordPress shop (ops/wpshop/edge/nginx.conf) with the real nginx in front of a fake WordPress that
# answers with what it was asked. Nothing of one visitor may reach another. Run: bash ops/servertaken/tests/0024-paginacache.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
if ! docker info >/dev/null 2>&1; then echo "SKIP: no Docker here"; exit 0; fi
IMAGE="$(sed -n 's/^    image: \(.*library\/nginx.*\)$/\1/p' "$SHOP/compose.yaml")"
NAME="wpshop-cachetest-$$"; WORK="$(mktemp -d)"
cleanup() { docker rm -f "$NAME-edge" "$NAME-kort" "$NAME-wp" >/dev/null 2>&1 || true; docker network rm "$NAME" >/dev/null 2>&1 || true; rm -rf "$WORK"; }
trap cleanup EXIT
fail() { echo "FAIL: $*" >&2; docker logs --tail 5 "$NAME-edge" >&2 || true; exit 1; }

# $request_id is new for every request, so two equal answers come from the cache.
cat >"$WORK/wp.conf" <<'CONF'
pid /tmp/nginx.pid;
events {}
http {
  map $uri $ban { default "no-store, no-cache, must-revalidate"; /mandje/ "no-cache, must-revalidate, max-age=0, no-store, private"; }
  server {
    listen 80;
    default_type text/html;
    location = /download/ { default_type application/pdf; return 200 "nr=$request_id"; }
    location ~ ^/wp-content/.*weg { return 404; }
    location ~ ^/wp-content/.*verzonnen { add_header Cache-Control "no-store, private"; return 200 "nr=$request_id cookie=$http_cookie"; }
    location ~ ^/wp-(content|includes)/ { return 200 "nr=$request_id cookie=$http_cookie"; }
    location = /weg/ { return 404 "nr=$request_id"; }
    location / {
      add_header Cache-Control $ban;
      add_header Set-Cookie "PHPSESSID=$request_id";
      return 200 "nr=$request_id uri=$request_uri cookie=$http_cookie referer=$http_referer forwarded=$http_x_forwarded_host ip=$http_x_real_ip taal=$http_accept_language land=$http_cf_ipcountry length=$http_content_length";
    }
  }
}
CONF
chmod 755 "$WORK"; chmod 644 "$WORK/wp.conf"
docker network create "$NAME" >/dev/null
docker run -d --name "$NAME-wp" --network "$NAME" --network-alias wordpress -v "$WORK/wp.conf:/etc/nginx/nginx.conf:ro" "$IMAGE" >/dev/null
sed 's/proxy_cache_valid 200 8h;/proxy_cache_valid 200 1s;/' "$SHOP/edge/nginx.conf" >"$WORK/kort.conf"; chmod 644 "$WORK/kort.conf"
if cmp -s "$WORK/kort.conf" "$SHOP/edge/nginx.conf"; then fail "the time a page is kept was not found"; fi
start_edge() { # <name> <configuration>
  docker run -d --name "$NAME-$1" --network "$NAME" --user 33:33 --read-only --tmpfs /tmp --tmpfs /var/cache/shop:uid=33,gid=33 \
    -v "$2:/etc/edge/nginx.conf:ro" -v "$SHOP/edge/lettertypen:/etc/edge/lettertypen:ro" -v "$SHOP/edge/toegang-live.conf:/etc/edge/toegang.conf:ro" \
    --entrypoint nginx "$IMAGE" -c /etc/edge/nginx.conf -g 'daemon off;' >/dev/null
  for _ in $(seq 1 20); do docker exec "$NAME-$1" wget -qO /dev/null http://127.0.0.1:8080/edge-healthz 2>/dev/null && break; sleep 0.5; done
}
start_edge edge "$SHOP/edge/nginx.conf"
start_edge kort "$WORK/kort.conf" # the same, but a page is kept for 1 second

ACCEPT='text/html,*/*' BROWSER='Mozilla/5.0 (Windows NT 10.0) Chrome/150'
get() { # <path> [curl options]: headers and body
  docker exec "$NAME-${EDGE:-edge}" curl -s -i -m 10 -H 'Host: shop.example' -H "Accept: $ACCEPT" -A "$BROWSER" "${@:2}" "http://127.0.0.1:8080$1"
}
id() { grep -o 'nr=[0-9a-f]\{32\}' <<<"$1" | tail -n 1; }
own() { # <what> <path> [curl options]: always made for this visitor
  local one two
  one="$(get "${@:2}")"; two="$(get "${@:2}")"
  if grep -qi '^x-shop-cache: *\(HIT\|STALE\|UPDATING\)' <<<"$one$two" || [ "$(id "$one")" = "$(id "$two")" ]; then fail "$1 came from the cache"; fi
}
shared() { # <what> <path> [curl options]: the page of the first visitor
  local answer; answer="$(get "${@:2}")"
  [ "$(id "$answer")" = "$first" ] || fail "$1 did not come from the cache"
  if grep -qi '^set-cookie' <<<"$answer"; then fail "$1 got the session of somebody else"; fi
}

page="$(get '/product/?utm_source=geheim' -H 'CF-IPCountry: US' -b '_ga=geheim; PHPSESSID=geheim' -e 'https://geheim.example/' -H 'X-Forwarded-Host: geheim' -H 'X-Real-IP: geheim' -H 'Accept-Language: geheim' -X GET -d abc)"
first="$(id "$page")"; [ -n "$first" ] || fail "no answer"
if grep -q -e geheim -e length=3 <<<"$page"; then fail "something of the first visitor is in the page"; fi
shared 'the second visitor' /product/
shared 'a visitor with statistics, consent and empty sessions' /product/ -b 'PHPSESSID=x; wp_woocommerce_session_a1=t_1%7C2; yith_ywraq_session_a1=3; _ga=1; _ga_AB=2; sbjs_first=a|b; cookieyes-consent=a:b,c:d'
shared 'a visitor of Clarity and Leadinfo who dismissed the notice' /product/ -b '_clck=a%5E2%5Eg; _clsk=b^1^c; _li_id.1fff=d.1.2; _li_ses.1fff=*; store_noticebadfeaff44b0b24d=hidden'
shared 'a click on an advertisement' '/product/?gclid=1&utm_source=x'
grep -q 'land=NL ' <<<"$page" || fail "a page for everybody is made for the country of the first visitor"
shared 'a visitor from another country' /product/ -H 'CF-IPCountry: DE'
shared 'a client without gzip' /product/ -H 'Accept-Encoding: identity'
echo "ok - one page for every visitor without a cart, with nothing of the first visitor in it"

own 'a visitor with a cart' /product/ -b 'PHPSESSID=x; woocommerce_items_in_cart=1; woocommerce_cart_hash=a'
own 'a quote list' /product/ -b 'yith_ywraq_session_a1=3; yith_ywraq_items_in_raq=1'
own 'a login' /product/ -b '_ga=1; wordpress_logged_in_a1=x'
own 'a login without a space' /product/ -b '_ga=1;wordpress_logged_in_a1=x'
own 'an unknown cookie' /product/ -b 'iets=1'
own 'a cookie that looks known' /product/ -b 'x_ga=1'
own 'a cookie that starts like Clarity' /product/ -b '_clckx=1'
own 'a cart next to Clarity' /product/ -b '_clck=1; woocommerce_items_in_cart=1'
own 'an API key' /product/ -H 'Authorization: Basic eDp5'
own 'a script request' /product/ -H 'X-Requested-With: XMLHttpRequest'
ACCEPT=application/json own 'a request for JSON' /product/
own 'a form' /product/ -d a=b
own 'a filter' '/product/?orderby=price'
own 'a filter behind an advertisement' '/product/?gclid=1&add-to-cart=5'
for path in /winkelwagen/ /checkout-2/ /afrekenen/ /mijn-account/ /my-account-2/ /%77inkelwagen/ /Winkelwagen/ /x/../winkelwagen/ //winkelwagen/ /aanvraag-prijsopgave/ /wp-admin/ /wp-login.php /wp-json/wc/v3/orders /wc-api/x '/?wc-ajax=get_refreshed_fragments' /index.php/winkelwagen/; do
  own "$path" "$path" --path-as-is
  grep -qi '^set-cookie' <<<"$(get "$path" --path-as-is)" || fail "$path loses the session of the visitor"
done
own 'a page that WooCommerce forbids to store' /mandje/
own 'a download' /download/
own 'an error page' /weg/
phone="$(get /product/ -A 'Mozilla/5.0 (iPhone) Mobile Safari')"
[ "$(id "$phone")" != "$first" ] || fail "a phone gets the page of a computer"
# WordPress believes this header before the browser name; a tablet must not put the page of a computer in the place for phones.
shared 'a tablet that asks for the page of a computer' /product/ -A 'Mozilla/5.0 (Linux; Android 16) Chrome/150' -H 'Sec-CH-UA-Mobile: ?0'
echo "ok - cart, account, checkout, login, forms, filters, API and unknown cookies never come from the cache"

kept() { # <path> <seconds, or nothing>
  local answer; answer="$(grep -i '^cache-control: max-age' <<<"$(get "$1")" | tr -dc 0-9 || true)"
  [ "$answer" = "$2" ] || fail "$1 is kept for '$answer' seconds, not '$2'"
}
kept '/wp-content/themes/druco/style.css?ver=1.3.2' 2592000
kept '/wp-includes/js/jquery/jquery.min.js?ver=3.7.1' 2592000
kept /wp-content/uploads/2026/12/a.png.webp 604800
kept '/wp-content/fonts/icons.woff2?w118d' 604800
font=/wp-content/wpshop-lettertypen/outfit-v15-latin.woff2
kept "$font" 2592000
[ "$(docker exec "$NAME-edge" curl -s -o /dev/null -w '%{http_code} %{content_type} %{size_download}' "http://127.0.0.1:8080$font")" = "200 font/woff2 $(stat -c %s "$SHOP/edge/lettertypen/${font##*/}")" ] || fail "nginx does not give the fonts of the first screen"
for path in /wp-content/themes/druco/style.css /wp-content/uploads/weg.png /wp-content/plugins/x/x.php /wp-content/uploads/handleiding.pdf /product/ '/winkelwagen/?x=/wp-content/a.css?ver=1' '/wp-admin/load-styles.php?ver=1'; do kept "$path" ''; done
# An address that looks like a file and is answered by WordPress: not kept, and nothing of the visitor in it.
for path in '/wp-content/verzonnen.png?wc-ajax=get_refreshed_fragments' /wp-content/verzonnen.png '/wp-content/verzonnen.css?ver=1' /wp-content/verzonnen%2Epng /wp-content/uploads/verzonnen '/wp-content/uploads/..%2f..%2fwinkelwagen/' /winkelwagen/x.css '/winkelwagen/a%7C.css' /mijn-account/x.JPG /mijn-account/x.exe /mijn-account/x.tar; do
  kept "$path" ''
  if grep -q 'cookie=.*geheim' <<<"$(get "$path" --path-as-is -b 'woocommerce_items_in_cart=1; x=geheim')"; then fail "$path is made for one visitor"; fi
done
kept '/wp-content/a.png?wc-ajax=get_refreshed_fragments' ''
grep -q 'cookie=.*geheim' <<<"$(get /winkelwagen/ -b 'woocommerce_items_in_cart=1; x=geheim')" || fail "the cart loses the cookies of the visitor"
echo "ok - browsers keep files with a version and pictures, never a page, a script of PHP or an error"

# A page that is removed, moved or made personal must not live on in the cache.
export EDGE=kort
for path in /product/ /oud/ /verhuisd/ /prive/; do get "$path" >/dev/null; done
sed -i 's#^    location / {#    location = /oud/ { return 404; }\n    location = /verhuisd/ { return 301 /nieuw/; }\n    location = /prive/ { add_header Cache-Control private; return 200 persoonlijk; }\n&#' "$WORK/wp.conf"
docker restart -t 1 "$NAME-wp" >/dev/null; sleep 2
grep -q '^HTTP.* 404' <<<"$(get /oud/)" || fail "a removed page is still shown"
grep -q '^HTTP.* 301' <<<"$(get /verhuisd/)" || fail "a moved page is still shown"
grep -q persoonlijk <<<"$(get /prive/)" || fail "a page that became personal is still shown"
echo "ok - a removed, moved or personal page replaces the old one"

docker stop -t 1 "$NAME-wp" >/dev/null
grep -qi '^x-shop-cache: *STALE' <<<"$(get /product/)" || fail "an expired page is not shown while WordPress restarts"
unset EDGE
shared 'a visitor while WordPress restarts' /product/
echo "ok - known pages stay available while WordPress restarts"
echo "all page cache tests passed"
