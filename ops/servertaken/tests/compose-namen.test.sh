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
# The two sets of an update (ADR 0190): every name between web, app and ssr ends in the set.
slot='-${HUB_SLOT:-a}'
[ "${upstream%"$slot"}" != "$upstream" ] || fail "APP_UPSTREAM must end in $slot, or web of one version reaches the PHP of the other"
grep -qF "INERTIA_SSR_URL: http://hub-ssr$slot:13714" "$OPS/compose.yaml" || fail "INERTIA_SSR_URL must name the set"
grep -qF "aliases: ['hub-ssr$slot']" "$OPS/compose.yaml" || fail "ssr must carry the name of its set"
[ "$(grep -c '^    labels: \*slot$' "$OPS/compose.yaml")" = 3 ] || fail "app, ssr and web must carry the label of their set"
grep -q "APP_UPSTREAM=${upstream%"$slot"}-a:9000" "$OPS/docker/web/Dockerfile" || fail "Dockerfile default must match compose.yaml ($upstream)"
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
if not web or f"aliases: ['{upstream}']" not in web.group(1):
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
if "aliases: [hub-web]" in block("web") or "aliases: ['hub-origin-${HUB_SLOT:-a}']" not in block("web"):
    sys.exit("`web` must only be reachable as hub-origin")
conf = open(f"{sys.argv[1]}/docker/edge/switch.conf").read()
if not all(f"set $origin http://hub-origin-{slot}:8080;" in conf for slot in "ab") or "if (-f /etc/edge-slot/b)" not in conf:
    sys.exit("edge switch.conf must choose between hub-origin-a and hub-origin-b with the file b")
if "/../edge:/etc/edge-slot:ro" not in block("hub-edge"):
    sys.exit("`hub-edge` must see the file that chooses the set")
if re.search(r"depends_on", block("hub-edge")):
    sys.exit("`hub-edge` must not depend on other services")
PY
echo "ok - hub-edge is the tunnel's origin (hub-web) in front of web (hub-origin), without dependencies"
