#!/usr/bin/env bash
# Tests servertaak 0006 with a stub 0002 and a fake `docker`/`systemctl`. Run: bash ops/servertaken/tests/0006.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" SYSTEMD_DIR="$WORK/units" APP_GID="$(id -g)"
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$STACK_DIR" "$WORK/bin" "$FAKE_STATE" "$SYSTEMD_DIR" "$WORK/tasks"
touch "$STACK_DIR/.env" "$STACK_DIR/images.env"
cp "$HERE/../0006-updaten-vanuit-de-app.sh" "$HERE/../lib.sh" "$WORK/tasks/"
TASK="$WORK/tasks/0006-updaten-vanuit-de-app.sh"

# Stub 0002: --controleren writes status.json with current/available from $FAKE_STATE; a normal run moves current
# to available (or fails when $FAKE_STATE/fail exists); every call is logged.
cat >"$WORK/tasks/0002-stack-bijwerken.sh" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "$0")/lib.sh"
use_stack "$1"
echo "$*" >>"$FAKE_STATE/calls"
cur="$(cat "$FAKE_STATE/current")"; avail="$(cat "$FAKE_STATE/available")"
[ ! -e "$FAKE_STATE/checkfail" ] || [ "${2:-}" != --controleren ] || { echo "[x] FOUT: handtekening van x niet bevestigd" >&2; exit 1; }
write_update_status "$cur" "$avail" master
[ "${2:-}" = --controleren ] && exit 0
if [ -e "$FAKE_STATE/fail" ]; then echo "[x] FOUT: update mislukt, vorige versie draait weer" >&2; exit 1; fi
if [ -e "$FAKE_STATE/dryfail" ]; then echo "[x] FOUT: migratie-proefdraai mislukt: de migraties faalden op een kopie van de gegevens. Niets bijgewerkt, de huidige versie draait door" >&2; exit 1; fi
echo "[x] Voorbereiding: back-up vóór de update hub-20261218-091500.dump.enc (nu gemaakt)"
echo "[x] Voorbereiding: migraties geslaagd op een kopie in 4 seconden"
echo "$avail" >"$FAKE_STATE/current"; write_update_status "$avail" "$avail" master
SH
printf '#!/usr/bin/env bash\necho "$*" >>"%s/systemctl"\n' "$FAKE_STATE" >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\nexit 0\n' >"$WORK/bin/docker"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
chmod +x "$WORK/bin/"* "$WORK/tasks/"*.sh
export PATH="$WORK/bin:$PATH"
run() { bash "$TASK" hub-prod "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
status() { cat "$STACK_DIR/update/status/$1" 2>/dev/null; }
new_request() { printf '%s\n' "$1" >"$STACK_DIR/update/request/request.json"; }
RID=11111111-2222-3333-4444-555555555555

echo aaaaaaa >"$FAKE_STATE/current"; echo bbbbbbb >"$FAKE_STATE/available"
run --installeren || fail "installeren"
[ -d "$STACK_DIR/update/status" ] && [ -d "$STACK_DIR/update/request" ] || fail "directories made"
grep -q "PathExists=$STACK_DIR/update/request/request.json" "$SYSTEMD_DIR/hub-prod-aanvraag.path" || fail "path unit"
grep -q 'hub-prod --timer' "$SYSTEMD_DIR/hub-prod-bijwerken.service" || fail "timer service runs --timer"
grep -q 'enable --now hub-prod-aanvraag.path hub-prod-bijwerken.timer' "$FAKE_STATE/systemctl" || fail "units enabled"
grep -q -- '--force' "$FAKE_STATE/calls" || fail "installeren recreates the app once"
pass "installeren"

# Diagnose: read-only, never fails, names the units.
run --diagnose || fail "diagnose must not fail"
grep -q 'hub-prod-aanvraag.path: actief=' "$WORK/out" || fail "diagnose names the path unit"
pass "diagnose"

# Check request: only looks, never installs, removes the request.
: >"$FAKE_STATE/calls"; echo aaaaaaa >"$FAKE_STATE/current"
new_request "{\"id\":\"$RID\",\"check\":true,\"by\":\"x\"}"
run --aanvraag || fail "check request"
[ ! -e "$STACK_DIR/update/request/request.json" ] || fail "request removed"
grep -q -- '--controleren' "$FAKE_STATE/calls" && ! grep -qx 'hub-prod' "$FAKE_STATE/calls" || fail "check only looks"
grep -q '"available":"bbbbbbb"' <(status status.json) || fail "status has the available build"
pass "check request"

# A failed check shows its reason in status.json.
touch "$FAKE_STATE/checkfail"
new_request "{\"id\":\"$RID\",\"check\":true}"
run --aanvraag && fail "failed check must fail"
status status.json | grep -q '"checkError":"Controle mislukt: FOUT: handtekening' || fail "checkError recorded"
rm "$FAKE_STATE/checkfail"
new_request "{\"id\":\"$RID\",\"check\":true}"; run --aanvraag
status status.json | grep -q checkError && fail "checkError cleared after a good check"
pass "check error"

# Install request for another build than the channel gives: refused.
new_request "{\"id\":\"$RID\",\"version\":\"ccccccc\"}"
run --aanvraag || fail "refusal is not an error"
status run.json | grep -q '"state":"geweigerd"' || fail "geweigerd"
[ "$(cat "$FAKE_STATE/current")" = aaaaaaa ] || fail "nothing installed"
pass "other version refused"

# Install request for the right build.
new_request "{\"id\":\"$RID\",\"version\":\"bbbbbbb\"}"
run --aanvraag || fail "install"
[ "$(cat "$FAKE_STATE/current")" = bbbbbbb ] || fail "installed"
status run.json | grep -q '"state":"geslaagd"' || fail "geslaagd"
status run.json | grep -q "\"requestId\":\"$RID\"" || fail "request id in run.json"
status run.json | grep -q '"automatic":false' || fail "manual"
status run.json | grep -q 'back-up vóór de update hub-20261218-091500.dump.enc (nu gemaakt); migraties geslaagd' || fail "backup and dry run in the message"
pass "install request"

# Failed install, rolled back.
echo ddddddd >"$FAKE_STATE/available"; touch "$FAKE_STATE/fail"
new_request "{\"id\":\"$RID\",\"version\":\"ddddddd\"}"
run --aanvraag && fail "failed install must fail"
status run.json | grep -q '"state":"mislukt"' && status run.json | grep -q '"step":"terugzetten"' || fail "mislukt with rollback step"
rm "$FAKE_STATE/fail"
touch "$FAKE_STATE/dryfail"
new_request "{\"id\":\"$RID\",\"version\":\"ddddddd\"}"
run --aanvraag && fail "failed dry run must fail"
status run.json | grep -q '"state":"mislukt"' || fail "dry run failure = mislukt"
status run.json | grep -q 'migratie-proefdraai mislukt' || fail "dry run reason shown in Updates"
status run.json | grep -q '"step":"terugzetten"' && fail "nothing to roll back after a dry run"
rm "$FAKE_STATE/dryfail"
pass "failed install"

# A symlink or a huge request is ignored and removed.
ln -s /etc/passwd "$STACK_DIR/update/request/request.json"
run --aanvraag || fail "symlink request"
[ ! -e "$STACK_DIR/update/request/request.json" ] && [ ! -L "$STACK_DIR/update/request/request.json" ] || fail "symlink removed"
head -c 5000 /dev/zero | tr '\0' 'a' >"$STACK_DIR/update/request/request.json"
run --aanvraag || fail "huge request"
[ ! -e "$STACK_DIR/update/request/request.json" ] || fail "huge request removed"
pass "untrusted request"

# Timer: automatic off = only look; on = install; window closed = only look.
: >"$FAKE_STATE/calls"; echo bbbbbbb >"$FAKE_STATE/current"; echo eeeeeee >"$FAKE_STATE/available"
echo '{"auto":false}' >"$STACK_DIR/update/request/policy.json"
run --timer || fail "timer auto off"
[ "$(cat "$FAKE_STATE/current")" = bbbbbbb ] || fail "auto off installs nothing"
echo '{"auto":true,"windowEnabled":true,"windowStart":"00:00","windowEnd":"00:01"}' >"$STACK_DIR/update/request/policy.json"
run --timer || fail "timer window"
[ "$(cat "$FAKE_STATE/current")" = bbbbbbb ] || fail "closed window installs nothing"
echo '{"auto":true,"windowEnabled":false}' >"$STACK_DIR/update/request/policy.json"
run --timer || fail "timer on"
[ "$(cat "$FAKE_STATE/current")" = eeeeeee ] || fail "auto on installs"
status run.json | grep -q '"automatic":true' || fail "automatic run"
pass "timer policy"

# No new version: nothing installed, no run.json.
rm -f "$STACK_DIR/update/status/run.json"
run --timer || fail "timer without update"
[ ! -e "$STACK_DIR/update/status/run.json" ] || fail "no run.json without update"
pass "timer without update"

# An update that was cut off leaves the marker of 0002: the timer repairs it, also without a new version, with automatic
# updates off and outside the window (Melding: TAK-0527).
echo '{"auto":false,"windowEnabled":true,"windowStart":"00:00","windowEnd":"00:01"}' >"$STACK_DIR/update/request/policy.json"
: >"$FAKE_STATE/calls"; touch "$STACK_DIR/.update-bezig"
run --timer || fail "timer after a cut-off update"
grep -qx 'hub-prod *' "$FAKE_STATE/calls" || fail "0002 runs to repair the stack"
rm "$STACK_DIR/.update-bezig"; : >"$FAKE_STATE/calls"
run --timer || fail "timer after the repair"
grep -qx 'hub-prod *' "$FAKE_STATE/calls" && fail "nothing to repair, nothing runs"
echo '{"auto":true,"windowEnabled":false}' >"$STACK_DIR/update/request/policy.json"
pass "timer repairs a cut-off update"
