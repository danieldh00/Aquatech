#!/usr/bin/env bash
# Tests servertaak 0002 with a fake `docker` on PATH. Run: bash ops/servertaken/tests/0002.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0002-stack-bijwerken.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state"
STACK_DIR="$HUB_ROOT/hub-test"
mkdir -p "$STACK_DIR/repo/ops" "$STACK_DIR/secrets" "$WORK/bin" "$FAKE_STATE"
for name in app_key db_migrate_password db_app_password; do echo secret >"$STACK_DIR/secrets/$name"; done
touch "$STACK_DIR/repo/ops/compose.yaml" "$STACK_DIR/images.env"
cat >"$STACK_DIR/.env" <<'ENV'
STACK_NAME=hub-test
IMAGE_CHANNEL=master
APP_IMAGE_REPO=ghcr.io/x/app
WEB_IMAGE_REPO=ghcr.io/x/web
APP_URL=https://hub.example.test
APP_DOMAIN=hub.example.test
DB_MODE=eigen
DB_HOST=
DB_NETWORK=
OLD_APP_NETWORK=
ENV

# Fake docker: digest comes from $FAKE_STATE/digest, `compose up` fails when $FAKE_STATE/fail exists,
# only the networks listed in $FAKE_STATE/networks exist. Every compose call is logged.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
case "$1" in
  pull) [ ! -e "$FAKE_STATE/pullfail" ] || exit 1; exit 0 ;;
  tag) echo "$2 $3" >>"$FAKE_STATE/tags"; exit 0 ;;
  image) digest="$(cat "$FAKE_STATE/digest")"
    [[ "${@: -1}" != *:latest ]] || digest="$(cat "$FAKE_STATE/olddigest" 2>/dev/null || echo old1)"
    echo "${@: -1}@sha256:$digest" | sed -E 's/:(master|latest)@/@/' ;;
  network) grep -qx "$3" "$FAKE_STATE/networks" 2>/dev/null ;;
  compose)
    echo "$*" >>"$FAKE_STATE/compose"
    if [[ " $* " == *" up "* ]]; then echo up >>"$FAKE_STATE/ups"; [ ! -e "$FAKE_STATE/fail" ] || exit 1; fi
    exit 0 ;;
  *) exit 0 ;;
