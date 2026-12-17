#!/bin/sh
# Median time to first byte of shop pages on a live server, to compare the old and the new path.
# Usage: scripts/shop-ssr/meting/ttfb.sh https://shop.example [runs] [path ...]
# Run it with the page's switch off (old page), then on (new page); /test/... paths always draw the new page.
# Default paths: /zoeken/?q=slang and /test/zoeken/?q=slang (the same page, old or new depending on the switch, and always new).
set -eu
base="${1:?base url, e.g. https://shop.example}"
runs="${2:-20}"
[ "$#" -ge 2 ] && shift 2 || shift "$#"
[ "$#" -gt 0 ] || set -- '/zoeken/?q=slang' '/test/zoeken/?q=slang'
for path in "$@"; do
  times="$(i=0; while [ "$i" -lt "$runs" ]; do curl -s -o /dev/null -w '%{time_starttransfer}\n' "$base$path"; i=$((i + 1)); done | sort -n)"
  median="$(printf '%s\n' "$times" | sed -n "$(( (runs + 1) / 2 ))p")"
  printf '%s\t%s ms (median of %s)\n' "$path" "$(awk "BEGIN { printf \"%.1f\", $median * 1000 }")" "$runs"
done
