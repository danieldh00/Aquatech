#!/usr/bin/env bash
# Tests remove_unused_hub_images of lib.sh with a fake `docker`. Run: bash ops/servertaken/tests/lib-images.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_LOG="$WORK/calls"
mkdir -p "$WORK/bin" "$HUB_ROOT/hub-prod" "$HUB_ROOT/hub-proef"
echo "APP_IMAGE=ghcr.io/x/app@sha256:cur" >"$HUB_ROOT/hub-prod/images.env"
echo "APP_IMAGE=ghcr.io/x/app@sha256:old" >"$HUB_ROOT/hub-prod/images.prev.env"
echo "APP_IMAGE=ghcr.io/x/app@sha256:proef" >"$HUB_ROOT/hub-proef/images.env"
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_LOG"
case "$1 $2" in
  "image ls") printf 'sha256:i1 <none> sha256:cur\nsha256:i2 <none> sha256:old\nsha256:i3 <none> sha256:proef\nsha256:i4 <none> sha256:stale1\nsha256:i5 <none> sha256:stale2\nsha256:i6 prev-hub-prod sha256:p\nsha256:i7 <none> sha256:running\n' ;;
  "ps -aq") echo c1 ;;
  "inspect --format") echo sha256:i7 ;;
esac
exit 0
SH
chmod +x "$WORK/bin/docker"; export PATH="$WORK/bin:$PATH"
# shellcheck source=../lib.sh
source "$HERE/../lib.sh"
fail() { echo "FAIL: $*" >&2; exit 1; }

remove_unused_hub_images ghcr.io/x/app >"$WORK/out"
for id in i4 i5; do grep -q "^rmi sha256:$id$" "$FAKE_LOG" || fail "stale image $id must go"; done
for id in i1 i2 i3 i6 i7; do ! grep -q "^rmi sha256:$id$" "$FAKE_LOG" || fail "image $id must stay (current, previous, other stack, prev tag, in use)"; done
! grep -qE "^rmi .*-f|prune" "$FAKE_LOG" || fail "never force or prune"
grep -q "verwijderd: 2" "$WORK/out" || fail "count not logged"
echo "ok lib-images"