esac
SH
chmod +x "$WORK/bin/docker"
# Fake id: root unless $FAKE_STATE/uid says otherwise.
printf '#!/usr/bin/env bash\ncat "%s/uid" 2>/dev/null || echo 0\n' "$FAKE_STATE" >"$WORK/bin/id"
chmod +x "$WORK/bin/id"
export PATH="$WORK/bin:$PATH" DOCKER_DATA_ROOT="$WORK"
run() { bash "$TASK" hub-test "$@" >"$WORK/out" 2>&1; }
ups() { wc -l <"$FAKE_STATE/ups" 2>/dev/null | tr -d ' ' || echo 0; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
set_env() { sed -i "s#^$1=.*#$1=$2#" "$STACK_DIR/.env"; }

echo aaa >"$FAKE_STATE/digest"; touch "$FAKE_STATE/fail"
if run; then fail "broken first install must fail"; fi
grep -q 'geen vorige versie' "$WORK/out" || fail "first failure reported"
grep -q '^# start mislukt op' "$STACK_DIR/laatste-fout.log" || fail "cause of the failed start kept in laatste-fout.log"
grep -q ' down ' "$FAKE_STATE/compose" || fail "failed first install must stop its own containers"
[ ! -s "$STACK_DIR/images.env" ] || fail "images.env must be empty after a failed first install"
pass "failed first install stops the stack and leaves no half version"
rm "$FAKE_STATE/fail"

run --force || fail "first update"; grep -q 'sha256:aaa' "$STACK_DIR/images.env" || fail "digest written"; pass "first update writes digests"
grep -q -- '-f .*/ops/compose.yaml -f .*/ops/compose.db.yaml' "$FAKE_STATE/compose" || fail "eigen must use compose.db.yaml"
if grep -q 'naast-oud' "$FAKE_STATE/compose"; then fail "eigen must not use compose.naast-oud.yaml"; fi
pass "DB_MODE=eigen uses compose.yaml + compose.db.yaml"
n=$(ups); run || fail "no-op"; [ "$(ups)" = "$n" ] || fail "no-op must not restart"; pass "same digest is a no-op"

echo bbb >"$FAKE_STATE/digest"; touch "$FAKE_STATE/fail"
if run; then fail "broken update must fail"; fi
grep -q 'sha256:aaa' "$STACK_DIR/images.env" || fail "rolled back"; grep -q 'sha256:bbb' "$STACK_DIR/images.failed.env" || fail "failed recorded"
pass "broken update rolls back and is recorded"
n=$(ups); if run; then fail "known broken must fail"; fi; [ "$(ups)" = "$n" ] || fail "known broken must not restart"
pass "known broken digest is skipped and fails visibly"

rm "$FAKE_STATE/fail"; run --force || fail "force"; grep -q 'sha256:bbb' "$STACK_DIR/images.env" || fail "forced"
[ ! -e "$STACK_DIR/images.failed.env" ] || fail "failed file cleared"; pass "--force retries and clears the failure"
grep -qx 'ghcr.io/x/app@sha256:aaa ghcr.io/x/app:prev-hub-test' "$FAKE_STATE/tags" || fail "prev app tagged"
pass "previous images are tagged locally for rollback"

touch "$FAKE_STATE/fail"; if run --force; then fail "forced broken must fail"; fi
grep -q 'sha256:aaa' "$STACK_DIR/images.prev.env" || fail "prev kept";
rm "$FAKE_STATE/fail"; pass "--force on the same digests keeps the previous good version"

echo ccc >"$FAKE_STATE/digest"; touch "$FAKE_STATE/pullfail"; n=$(ups); before="$(cat "$STACK_DIR/images.env")"
if run; then fail "failed pull must fail"; fi
grep -q 'pull van' "$WORK/out" || fail "pull error reported"; [ "$(ups)" = "$n" ] || fail "failed pull must not restart"
[ "$(cat "$STACK_DIR/images.env")" = "$before" ] || fail "images.env untouched"; rm "$FAKE_STATE/pullfail"
pass "failed pull fails visibly instead of using the stale local tag"

if run --forse; then fail "unknown option"; fi; grep -q 'onbekende optie' "$WORK/out" || fail "option error"
pass "unknown option is refused"
if bash "$TASK" aquatech >"$WORK/out" 2>&1; then fail "stack name of the old app"; fi
grep -q 'stacknaam' "$WORK/out" || fail "stack name error"; pass "a stack name outside hub-test/hub-prod is refused"

echo 1000 >"$FAKE_STATE/uid"; if run; then fail "non-root"; fi; grep -q 'draai als root' "$WORK/out" || fail "root error"
rm "$FAKE_STATE/uid"; pass "non-root is refused"

set_env APP_URL 'https://<hostnaam>'
if run; then fail "placeholder"; fi; grep -q 'vul APP_URL' "$WORK/out" || fail "placeholder error"
set_env APP_URL https://hub.example.test
set_env APP_DOMAIN ''; if run; then fail "empty domain"; fi
set_env APP_DOMAIN hub.example.test; pass "placeholder or empty hostname is refused"

set_env IMAGE_CHANNEL 'evil;rm'
if run; then fail "invalid channel"; fi; pass "invalid IMAGE_CHANNEL is refused"
set_env IMAGE_CHANNEL master

n=$(ups); set_env DB_MODE onbekend; if run; then fail "invalid DB_MODE"; fi
grep -q 'DB_MODE moet' "$WORK/out" || fail "DB_MODE error"
set_env DB_MODE bestaand; if run; then fail "bestaand without DB_HOST"; fi
grep -q 'DB_HOST ontbreekt' "$WORK/out" || fail "DB_HOST error"
set_env DB_HOST postgres; set_env DB_NETWORK oud_default; set_env OLD_APP_NETWORK oud_default
if run; then fail "missing network"; fi; grep -q 'Docker-netwerk oud_default bestaat niet' "$WORK/out" || fail "network error"
[ "$(ups)" = "$n" ] || fail "invalid database settings must not restart anything"
pass "invalid DB_MODE, missing DB_HOST and a missing Docker network are refused before anything starts"
echo oud_default >"$FAKE_STATE/networks"; : >"$FAKE_STATE/compose"
run || fail "bestaand update"
grep -q -- '-f .*/ops/compose.yaml -f .*/ops/compose.naast-oud.yaml' "$FAKE_STATE/compose" || fail "bestaand must use compose.naast-oud.yaml"
if grep -q 'compose.db.yaml' "$FAKE_STATE/compose"; then fail "bestaand must not start an own database"; fi
pass "DB_MODE=bestaand uses compose.yaml + compose.naast-oud.yaml and no own database"
set_env DB_MODE eigen

rm "$STACK_DIR/secrets/db_app_password"; if run --force; then fail "missing secret"; fi
grep -q 'secrets/db_app_password ontbreekt' "$WORK/out" || fail "secret error"; echo secret >"$STACK_DIR/secrets/db_app_password"
pass "a missing secret is refused"

[ -f "$STACK_DIR/secrets/graph_client_secret" ] || fail "graph placeholder"
[ ! -s "$STACK_DIR/secrets/graph_client_secret" ] || fail "graph placeholder must be empty"
rm -f "$STACK_DIR/secrets/graph_client_secret"; echo keep >"$STACK_DIR/secrets/graph_client_secret"; run || true
grep -qx keep "$STACK_DIR/secrets/graph_client_secret" || fail "existing graph secret overwritten"
pass "empty graph_client_secret placeholder is created once and never overwritten"
# hub-proef: the timer only updates a running test stack; starting it is 0003's job (fresh copy, memory check).
PROEF="$HUB_ROOT/hub-proef"; mkdir -p "$PROEF/repo/ops" "$PROEF/secrets"
cp "$STACK_DIR/.env" "$PROEF/.env"; sed -i 's#^DB_MODE=.*#DB_MODE=proef#; s#^OLD_APP_NETWORK=.*#OLD_APP_NETWORK=tunnelnet#' "$PROEF/.env"
touch "$PROEF/images.env"
n=$(ups); bash "$TASK" hub-proef >"$WORK/out" 2>&1 || fail "proef stopped"
grep -q 'proefomgeving staat uit' "$WORK/out" || fail "proef stopped message"; [ "$(ups)" = "$n" ] || fail "stopped proef must not start"
pass "a stopped test stack is left off by the update timer"

# hub-proef runs its own copy of the old app: a new old-app release alone must update the stack.
for name in app_key db_migrate_password db_app_password; do echo secret >"$PROEF/secrets/$name"; done
echo tunnelnet >"$FAKE_STATE/networks"; echo old1 >"$FAKE_STATE/olddigest"
HUB_UPDATE_LOCKED=1 bash "$TASK" hub-proef >"$WORK/out" 2>&1 || fail "proef update"
grep -qx 'OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:old1' "$PROEF/images.env" || fail "old app pinned to its digest"
n=$(ups); HUB_UPDATE_LOCKED=1 bash "$TASK" hub-proef >"$WORK/out" 2>&1 || fail "proef no-op"
[ "$(ups)" = "$n" ] || fail "same old app digest must not restart"
echo old2 >"$FAKE_STATE/olddigest"
HUB_UPDATE_LOCKED=1 bash "$TASK" hub-proef >"$WORK/out" 2>&1 || fail "proef old app update"
[ "$(ups)" -gt "$n" ] || fail "new old app release must restart"
grep -qx 'OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:old2' "$PROEF/images.env" || fail "new old app digest"
if grep -q OLD_APP_IMAGE "$STACK_DIR/images.env"; then fail "other stacks must not pin an old app"; fi
pass "the test stack follows new releases of the old app"
echo "all 0002 tests passed"
