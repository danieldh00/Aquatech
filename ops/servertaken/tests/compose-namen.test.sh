#!/usr/bin/env bash
# Guards the names `web` resolves. `web` also sits in the shared Docker network of the old stack (the tunnel), where
# every service name of every other stack is an alias too: a bare `app` reached a foreign container on the first
# proef run. So PHP-FPM is reached by its own alias on the stack-internal network `web`, never by a service name.
# Run: bash ops/servertaken/tests/compose-namen.test.sh
set -euo pipefail
OPS="$(cd "$(dirname "$0")/../.." && pwd)"
fail() { echo "not ok - $*"; exit 1; }

upstream="$(grep -E '^\s+APP_UPSTREAM:' "$OPS/compose.yaml" | sed -E 's/.*APP_UPSTREAM:\s*//; s/:[0-9]+$//')"
[ -n "$upstream" ] || fail "APP_UPSTREAM not found in compose.yaml"
grep -q "APP_UPSTREAM=$upstream:9000" "$OPS/docker/web/Dockerfile" || fail "Dockerfile default must match compose.yaml ($upstream)"
python3 - "$OPS" "$upstream" <<'PY' || fail "upstream name check"
import glob, re, sys
ops, upstream = sys.argv[1], sys.argv[2]
services = set()
for path in glob.glob(f"{ops}/compose*.yaml"):
    services |= set(re.findall(r"^  ([a-z][a-z0-9_-]*):\s*$", open(path).read(), re.M))
if upstream in services:
    sys.exit(f"APP_UPSTREAM '{upstream}' is a service name; use an alias of `app` on network web")
app = re.search(r"^  app:\n(.*?)(?=^  [a-z])", open(f"{ops}/compose.yaml").read(), re.M | re.S).group(1)
web = re.search(r"^      web:\n((?:        .*\n)+)", app, re.M)
if not web or not re.search(r"aliases:\s*\[[^]]*\b" + re.escape(upstream) + r"\b(?!-)", web.group(1)):
    sys.exit(f"`app` must carry alias '{upstream}' on network web")
PY
echo "ok - web reaches PHP-FPM by its own alias ($upstream), never by a service name"

# The tunnel's origin (ADR 0155): `hub-edge` carries the name the tunnel points at (hub-web), `web` is only reachable as
# hub-origin. If `web` got hub-web back, a release would again leave the tunnel without an origin (502).
python3 - "$OPS" <<'PY' || fail "edge alias check"
import re, sys
text = open(f"{sys.argv[1]}/compose.yaml").read()
def block(name):
    return re.search(rf"^  {name}:\n(.*?)(?=^  [a-z#]|^volumes:)", text, re.M | re.S).group(1)
if "aliases: [hub-web]" not in block("hub-edge"):
    sys.exit("`hub-edge` must carry alias hub-web")
if "aliases: [hub-web]" in block("web") or "aliases: [hub-origin]" not in block("web"):
    sys.exit("`web` must only be reachable as hub-origin")
if "hub-origin:8080" not in open(f"{sys.argv[1]}/docker/edge/nginx.conf").read():
    sys.exit("edge nginx.conf must proxy to hub-origin:8080")
if re.search(r"depends_on", block("hub-edge")):
    sys.exit("`hub-edge` must not depend on other services")
PY
echo "ok - hub-edge is the tunnel's origin (hub-web) in front of web (hub-origin), without dependencies"
