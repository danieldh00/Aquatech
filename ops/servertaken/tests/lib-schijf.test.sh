#!/usr/bin/env bash
# Tests require_disk/make_room of lib.sh with a fake `df` and `docker`. Run: bash ops/servertaken/tests/lib-schijf.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin"
# df: used percentage from $WORK/used, and a prune lowers it to $WORK/after when that file exists.
cat >"$WORK/bin/df" <<SH
#!/usr/bin/env bash
printf 'Filesystem 1K-blocks Used Available Use%% Mounted\n/dev/x 100 1 1 %s%% /\n' "\$(cat "$WORK/used")"
SH
cat >"$WORK/bin/docker" <<SH
#!/usr/bin/env bash
echo "\$*" >>"$WORK/docker.log"
[ -e "$WORK/after" ] && cp "$WORK/after" "$WORK/used"
exit 0
SH
chmod +x "$WORK/bin/df" "$WORK/bin/docker"
export PATH="$WORK/bin:$PATH"
# shellcheck source=../lib.sh
source "$HERE/../lib.sh"

fail() { echo "FAIL: $*" >&2; exit 1; }

echo 50 >"$WORK/used"; rm -f "$WORK/docker.log"
require_disk /x >/dev/null
[ ! -e "$WORK/docker.log" ] || fail "enough space: nothing must be pruned"

echo 81 >"$WORK/used"; echo 60 >"$WORK/after"
require_disk /x >"$WORK/out"
grep -q "image prune -f" "$WORK/docker.log" || fail "dangling images not pruned"
grep -q "builder prune -f" "$WORK/docker.log" || fail "build cache not pruned"
! grep -qE "volume|container|system|prune -a" "$WORK/docker.log" || fail "prune touched more than dangling images and build cache"
grep -q "81% vrij\|19% vrij" "$WORK/out" || grep -q "vrij na opruimen" "$WORK/out" || fail "usage before/after not logged"

echo 81 >"$WORK/used"; rm -f "$WORK/after"
( require_disk /x ) >"$WORK/out" 2>&1 && fail "still full: must refuse" || true
grep -q "ook na opruimen" "$WORK/out" || fail "no clear message when still full"
echo "ok lib-schijf"
