#!/usr/bin/env bash
# Guards what Docker gives the background services (Melding: TAK-0386): Bewaking runs in the scheduler, so it needs the
# host status read only in both database modes, and the queue needs time to finish its job at an update. It also keeps
# the upload limit of nginx and PHP equal.
# Run: bash ops/servertaken/tests/compose-bewaking.test.sh
set -euo pipefail
OPS="$(cd "$(dirname "$0")/../.." && pwd)"
fail() { echo "not ok - $*"; exit 1; }

python3 - "$OPS" <<'PY' || fail "compose check"
import re, sys
ops = sys.argv[1]
def block(file, name):
    found = re.search(rf"^  {name}:\n((?:    .*\n|\s*\n)+)", open(f"{ops}/{file}").read(), re.M)
    return found.group(1) if found else ""
for file in ("compose.db.yaml", "compose.naast-oud.yaml"):
    scheduler = block(file, "scheduler")
    if "UPDATE_STATUS_DIR: /update/status" not in scheduler:
        sys.exit(f"{file}: scheduler has no UPDATE_STATUS_DIR")
    if not re.search(r"^      - \S+/status:/update/status:ro$", scheduler, re.M):
        sys.exit(f"{file}: scheduler does not mount update/status read only")
    if "/update/request" in scheduler:
        sys.exit(f"{file}: scheduler must not be able to file requests for the host")
grace = re.search(r"^    stop_grace_period: (\d+)s$", block("compose.yaml", "queue"), re.M)
if not grace or int(grace.group(1)) < 60:
    sys.exit("compose.yaml: queue needs stop_grace_period of at least 60s")
# The image stops with SIGQUIT and entrypoint.sh traps TERM: without this every update waits the whole grace period.
if not re.search(r"^    stop_signal: SIGTERM$", block("compose.yaml", "queue"), re.M):
    sys.exit("compose.yaml: queue needs stop_signal SIGTERM")
if not re.search(r"^    init: true$", block("compose.yaml", "ssr"), re.M):
    sys.exit("compose.yaml: ssr needs init: true (node as PID 1 ignores the stop signal)")
PY
echo "ok - the scheduler reads the host status and the queue may finish its job"

nginx="$(sed -nE 's/^client_max_body_size ([0-9]+)m;$/\1/p' "$OPS/docker/web/laravel-fastcgi.conf")"
php="$(sed -nE 's/^post_max_size = ([0-9]+)M$/\1/p' "$OPS/docker/app/php.ini")"
[ -n "$nginx" ] && [ "$nginx" = "$php" ] || fail "upload limit differs: nginx ${nginx:-?} MB, PHP ${php:-?} MB"
echo "ok - nginx and PHP accept the same upload size ($nginx MB)"
