#!/usr/bin/env bash
# Tests servertaak 0027 (choose the way out) and the files of EGRESS=test, with a fake docker and a fake 0002.
# Run: bash ops/servertaken/tests/0027.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"; SRC="$(cd "$HERE/../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" CALLS="$WORK/calls"
OPS="$WORK/ops"; ENV_FILE="$HUB_ROOT/hub-test/.env"
mkdir -p "$WORK/bin" "$OPS/servertaken" "$HUB_ROOT/hub-test" "$HUB_ROOT/hub-prod"
cp "$SRC"/servertaken/{lib,0027-uitgang-kiezen}.sh "$OPS/servertaken/"
printf '#!/usr/bin/env bash\necho "0002 $* $(grep ^EGRESS= "$HUB_ROOT/hub-test/.env")" >>"$CALLS"\n[ ! -e "$HUB_ROOT/fail" ]\n' >"$OPS/servertaken/0002-stack-bijwerken.sh"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "docker $*" >>"$CALLS"\n' >"$WORK/bin/docker"
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" "$CALLS" >&2 2>/dev/null || true; exit 1; }
start() { printf 'STACK_NAME=hub-test\nDB_MODE=eigen\nEGRESS=%s\nMAIL_MAILER=graph\nAPP_URL=https://x.example\n' "$1" >"$ENV_FILE"; chmod 600 "$ENV_FILE"; : >"$CALLS"; }
run() { bash "$OPS/servertaken/0027-uitgang-kiezen.sh" "$@" >"$WORK/out" 2>&1; }
refuses() { local msg="$1" before; shift; before="$(sha256sum "$ENV_FILE")"
  if run "$@"; then fail "should refuse: $msg"; fi
  grep -q "$msg" "$WORK/out" || fail "wrong error for: $msg"
  [ "$(sha256sum "$ENV_FILE")" = "$before" ] && [ ! -s "$CALLS" ] || fail "a refused run changes nothing: $msg"; }

start dicht
refuses 'alleen voor hub-test' hub-prod --test
refuses 'onbekende optie' hub-test --open
refuses 'geen geldig mailadres' hub-test --test 'x@example.test
EGRESS=open'
refuses 'hoort alleen bij --test' hub-test --dicht x@example.test
start open; refuses "staat op 'open'" hub-test --test
sed -i '/^EGRESS=/d' "$ENV_FILE"; refuses "staat op 'open'" hub-test --dicht
start dicht; sed -i 's/=eigen/=bestaand/' "$ENV_FILE"; refuses 'eigen database' hub-test --test
start dicht; run hub-test && grep -q 'hub-test: dicht' "$WORK/out" && [ ! -s "$CALLS" ] || fail "without an option it only shows the state"
echo "ok - refuses production, an open way out and unknown options; shows the state without changing it"

run hub-test --test tester@example.test || fail "--test"
grep -qx '0002 hub-test --force EGRESS=test' "$CALLS" || fail "restarts through 0002 with the new choice"
for line in EGRESS=test MAIL_MAILER=log MAIL_SETTINGS_WIN=false TESTSTAND_MAIL_TO=tester@example.test APP_URL=https://x.example; do
  [ "$(grep -cx "$line" "$ENV_FILE")" = 1 ] || fail "$line in .env"
done
if grep -q graph "$ENV_FILE"; then fail "no second mailer line"; fi
[ "$(stat -c %a "$ENV_FILE")" = 600 ] || fail ".env stays private"
: >"$CALLS"; before="$(sha256sum "$ENV_FILE")"; run hub-test --test || fail "a second run"
[ "$(sha256sum "$ENV_FILE")" = "$before" ] && ! grep -q '^0002' "$CALLS" || fail "a second run changes nothing and keeps the address"
grep -q 'compose.uitgang-test.yaml.* up -d uitgang app queue scheduler' "$CALLS" || fail "a second run repairs a run that was cut off"
run hub-test --dicht && grep -qx EGRESS=dicht "$ENV_FILE" && grep -qx TESTSTAND_MAIL_TO= "$ENV_FILE" || fail "--dicht closes it again"
echo "ok - opens only by choice and closes again"

start dicht; before="$(sha256sum "$ENV_FILE")"; touch "$HUB_ROOT/fail"
if run hub-test --test; then fail "a failed start must show"; fi
[ "$(sha256sum "$ENV_FILE")" = "$before" ] || fail "old choice back after a failed start"
grep -q 'compose.uitgang-dicht.yaml.* up -d uitgang' "$CALLS" || fail "the old way out runs again"
[ -z "$(find "$HUB_ROOT/hub-test" -name '.env?*')" ] || fail "no copies of .env left behind"
echo "ok - a failed start puts the old choice back"

# Every host of the normal way out is either in the test list or left out here on purpose. Search Console and Clarity
# give figures of the live website, and Clarity answers only 10 questions a day: a test stand would use those up.
hosts() { sed -n '/map \$ssl_preread_server_name/,/}/p' "$1" | awk '$2 ~ /:443;$/ {print $1}' | sort; }
left_out='accounts.google.com eaccountingapi.vismaonline.com fcm.googleapis.com hc-ping.com hooks.slack.com identity.vismaonline.com oauth2.googleapis.com searchconsole.googleapis.com updates.push.services.mozilla.com web.push.apple.com ws.api.general-overnight.com wsshipper.dpd.nl www.clarity.ms www.googleapis.com '
[ "$(comm -23 <(hosts "$SRC/docker/web/egress.conf") <(hosts "$SRC/docker/web/egress.test.conf") | tr '\n' ' ')" = "$left_out" ] || fail "choose for every host whether a test stand may reach it"
[ -z "$(comm -13 <(hosts "$SRC/docker/web/egress.conf") <(hosts "$SRC/docker/web/egress.test.conf"))" ] || fail "no host that the normal way out does not have"
grep -q '^        default  *127.0.0.1:9;$' "$SRC/docker/web/egress.test.conf" || fail "everything else goes nowhere"
file="$SRC/compose.uitgang-test.yaml"
grep -q 'egress.test.conf:/etc/nginx/egress.conf:ro' "$file" || fail "compose mounts the list"
for line in "MAIL_MAILER: log" "MAIL_SETTINGS_WIN: 'false'" "TESTSTAND: 'aan'"; do
  sed -n '/^  app:/,/^  queue:/p' "$file" | grep -qxF "      $line" || fail "app has $line"
done
for service in queue scheduler; do
  grep -A1 -x "  $service:" "$file" | grep -qxF '    environment: *teststand' || fail "$service is the same test stand as app"
done
compose_for() { ( source "$OPS/servertaken/lib.sh"; use_stack hub-test; compose ps ) >"$WORK/out" 2>&1; }
start test; compose_for || fail "compose with EGRESS=test"
grep -q 'compose.uitgang-test.yaml' "$CALLS" && ! grep -q 'uitgang-dicht' "$CALLS" || fail "lib.sh adds the file of the test stand"
start alles; if compose_for; then fail "an unknown choice"; fi
echo "ok - only services for testing are reachable, and app, queue and scheduler are a test stand"
echo "all 0027 tests passed"
