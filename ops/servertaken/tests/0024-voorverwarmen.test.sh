#!/usr/bin/env bash
# Tests the service that fills the page cache of the WordPress shop (ops/wpshop/edge/voorverwarmen.sh) with the real nginx in front
# of a fake WordPress. Run: bash ops/servertaken/tests/0024-voorverwarmen.test.sh
set -euo pipefail
SHOP="$(cd "$(dirname "$0")/../../wpshop" && pwd)"
if ! docker info >/dev/null 2>&1; then echo "SKIP: no Docker here"; exit 0; fi
IMAGE="$(sed -n 's/^    image: \(.*library\/nginx.*\)$/\1/p' "$SHOP/compose.yaml")"
NAME="wpshop-warmtest-$$"; WORK="$(mktemp -d)"
cleanup() { docker rm -f "$NAME-edge" "$NAME-wp" "$NAME-warm" >/dev/null 2>&1 || true; docker network rm "$NAME" >/dev/null 2>&1 || true; rm -rf "$WORK"; }
trap cleanup EXIT
fail() { echo "FAIL: $*" >&2; docker logs --tail 40 "$NAME-warm" >&2 2>/dev/null || true; exit 1; }

cat >"$WORK/wp.conf" <<'CONF'
pid /tmp/nginx.pid;
events {}
http {
  log_format path 'GEVRAAGD $request_uri';
  access_log /dev/stdout path;
  server {
    listen 80;
    default_type text/html;
    location = /sitemap_index.xml { default_type text/xml; return 200 "<loc>https://shop.example/post-sitemap.xml</loc><loc>https://shop.example/page-sitemap.xml</loc>\n<loc>https://shop.example/product-sitemap.xml</loc><loc>https://shop.example/product-sitemap2.xml</loc>\n<loc>https://shop.example/product_cat-sitemap.xml</loc>"; }
    location = /post-sitemap.xml { default_type text/xml; return 200 "<loc>https://shop.example/nieuws/</loc>"; }
    location = /page-sitemap.xml { default_type text/xml; return 200 "<loc>https://shop.example/</loc>\n<loc>https://shop.example/over-ons/</loc><loc>https://shop.example/winkelwagen/</loc>"; }
    location = /product_cat-sitemap.xml { default_type text/xml; return 200 "<loc>https://shop.example/groep/</loc>"; }
    location = /product-sitemap.xml { default_type text/xml; return 200 "<url><loc>https://shop.example/product/a/</loc><image:loc>https://shop.example/foto/</image:loc></url><loc>https://elders.example/x/</loc><loc>https://shop.example/a b;c/</loc>"; }
    location = /product-sitemap2.xml { default_type text/xml; return 200 "<loc>https://shop.example/product/b%C3%AB/</loc>"; }
    location / { return 200 "nr=$request_id"; }
  }
}
CONF
mkdir "$WORK/cache"; echo '{"last":100,"due":0}' >"$WORK/cache/wijzigingen.json" # as paginacache.php writes it
chmod 755 "$WORK" "$WORK/cache"; chmod 644 "$WORK/wp.conf"
docker network create "$NAME" >/dev/null
docker run -d --name "$NAME-wp" --network "$NAME" --network-alias wordpress -v "$WORK/wp.conf:/etc/nginx/nginx.conf:ro" "$IMAGE" >/dev/null
docker run -d --name "$NAME-edge" --network "$NAME" --network-alias wpshop-edge --user 33:33 --read-only --tmpfs /tmp --tmpfs /var/cache/shop:uid=33,gid=33 \
  -v "$SHOP/edge/nginx.conf:/etc/edge/nginx.conf:ro" -v "$SHOP/edge/toegang-live.conf:/etc/edge/toegang.conf:ro" \
  --entrypoint nginx "$IMAGE" -c /etc/edge/nginx.conf -g 'daemon off;' >/dev/null
