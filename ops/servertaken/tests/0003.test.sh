#!/usr/bin/env bash
# Tests servertaak 0003 (proefomgeving verversen) with fake `docker`, `systemctl` and `id` on PATH.
# Run: bash ops/servertaken/tests/0003.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASKS="$(cd "$HERE/.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units"
export MEMINFO="$WORK/meminfo"
STACK_DIR="$HUB_ROOT/hub-proef"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/secrets" "$WORK/bin" "$FAKE_STATE" \
  "$OLD_APP_DIR/secrets" "$OLD_APP_DIR/update/status" "$OLD_APP_DIR/update/request" "$SYSTEMD_DIR"
cp "$TASKS"/*.sh "$STACK_DIR/repo/ops/servertaken/"
TASK="$STACK_DIR/repo/ops/servertaken/0003-proef-verversen.sh"
for name in app_key db_migrate_password db_app_password db_superuser_password; do echo secret >"$STACK_DIR/secrets/$name"; done
echo masterkey >"$OLD_APP_DIR/secrets/master-key"
cat >"$STACK_DIR/.env" <<'ENV'
STACK_NAME=hub-proef
IMAGE_CHANNEL=master
APP_IMAGE_REPO=ghcr.io/x/app
WEB_IMAGE_REPO=ghcr.io/x/web
APP_URL=https://proef.example.test
APP_DOMAIN=proef.example.test
DB_MODE=proef
DB_DATABASE=aquatech
DB_SCHEMA=hub
OLD_APP_NETWORK=tunnelnet
MAIL_MAILER=log
ENV
echo "MemAvailable: 4000000 kB" >"$MEMINFO"

# Fake docker. Every call is logged; psql stdin is logged too. Behaviour switches are files in $FAKE_STATE:
#   dumpfail  pg_dump fails      sender  address in the copied mail settings      emails  managers in the copy
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/docker"
case "$1" in
  inspect) echo true; exit 0 ;;
  exec) [ ! -e "$FAKE_STATE/dumpfail" ] || exit 1; echo DUMPDATA; exit 0 ;;
  pull) exit 0 ;;
  image) echo "${@: -1}@sha256:abc" | sed 's/:master@/@/' ;;
  network) exit 0 ;;
  tag) exit 0 ;;
  compose)
    if [[ " $* " == *" pg_restore "* ]]; then cat >"$FAKE_STATE/restored"; exit 0; fi
    if [[ " $* " == *" psql "* ]]; then
      if [[ " $* " == *"pg_tables"* ]]; then echo 80; exit 0; fi
      if [[ " $* " == *"mailServer"* ]]; then cat "$FAKE_STATE/sender" 2>/dev/null || true; exit 0; fi
      input="$(cat)"; printf '%s\n' "$input" >>"$FAKE_STATE/sql"
      if [[ "$input" == *beheerder* ]]; then cat "$FAKE_STATE/emails" 2>/dev/null || true; fi
      exit 0
    fi
    if [[ " $* " == *"wachtwoordlink"* ]]; then echo "https://proef.example.test/app/wachtwoord-instellen#token=x"; exit 0; fi
    if [[ " $* " == *" ps "* ]]; then exit 0; fi
    if [[ " $* " == *" up -d --remove-orphans "* && -e "$FAKE_STATE/upfail" ]]; then exit 1; fi
    if [[ " $* " == *" logs "* ]]; then
      echo 'web-1 | connect() failed (111: Connection refused) while connecting to upstream'
      echo 'app-1 | DB_PASSWORD=hunter2 token: abc123'
      echo 'app-1 | {"password":"jsonpw","x":1} Authorization: Bearer bearertok'
      echo 'app-1 | postgres://app:urlpw@db:5432/aquatech'
      echo 'app-1 | Authorization: Basic YmFzaWN1c2VyOmJhc2ljcHc= password = "spaced pw words" secret: '"'"'single quoted'"'"''
      echo 'app-1 | redis://user:atpw@part2/rest@cache:6379/0'
    fi
    exit 0 ;;
  *) exit 0 ;;
esac
SH
printf '#!/usr/bin/env bash\necho "$*" >>"%s/systemctl"\n' "$FAKE_STATE" >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\ncat "%s/uid" 2>/dev/null || echo 0\n' "$FAKE_STATE" >"$WORK/bin/id"
# Fake cosign for 0002: the old app's signature is valid (0002.test.sh tests the failing cases).
printf '#!/usr/bin/env bash\necho %s\n' "'[{\"critical\":{\"image\":{\"docker-manifest-digest\":\"sha256:$(printf 'a%.0s' {1..64})\"}}}]'" >"$WORK/bin/cosign"
chmod +x "$WORK/bin/docker" "$WORK/bin/systemctl" "$WORK/bin/id" "$WORK/bin/cosign"
export PATH="$WORK/bin:$PATH" DOCKER_DATA_ROOT="$WORK"

run() { bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
reset() { rm -f "$FAKE_STATE"/{docker,sql,restored,systemctl,dumpfail,upfail}; rm -f "$OLD_APP_DIR/update/status/proef.json"; }
status() { cat "$OLD_APP_DIR/update/status/proef.json" 2>/dev/null; }

if run hub-test; then fail "other stack"; fi; grep -q 'alleen voor hub-proef' "$WORK/out" || fail "stack error"
if run hub-prod; then fail "production stack"; fi
pass "only the stack hub-proef is accepted"

reset; touch "$FAKE_STATE/dumpfail"
if run hub-proef; then fail "dump failure must fail"; fi
if grep -q 'compose.* down ' "$FAKE_STATE/docker"; then fail "nothing may be wiped when production cannot be read"; fi
grep -q '"state":"mislukt"' <<<"$(status)" || fail "failure in status file"
pass "an unreadable production leaves the test stack as it was and reports the failure"

reset; echo 'Aquatech <info@example.test>' >/dev/null; echo 'info@example.test' >"$FAKE_STATE/sender"
printf 'beheer@example.test\n' >"$FAKE_STATE/emails"
run hub-proef || fail "refresh"
grep -q 'exec aquatech-postgres pg_dump -U postgres -d aquatech -n aquatech' "$FAKE_STATE/docker" || fail "dump of schema aquatech only"
if grep -qE 'compose (-p )?aquatech|stop aquatech|rm aquatech' "$FAKE_STATE/docker"; then fail "production touched"; fi
grep -q 'down --remove-orphans --volumes' "$FAKE_STATE/docker" || fail "own volumes wiped"
grep -q DUMPDATA "$FAKE_STATE/restored" || fail "dump restored"
grep -q "'mollieApiKey'" "$FAKE_STATE/sql" || fail "Mollie key scrubbed"
grep -q "'vismaRefreshToken'" "$FAKE_STATE/sql" || fail "Visma token scrubbed"
grep -q 'GRANT SELECT ON ALL TABLES IN SCHEMA aquatech TO app_migrate' "$FAKE_STATE/sql" || fail "takeover may read the copy"
grep -q 'INSERT INTO :"schema".shop_clients' "$FAKE_STATE/sql" || fail "shop key"
grep -qx 'MAIL_ALWAYS_TO=info@example.test' "$STACK_DIR/.env" || fail "catch-all address"
grep -qx 'MAIL_MAILER=graph' "$STACK_DIR/.env" || fail "graph mailer with catch-all"
grep -qx 'OLD_APP_UPSTREAM=oudeapp:3300' "$STACK_DIR/.env" || fail "own old app upstream"
grep -q 'compose.proef.yaml' "$FAKE_STATE/docker" || fail "proef overlay used"
grep -q -- '-f .*/ops/compose.db.yaml' "$FAKE_STATE/docker" || fail "own database used"
grep -q 'up -d --remove-orphans --wait' "$FAKE_STATE/docker" || fail "0002 started the stack"
grep -q 'beheer@example.test' "$WORK/out" && grep -q 'wachtwoord-instellen' "$WORK/out" || fail "sign-in link shown"
grep -q '^shp_' "$STACK_DIR/secrets/shop_api_key" || fail "shop key secret"
grep -qx masterkey "$STACK_DIR/secrets/legacy_master_key" || fail "master key copied"
[ "$(stat -c %a "$STACK_DIR/secrets/legacy_master_key")" = 444 ] || fail "secret mode"
grep -q '"state":"klaar"' <<<"$(status)" || fail "status klaar"
if grep -q 'mollie\|token' <<<"$(status)"; then fail "status holds nothing secret"; fi
pass "refresh: copy, scrub, catch-all mail, start, shop key, sign-in links, status"

