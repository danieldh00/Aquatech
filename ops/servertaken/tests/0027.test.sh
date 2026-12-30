#!/usr/bin/env bash
# Tests servertaak 0027 (choose the way out) and the files of EGRESS=microsoft, with a fake docker and a fake 0002.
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
refuses 'alleen voor hub-test' hub-prod --microsoft
refuses 'onbekende optie' hub-test --open
start open; refuses "staat op 'open'" hub-test --microsoft
sed -i '/^EGRESS=/d' "$ENV_FILE"; refuses "staat op 'open'" hub-test --dicht
start dicht; sed -i 's/=eigen/=bestaand/' "$ENV_FILE"; refuses 'eigen database' hub-test --microsoft
start dicht; run hub-test && grep -q 'hub-test: dicht' "$WORK/out" && [ ! -s "$CALLS" ] || fail "without an option it only shows the state"
echo "ok - refuses production, an open way out and unknown options; shows the state without changing it"

run hub-test --microsoft || fail "--microsoft"
grep -qx '0002 hub-test --force EGRESS=microsoft' "$CALLS" || fail "restarts through 0002 with the new choice"
for line in EGRESS=microsoft MAIL_MAILER=log MAIL_SETTINGS_WIN=false APP_URL=https://x.example; do
  [ "$(grep -cx "$line" "$ENV_FILE")" = 1 ] || fail "$line in .env"
done
if grep -q graph "$ENV_FILE"; then fail "no second mailer line"; fi
[ "$(stat -c %a "$ENV_FILE")" = 600 ] || fail ".env stays private"
: >"$CALLS"; run hub-test --microsoft && [ ! -s "$CALLS" ] || fail "a second run does nothing"
run hub-test --dicht && grep -qx EGRESS=dicht "$ENV_FILE" || fail "--dicht closes it again"
echo "ok - opens only by choice, mail stays in the log, and closes again"

start dicht; before="$(sha256sum "$ENV_FILE")"; touch "$HUB_ROOT/fail"
if run hub-test --microsoft; then fail "a failed start must show"; fi
[ "$(sha256sum "$ENV_FILE")" = "$before" ] || fail "old choice back after a failed start"
grep -q 'compose.uitgang-dicht.yaml.* up -d uitgang' "$CALLS" || fail "the old way out runs again"
[ -z "$(find "$HUB_ROOT/hub-test" -name '.env?*')" ] || fail "no copies of .env left behind"
echo "ok - a failed start puts the old choice back"

# The files of the choice: exactly two hosts, and no container can send mail.
hosts="$(sed -n '/map \$ssl_preread_server_name/,/}/p' "$SRC/docker/web/egress.microsoft.conf" | awk '$2 ~ /:443;$/ {print $1}' | sort | tr '\n' ' ')"
[ "$hosts" = 'graph.microsoft.com login.microsoftonline.com ' ] || fail "only the two hosts of Microsoft: $hosts"
grep -q '^        default  *127.0.0.1:9;$' "$SRC/docker/web/egress.microsoft.conf" || fail "everything else goes nowhere"
file="$SRC/compose.uitgang-microsoft.yaml"
grep -q 'egress.microsoft.conf:/etc/nginx/egress.conf:ro' "$file" || fail "compose mounts the list"
for service in app queue scheduler; do
  part="$(sed -n "/^  $service:/,/^  [a-z]*:\$/p" "$file")"
  grep -q 'MAIL_MAILER: log' <<<"$part" && grep -q "MAIL_SETTINGS_WIN: 'false'" <<<"$part" || fail "$service keeps mail in the log"
done
compose_for() { ( source "$OPS/servertaken/lib.sh"; use_stack hub-test; compose ps ) >"$WORK/out" 2>&1; }
start microsoft; compose_for || fail "compose with EGRESS=microsoft"
grep -q 'compose.uitgang-microsoft.yaml' "$CALLS" && ! grep -q 'uitgang-dicht' "$CALLS" || fail "lib.sh adds the file of Microsoft"
start alles; if compose_for; then fail "an unknown choice"; fi
echo "ok - only Microsoft is reachable and app, queue and scheduler keep mail in the log"
echo "all 0027 tests passed"