for _ in $(seq 1 20); do docker exec "$NAME-edge" wget -qO /dev/null http://127.0.0.1:8080/edge-healthz 2>/dev/null && break; sleep 0.5; done
warm() { # [docker options]: as in compose.live.yaml
  docker rm -f "$NAME-warm" >/dev/null 2>&1 || true
  docker run --name "$NAME-warm" --init --network "$NAME" --user 33:33 --read-only --tmpfs /tmp --memory 32m --cap-drop ALL -e SITE_URL=https://shop.example -e PAUSE=0 -e MAX_LOAD=9999 \
    -v "$SHOP/edge/voorverwarmen.sh:/voorverwarmen.sh:ro" -v "$WORK/cache:/var/cache/shop:ro" --entrypoint sh "$@" "$IMAGE" /voorverwarmen.sh
}
asked() { docker logs "$NAME-wp" 2>/dev/null | sed -n 's/^GEVRAAGD //p' | grep -v sitemap; }
made() { asked | tail -n "+$((seen + 1))"; }
state() { docker exec "$NAME-edge" curl -s -o /dev/null -D - -H 'Host: shop.example' -H 'Accept: text/html' -H 'CF-IPCountry: BE' -A "$2" "http://127.0.0.1:8080$1" | tr -d '\r' | sed -n 's/^X-Shop-Cache: //p'; }

seen=0
warm -e ONCE=1 -e LOOK=0 -e ROUND=1 >/dev/null || fail "the round stopped"
# In this order, first for phones and then for computers. The cart is personal: asked once per kind, never kept.
[ "$(made | paste -sd' ')" = "/ /over-ons/ /winkelwagen/ /groep/ /product/a/ /product/b%C3%AB/ / /over-ons/ /winkelwagen/ /groep/ /product/a/ /product/b%C3%AB/" ] || fail "asked: $(made | paste -sd' ')"
for path in / /over-ons/ /groep/ /product/a/ /product/b%C3%AB/; do
  for browser in 'Mozilla/5.0 (iPhone) Mobile Safari' 'Mozilla/5.0 (Windows NT 10.0) Chrome/150'; do
    [ "$(state "$path" "$browser")" = HIT ] || fail "$path is not ready for $browser"
  done
done
echo "ok - the first visitor of every page gets it from the cache, on a phone and on a computer, from any country"

seen="$(asked | wc -l)"
warm -e ONCE=1 -e LOOK=0 -e ROUND=1 >/dev/null
[ "$(made | sort -u)" = /winkelwagen/ ] || fail "a second round makes pages again: $(made | paste -sd' ')"
echo "ok - a page that is already kept costs WordPress nothing"

# Emptied while it waits for the next round: noticed at the next look.
warm -d -e LOOK=1 -e ROUND=9999 >/dev/null; sleep 4
docker exec "$NAME-edge" find /var/cache/shop/paginas -type f -delete
echo '{"last":200,"due":0}' >"$WORK/cache/wijzigingen.json"
state / 'Mozilla/5.0 (iPhone) Mobile Safari' >/dev/null # a visitor who opens the home page first does not hide it
sleep 5
[ "$(state /product/a/ 'Mozilla/5.0 (Windows NT 10.0) Chrome/150')" = HIT ] || fail "an emptied cache is not filled again"
before="$(date +%s)"; docker stop -t 20 "$NAME-warm" >/dev/null
[ $(($(date +%s) - before)) -lt 10 ] || fail "it does not stop when asked"
echo "ok - fills the cache again soon after it was emptied, and stops at once"

# After a restart of the server WordPress answers later than this service starts.
docker exec "$NAME-edge" find /var/cache/shop/paginas -type f -delete
docker stop -t 1 "$NAME-wp" >/dev/null
warm -d -e LOOK=1 -e ROUND=9999 >/dev/null; sleep 3
docker start "$NAME-wp" >/dev/null; sleep 16
[ "$(state /product/a/ 'Mozilla/5.0 (Windows NT 10.0) Chrome/150')" = HIT ] || fail "it does not try again when WordPress starts later"
echo "ok - tries again when WordPress starts later"

# A busy server: visitors and the Hub go first. One page is made, then it waits.
docker exec "$NAME-edge" find /var/cache/shop/paginas -type f -delete
seen="$(asked | wc -l)"
warm -d -e MAX_LOAD=0 >/dev/null; sleep 4
[ "$(made | wc -l)" -le 2 ] || fail "it does not wait while the server is busy"
echo "ok - waits while the server is busy"
echo "all tests of filling the page cache passed"