reset; rm -f "$FAKE_STATE/sender"
run hub-proef || fail "refresh without sender"
grep -qx 'MAIL_MAILER=log' "$STACK_DIR/.env" || fail "log mailer without catch-all"
grep -qx 'MAIL_ALWAYS_TO=' "$STACK_DIR/.env" || fail "no catch-all"
[ "$(grep -c '^MAIL_MAILER=' "$STACK_DIR/.env")" = 1 ] || fail ".env keeps one line per key"
pass "without a sender address no mail leaves at all"

reset; touch "$FAKE_STATE/upfail"; : >"$STACK_DIR/images.env"
if run hub-proef; then fail "failed start must fail"; fi
log_file="$OLD_APP_DIR/update/status/proef-fout.log"
grep -q 'connect() failed (111' "$log_file" || fail "cause in the old app's status directory"
if grep -q 'hunter2\|abc123\|jsonpw\|bearertok\|urlpw\|YmFzaWN1\|spaced\|words\|single\|quoted\|atpw\|part2' "$log_file"; then fail "passwords and tokens kept out of the failure log"; fi
grep -q '"state":"mislukt"' <<<"$(status)" && grep -q 'connect() failed' <<<"$(status)" || fail "cause in the status message"
[ "$(stat -c %a "$log_file")" = 644 ] || fail "failure log readable for the old app"
touch "$FAKE_STATE/dumpfail"
if run hub-proef; then fail "dump failure"; fi
[ ! -e "$log_file" ] || fail "an older failure log is removed when a later run fails for another reason"
rm -f "$FAKE_STATE/dumpfail"; run hub-proef && fail "start still fails"
rm -f "$FAKE_STATE/upfail"
run hub-proef || fail "refresh after a failure"
[ ! -e "$log_file" ] || fail "failure log removed after success"
pass "a failed start leaves its cause (without secrets) in Beheer > Systeem > Updates"

