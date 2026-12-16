#!/usr/bin/env bash
# Tests servertaak 0002 with a fake `docker` on PATH. Run: bash ops/servertaken/tests/0002.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0002-stack-bijwerken.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" HUB_SIGN_RETRY_DELAY=0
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
IMAGE_SIGNATURE=off
ENV

# Fake docker: digest comes from $FAKE_STATE/digest, `compose up` fails when $FAKE_STATE/fail exists,
# only the networks listed in $FAKE_STATE/networks exist. Every compose call is logged.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
case "$1" in
  pull) [ ! -e "$FAKE_STATE/pullfail" ] || exit 1
    [[ "${@: -1}" != *aquatech@* || ! -e "$FAKE_STATE/oldpullfail" ]] || exit 1
    [[ "${@: -1}" != *aquatech:* ]] || exit 9; exit 0 ;;
  tag) echo "$2 $3" >>"$FAKE_STATE/tags"; exit 0 ;;
  image) echo "${@: -1}@sha256:$(cat "$FAKE_STATE/digest")" | sed 's/:master@/@/' ;;
  network) grep -qx "$3" "$FAKE_STATE/networks" 2>/dev/null ;;
  compose)
    echo "$*" >>"$FAKE_STATE/compose"
    # Like ${OLD_APP_IMAGE:?} in compose.proef.yaml: the proef overlay needs OLD_APP_IMAGE (shell or images.env).
    if [[ " $* " == *compose.proef.yaml* && -z "${OLD_APP_IMAGE:-}" ]]; then
      envfile="$(grep -oE -- '--env-file [^ ]*images.env' <<<"$*" | awk '{print $2}')"
      grep -q '^OLD_APP_IMAGE=' "$envfile" 2>/dev/null || { echo "OLD_APP_IMAGE ontbreekt" >&2; exit 1; }
    fi
    if [[ " $* " == *" ps "* ]]; then cat "$FAKE_STATE/psout" 2>/dev/null; exit 0; fi
    if [[ " $* " == *" up "* ]]; then echo up >>"$FAKE_STATE/ups"; [ ! -e "$FAKE_STATE/fail" ] || exit 1; fi
    exit 0 ;;
  *) exit 0 ;;
esac
SH
chmod +x "$WORK/bin/docker"
# Fake cosign: verifies the tag and prints the verified digest like cosign's JSON: the old app's from
# $FAKE_STATE/olddigest (fails when $FAKE_STATE/cosignfail exists), the new stack's from $FAKE_STATE/digest (fails
# when $FAKE_STATE/newcosignfail exists). A pull of an old-app tag (instead of a digest) exits 9 in fake docker.
cat >"$WORK/bin/cosign" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/cosign"
if [[ "${@: -1}" == *aquatech:latest ]]; then
  [ ! -e "$FAKE_STATE/cosignfail" ] || exit 1; source_file=olddigest
else
  [ ! -e "$FAKE_STATE/newcosignfail" ] || exit 1
  # newcosignfailonce: the first verify fails (transient error or not yet signed), the next one succeeds.
  [ ! -e "$FAKE_STATE/newcosignfailonce" ] || { rm "$FAKE_STATE/newcosignfailonce"; exit 1; }
  source_file=digest
fi
printf '[{"critical":{"image":{"docker-manifest-digest":"sha256:%s"}}}]' "$(cat "$FAKE_STATE/$source_file")"
SH
chmod +x "$WORK/bin/cosign"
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

# hub-proef runs its own copy of the old app: only a cosign-verified digest, and a new signed release alone updates.
OLD1=$(printf '1%.0s' {1..64}); OLD2=$(printf '2%.0s' {1..64}); OLD3=$(printf '3%.0s' {1..64})
proef() { HUB_UPDATE_LOCKED=1 bash "$TASK" hub-proef >"$WORK/out" 2>&1; }
for name in app_key db_migrate_password db_app_password; do echo secret >"$PROEF/secrets/$name"; done
echo tunnelnet >"$FAKE_STATE/networks"; echo "$OLD1" >"$FAKE_STATE/olddigest"
touch "$FAKE_STATE/cosignfail"; n=$(ups)
if proef; then fail "first run without a verified old app must fail"; fi
grep -q 'geen gecontroleerde versie van de oude app' "$WORK/out" || fail "unverified first run message"
grep -q 'handtekening van .* niet bevestigd' "$WORK/out" || fail "reason of the failed check is logged"
[ "$(ups)" = "$n" ] || fail "unverified first run must not start anything"; [ ! -s "$PROEF/images.env" ] || fail "images.env untouched"
rm "$FAKE_STATE/cosignfail"; pass "the test stack never starts an old app without a verified signature"
proef || fail "proef update"
grep -qx "OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:$OLD1" "$PROEF/images.env" || fail "old app pinned to its digest"
grep -q 'release\\.yml@refs/heads/master' "$FAKE_STATE/cosign" || fail "old app signature checked against release.yml"
grep -q 'aquatech:latest' "$FAKE_STATE/cosign" || fail "cosign resolves the tag"
n=$(ups); proef || fail "proef no-op"; [ "$(ups)" = "$n" ] || fail "same old app digest must not restart"
echo "$OLD2" >"$FAKE_STATE/olddigest"; proef || fail "proef old app update"
[ "$(ups)" -gt "$n" ] || fail "new old app release must restart"
grep -qx "OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:$OLD2" "$PROEF/images.env" || fail "new old app digest"
if grep -q OLD_APP_IMAGE "$STACK_DIR/images.env"; then fail "other stacks must not pin an old app"; fi
pass "the test stack follows new, signed releases of the old app (pulled by digest, never by tag)"
echo "$OLD3" >"$FAKE_STATE/olddigest"; touch "$FAKE_STATE/cosignfail"; n=$(ups); proef || fail "unsigned old app must not fail the update"
grep -qx "OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:$OLD2" "$PROEF/images.env" || fail "unsigned old app must keep the previous digest"
[ "$(ups)" = "$n" ] || fail "unsigned old app alone must not restart"; rm "$FAKE_STATE/cosignfail"
pass "an old-app image without a valid signature is not used"
touch "$FAKE_STATE/oldpullfail"; echo ddd >"$FAKE_STATE/digest"; proef || fail "failed old app pull must not stop the new stack"
grep -q 'sha256:ddd' "$PROEF/images.env" || fail "new stack updated despite old app pull failure"
grep -qx "OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:$OLD2" "$PROEF/images.env" || fail "old app kept on pull failure"
rm "$FAKE_STATE/oldpullfail"; pass "a failed old-app pull keeps the old app and still updates the new stack"
# A previous version from before the pin gets the verified old app, so a rollback never runs without one.
printf 'APP_IMAGE=ghcr.io/x/app@sha256:eee\nWEB_IMAGE=ghcr.io/x/web@sha256:eee\n' >"$PROEF/images.env"; echo fff >"$FAKE_STATE/digest"
proef || fail "update from an unpinned version"
grep -qx "OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:$OLD3" "$PROEF/images.prev.env" || fail "prev env gets the verified old app"
pass "rolling back to a version from before the pin keeps a verified old app"
grep -q 'OLD_APP_IMAGE:?' "$HERE/../../compose.proef.yaml" || fail "compose.proef.yaml must not fall back to a tag"
pass "compose.proef.yaml has no tag fallback for the old app"

