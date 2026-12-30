#!/bin/sh
# Fills the page cache of nginx after it was emptied, so a visitor does not wait for WordPress to make the page. Runs as the
# service `voorverwarmen` of the live shop (compose.live.yaml), in the image of nginx. It only asks for public pages, one at a time,
# the way a new visitor does; a page that is already kept costs WordPress nothing.
# Order: home, pages, categories, products; all for phones first (the slowest visitors), then for computers.
set -u
EDGE="${EDGE:-http://wpshop-edge:8080}"
HOST="${SITE_URL#https://}"; HOST="${HOST%%/*}"
PAUSE="${PAUSE:-1}"            # seconds of rest after a page WordPress had to make
LOOK="${LOOK:-60}"             # seconds between two looks whether the cache was emptied
ROUND="${ROUND:-15}"           # looks before the next full round: finds single pages that were removed or got too old
MAX_LOAD="${MAX_LOAD:-$(nproc)}"
LOADAVG="${LOADAVG:-/proc/loadavg}"
CHANGES="${CHANGES:-/var/cache/shop/wijzigingen.json}"
LIST=/tmp/paginas
PHONE='Mozilla/5.0 (Linux; Android 16) AppleWebKit/537.36 Chrome/150 Mobile Safari/537.36 wpshop-voorverwarmen'
DESKTOP='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/150 Safari/537.36 wpshop-voorverwarmen'

ask() { curl -s -m 120 -H "Host: $HOST" "$@"; }
# HIT, MISS, EXPIRED, ...; nothing when nginx never keeps this page or does not answer.
state() { # <path> <browser>
  ask -o /dev/null -D - -A "$2" -H 'Accept: text/html' "$EDGE$1" | tr -d '\r' | sed -n 's/^[Xx]-[Ss]hop-[Cc]ache: *//p'
}
list_pages() { # the addresses in the sitemaps, without the host
  echo /
  for kind in page product_cat product; do
    ask "$EDGE/sitemap_index.xml" | grep -o "/$kind-sitemap[0-9]*\.xml" | sort -u | while read -r map; do
      ask "$EDGE$map" | grep -o '<loc>[^<]*</loc>' | sed -n "s#^<loc>https\{0,1\}://$HOST\(/[A-Za-z0-9%/._~-]*\)</loc>\$#\1#p"
    done
  done | grep -vx /
}
# Visitors and the Hub go first.
wait_for_room() {
  while [ "$(cut -d. -f1 "$LOADAVG")" -ge "$MAX_LOAD" ]; do sleep 10; done
}
# paginacache.php writes there when it last emptied everything. A visitor cannot change that, unlike the state of a page.
last_emptied() { sed -n 's/.*"last":\([0-9]*\).*/\1/p' "$CHANGES" 2>/dev/null; }
seen=""
# An empty answer: never emptied yet, or just being written. The next look tells.
emptied() { now="$(last_emptied)"; [ -n "$now" ] && [ "$now" != "$seen" ]; }

round() { # 1 = emptied on the way, so start again with the pages that matter most
  local made=0 path browser
  for browser in "$PHONE" "$DESKTOP"; do
    while read -r path <&3; do
      case "$(state "$path" "$browser")" in
        MISS | EXPIRED | BYPASS)
          made=$((made + 1)); sleep "$PAUSE"; wait_for_room
          if [ $((made % 20)) = 0 ] && emptied; then return 1; fi ;;
      esac
    done 3<"$LIST"
  done
  echo "ronde klaar: $(wc -l <"$LIST") pagina's, $made keer gemaakt"
}

trap 'exit 0' TERM INT QUIT # the image of nginx stops with QUIT
while :; do
  seen="$(last_emptied)"
  list_pages >"$LIST"
  # No sitemap: WordPress is still starting (after a restart of the server, for example).
  if [ "$(wc -l <"$LIST")" -le 1 ]; then
    echo 'de shop geeft nog geen lijst met pagina'"'"'s; straks opnieuw'
    if [ -n "${ONCE:-}" ]; then exit 1; fi
    sleep "$LOOK" & wait $!; continue
  fi
  if round; then
    looks=0
    while [ "$looks" -lt "$ROUND" ]; do
      sleep "$LOOK" & wait $!
      looks=$((looks + 1))
      if emptied; then break; fi
    done
  else
    echo 'de cache is tussendoor geleegd; opnieuw vanaf de homepage'
    sleep "$PAUSE"
  fi
  if [ -n "${ONCE:-}" ]; then exit 0; fi
done