reset; echo "MemAvailable: 900000 kB" >"$MEMINFO"
if run hub-proef; then fail "low memory must fail"; fi
grep -q 'te weinig geheugen' "$WORK/out" || fail "memory message"
if grep -q 'up -d --remove-orphans --wait' "$FAKE_STATE/docker"; then fail "nothing started with too little memory"; fi
pass "too little memory: the test stack stays off and production is untouched"
echo "MemAvailable: 4000000 kB" >"$MEMINFO"

reset
run hub-proef --aanvraag || fail "no request"; [ ! -e "$FAKE_STATE/docker" ] || fail "no request = nothing"
ln -s /etc/passwd "$OLD_APP_DIR/update/request/proef-verversen.json"
run hub-proef --aanvraag || fail "symlink request"; [ ! -e "$FAKE_STATE/docker" ] || fail "symlink = nothing"
[ ! -L "$OLD_APP_DIR/update/request/proef-verversen.json" ] || fail "symlink removed"
echo '{}' >"$OLD_APP_DIR/update/request/proef-verversen.json"
run hub-proef --aanvraag || fail "request"
[ ! -e "$OLD_APP_DIR/update/request/proef-verversen.json" ] || fail "request removed"
grep -q 'pg_dump' "$FAKE_STATE/docker" || fail "request refreshes"
pass "the button's request is trusted only as 'it exists', a symlink does nothing"

reset; run hub-proef --installeren || fail "install"
for unit in hub-proef-verversen.path hub-proef-verversen.service hub-proef-bijwerken.timer hub-proef-bijwerken.service; do
  [ -f "$SYSTEMD_DIR/$unit" ] || fail "unit $unit"
done
grep -q "PathExists=$OLD_APP_DIR/update/request/proef-verversen.json" "$SYSTEMD_DIR/hub-proef-verversen.path" || fail "path unit"
grep -q 'enable --now hub-proef-verversen.path hub-proef-bijwerken.timer' "$FAKE_STATE/systemctl" || fail "units enabled"
pass "--installeren places and enables the button's path unit and the update timer"
# Every secret setting of the old app is wiped from the copy, unless it is deliberately kept (comment in 0003).
SETTINGS="$TASKS/../../hub/backend/src/platform/settings.js"
KEPT="anthropicApiKey mailGraphSecret"
secrets="$(grep -oE "^  [a-zA-Z]+: \{ type: 'secret'" "$SETTINGS" | awk '{ sub(":", "", $1); print $1 }')"
[ "$(wc -l <<<"$secrets")" -ge 10 ] || fail "secret settings found in settings.js"
for key in $secrets; do
  [[ " $KEPT " == *" $key "* ]] && continue
  grep -q "'$key'" "$TASK" || fail "secret setting $key is not wiped from the test copy"
done
pass "every secret setting of the old app is wiped from the copy or deliberately kept"
echo "all 0003 tests passed"