# A running test stack from before the old app was pinned (images.env without OLD_APP_IMAGE): the timer and
# task 026 must see it running and pin the old app, not report it as stopped.
printf 'APP_IMAGE=ghcr.io/x/app@sha256:ggg\nWEB_IMAGE=ghcr.io/x/web@sha256:ggg\n' >"$PROEF/images.env"; echo hhh >"$FAKE_STATE/digest"
echo container1 >"$FAKE_STATE/psout"; n=$(ups)
bash "$TASK" hub-proef >"$WORK/out" 2>&1 || fail "update of a running unpinned proef"
if grep -q 'staat uit' "$WORK/out"; then fail "running unpinned proef seen as stopped"; fi
grep -q '^OLD_APP_IMAGE=ghcr.io/danieldh00/aquatech@sha256:' "$PROEF/images.env" || fail "old app pinned on a running proef"
[ "$(ups)" -gt "$n" ] || fail "running unpinned proef updated"; rm "$FAKE_STATE/psout"
pass "a running test stack from before the pin is updated and gets a pinned old app"

# A server task waits for a running update (HUB_UPDATE_WAIT) and fails visibly instead of reporting "done" while skipped.
flock "$STACK_DIR/.update.lock" sleep 3 & holder=$!; sleep 0.3
if HUB_UPDATE_WAIT=1 bash "$TASK" hub-test >"$WORK/out" 2>&1; then fail "busy lock with HUB_UPDATE_WAIT must fail"; fi
grep -q 'andere update loopt nog' "$WORK/out" || fail "busy lock message"
run || fail "timer run with busy lock skips quietly"; grep -q 'andere update loopt al' "$WORK/out" || fail "timer skip message"
wait "$holder"; pass "a server task waits for the lock; the timer skips quietly"
# The new stack's own images: with IMAGE_SIGNATURE=required (the default) only a digest signed by images.yml
# on master starts, pulled by digest; without a valid signature nothing changes.
SIGNED="$HUB_ROOT/hub-test"; sed -i '/^IMAGE_SIGNATURE=/d' "$SIGNED/.env"
NEW1=$(printf 'a%.0s' {1..64}); NEW2=$(printf 'b%.0s' {1..64})
echo "$NEW1" >"$FAKE_STATE/digest"; : >"$FAKE_STATE/cosign"; run --force || fail "signed update"
grep -qx "APP_IMAGE=ghcr.io/x/app@sha256:$NEW1" "$SIGNED/images.env" || fail "app pinned to the verified digest"
grep -qF 'images\.yml@refs/heads/master' "$FAKE_STATE/cosign" || fail "checked against images.yml on master"
grep -q 'ghcr.io/x/web:master' "$FAKE_STATE/cosign" || fail "web image checked too"
echo "$NEW2" >"$FAKE_STATE/digest"; touch "$FAKE_STATE/newcosignfail"; n=$(ups); before="$(cat "$SIGNED/images.env")"
if run; then fail "unsigned new image must fail"; fi
grep -q 'niet bevestigd' "$WORK/out" || fail "signature failure reported"
[ "$(ups)" = "$n" ] || fail "unsigned image must not start"; [ "$(cat "$SIGNED/images.env")" = "$before" ] || fail "images.env untouched"
grep -q 'poging 3 van 3' "$WORK/out" || fail "signature check retried before giving up"
rm "$FAKE_STATE/newcosignfail"
touch "$FAKE_STATE/newcosignfailonce"; run --force || fail "one failed signature check must be retried, not fail the run"
grep -qx "APP_IMAGE=ghcr.io/x/app@sha256:$NEW2" "$SIGNED/images.env" || fail "retried check pins the verified digest"
mv "$WORK/bin/cosign" "$WORK/cosign.off"
if run; then fail "missing cosign must fail"; fi; grep -q 'cosign ontbreekt' "$WORK/out" || fail "missing cosign reported"
mv "$WORK/cosign.off" "$WORK/bin/cosign"
pass "the new stack only starts images signed by images.yml on master, pulled by digest"
echo "all 0002 tests passed"
