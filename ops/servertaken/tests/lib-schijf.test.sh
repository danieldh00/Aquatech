#!/usr/bin/env bash
# Tests require_disk/make_room of lib.sh with a fake `df` and `docker`. Run: bash ops/servertaken/tests/lib-schijf.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin"
# df: free GB from $WORK/used (as 1K blocks), and a prune raises it to $WORK/after when that file exists.
# The disk is 100 GB, so the percentage is the same number (5 GB free = 95% used): 20% of it is not the bound any more.
cat >"$WORK/bin/df" <<SH
#!/usr/bin/env bash
free="\$(cat "$WORK/used")"
printf 'Filesystem 1K-blocks Used Available Use%% Mounted\n/dev/x 104857600 %s %s %s%% /\n' "\$(( (100 - free) * 1048576 ))" "\$(( free * 1048576 ))" "\$(( 100 - free ))"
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

# 10 GB free on a 100 GB disk (10%): above the 8 GB bound, so no refusal and no prune (the old 20% rule refused).
echo 10 >"$WORK/used"; rm -f "$WORK/docker.log"
require_disk /x >/dev/null
[ ! -e "$WORK/docker.log" ] || fail "10 GB free: above the bound, nothing must be pruned"

echo 5 >"$WORK/used"; echo 12 >"$WORK/after"
require_disk /x >"$WORK/out"
grep -q "image prune -f" "$WORK/docker.log" || fail "dangling images not pruned"
grep -q "builder prune -f" "$WORK/docker.log" || fail "build cache not pruned"
! grep -qE "volume|container|system|prune -a" "$WORK/docker.log" || fail "prune touched more than dangling images and build cache"
grep -q "vrij na opruimen" "$WORK/out" || fail "usage before/after not logged"

echo 5 >"$WORK/used"; rm -f "$WORK/after"
( require_disk /x ) >"$WORK/out" 2>&1 && fail "still full: must refuse" || true
grep -q "minder dan 8 GB vrij" "$WORK/out" || fail "no clear message when still full"
grep -q "ook na opruimen" "$WORK/out" || fail "no clear message when still full"

# The bound can be raised per call.
echo 10 >"$WORK/used"; rm -f "$WORK/after"
( REQUIRE_DISK_MIN_GB=20 require_disk /x ) >"$WORK/out" 2>&1 && fail "below a raised bound: must refuse" || true
grep -q "minder dan 20 GB vrij" "$WORK/out" || fail "raised bound not in the message"
echo "ok lib-schijf"
