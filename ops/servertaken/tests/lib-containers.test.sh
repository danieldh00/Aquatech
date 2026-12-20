#!/usr/bin/env bash
# Tests container_health_json and the `containers` field of write_update_status (lib.sh) with a fake `docker`.
# Run: bash ops/servertaken/tests/lib-containers.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin"
# docker ps: two ids for the stack's project label; docker inspect: one line per id from $WORK/inspect.
cat >"$WORK/bin/docker" <<SH
#!/usr/bin/env bash
case "\$1" in
  ps) [[ "\$*" == *"label=com.docker.compose.project=hub-prod"* ]] && printf 'aaa\nbbb\n' ;;
  inspect) cat "$WORK/inspect" ;;
esac
exit 0
SH
chmod +x "$WORK/bin/docker"
export PATH="$WORK/bin:$PATH" HUB_ROOT="$WORK/root"
# shellcheck source=../lib.sh
source "$HERE/../lib.sh"
fail() { echo "FAIL: $*" >&2; exit 1; }

use_stack hub-prod
printf 'app 2 true\nqueue 0 false\n' >"$WORK/inspect"
[ "$(container_health_json)" = '[{"name":"app","restarts":2,"oom":true},{"name":"queue","restarts":0,"oom":false}]' ] || fail "list: $(container_health_json)"

# Odd names and counts are left out; an unknown oom value is false.
printf 'Bad Name 1 false\nweb x false\nscheduler 1 maybe\n' >"$WORK/inspect"
[ "$(container_health_json)" = '[{"name":"scheduler","restarts":1,"oom":false}]' ] || fail "cleaning: $(container_health_json)"

# Nothing from Docker: an empty list, still valid JSON in status.json.
: >"$WORK/inspect"
[ "$(container_health_json)" = '[]' ] || fail "empty: $(container_health_json)"
mkdir -p "$STACK_DIR/update/status"
printf 'web 3 false\n' >"$WORK/inspect"
write_update_status aaaaaaa bbbbbbb master
node -e 'const s = JSON.parse(require("fs").readFileSync(process.argv[1], "utf8")); if (s.containers[0].name !== "web" || s.containers[0].restarts !== 3) process.exit(1)' "$STACK_DIR/update/status/status.json" \
  || fail "status.json: $(cat "$STACK_DIR/update/status/status.json")"
echo "ok lib-containers"
