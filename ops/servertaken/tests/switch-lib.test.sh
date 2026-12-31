#!/usr/bin/env bash
# What switch-lib.sh keeps and removes after a run that was cut off (ADR 0190), with a fake `docker` that holds a list of containers.
# The switch itself is tested with real containers in ops/switch-test.sh. Run: bash ops/servertaken/tests/switch-lib.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
fail() { echo "FAIL: $*" >&2; exit 1; }
pass() { echo "ok - $*"; }

# $LIST: one container per line, oldest first: <id> <service> <set or -> <health>. Removed ones are logged in $WORK/removed.
export LIST="$WORK/list" REMOVED="$WORK/removed"
mkdir -p "$WORK/bin" "$WORK/stack"
cat >"$WORK/bin/docker" <<'SH2'
#!/usr/bin/env bash
case "$1" in
  ps) for a in "$@"; do case "$a" in label=com.docker.compose.service=*) service="${a##*=}" ;; esac; done
    awk -v s="$service" '$2 == s { print $1 }' "$LIST" | tac ;;
  inspect) line="$(grep "^${*: -1} " "$LIST")" || exit 1; read -r _ _ slot health <<<"$line"
    case "$*" in *Health*) echo "$health" ;; *slot*) [ "$slot" = - ] && echo || echo "$slot" ;; esac ;;
  rm) id="${*: -1}"; if grep -q "^$id " "$LIST"; then echo "$id" >>"$REMOVED"; sed -i "/^$id /d" "$LIST"; fi ;;
esac
SH2
chmod +x "$WORK/bin/docker"; export PATH="$WORK/bin:$PATH"

# leftovers <recorded set or -> <containers>: runs remove_leftovers and prints what stays, on one line.
leftovers() {
  rm -rf "$WORK/stack/edge" "$REMOVED"; mkdir -p "$WORK/stack/edge"; : >"$REMOVED"
  [ "$1" = - ] || printf '%s\n' "$1" >"$WORK/stack/edge/slot"
  printf '%s\n' "$2" >"$LIST"
  STACK=hub-test STACK_DIR="$WORK/stack" bash -euo pipefail -c 'source "$0/lib.sh"; source "$0/switch-lib.sh"; remove_leftovers' "$HERE/.." >"$WORK/out" 2>&1 \
    || { cat "$WORK/out" >&2; fail "remove_leftovers"; }
  awk '{ print $1 }' "$LIST" | paste -sd ' '
}
check() { [ "$1" = "$2" ] || fail "$3: stays '$1', must be '$2'"; pass "$3"; }

old=$'web1 web - healthy\napp1 app - healthy\nssr1 ssr - healthy\nedge1 hub-edge - healthy'
check "$(leftovers - "$old"$'\nweb2 web a healthy\napp2 app a healthy\nssr2 ssr a healthy\nedge2 hub-edge - healthy')" "web1 app1 ssr1 edge1" \
  "a first switch that was cut off keeps the old containers and the edge that knows them"
[ "$(head -n1 "$REMOVED")" = edge2 ] || fail "the edge that points at the new set goes before that set"
pass "the edge that points at the new set goes first"

labelled=$'web1 web a healthy\napp1 app a healthy\nssr1 ssr a healthy\nedge1 hub-edge - healthy'
check "$(leftovers - "$labelled")" "web1 app1 ssr1 edge1" "containers with a set name but without a recorded set stay"
check "$(leftovers - "${labelled// a / b }")" "web1 app1 ssr1 edge1" "the same for set b"
[ -e "$WORK/stack/edge/b" ] && grep -qx HUB_SLOT=b "$WORK/stack/slot.env" || fail "the edge and compose follow set b"

check "$(leftovers b $'web1 web a healthy\napp1 app a healthy\nweb2 web b healthy\napp2 app b healthy\nedge1 hub-edge - healthy\nedge2 hub-edge - healthy')" \
  "web2 app2 edge2" "after a complete switch the recorded set and the newest edge stay"
check "$(leftovers a $'web1 web a healthy\nweb2 web b healthy\nedge1 hub-edge - healthy\nedge2 hub-edge - starting')" "web1 edge1" \
  "an edge that does not work yet never replaces the one that does"
echo "all switch-lib tests passed"
