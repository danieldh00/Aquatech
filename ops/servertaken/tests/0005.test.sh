#!/usr/bin/env bash
# Tests servertaak 0005 (back-ups visible to the new app) with fake `id`, `chown` and `systemctl` on PATH.
# Run: bash ops/servertaken/tests/0005.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units"
STACK_DIR="$HUB_ROOT/hub-prod"
SOURCE="$OLD_APP_DIR/backups/postgres"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$WORK/bin" "$FAKE_STATE" "$SOURCE" "$SYSTEMD_DIR"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
TASK="$STACK_DIR/repo/ops/servertaken/0005-back-ups-zichtbaar.sh"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "chown $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chown"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/systemctl"
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"

run() { bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }

if run hub-test; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

rmdir "$SOURCE"
if run hub-prod; then fail "missing source must stop"; fi; grep -q 'geen back-upmap' "$WORK/out" || fail "source message"
mkdir -p "$SOURCE"
pass "refuses without the back-up directory of the old app"

echo dump1 >"$SOURCE/aquatech-20261211-031500.dump.enc"; echo h1 >"$SOURCE/aquatech-20261211-031500.dump.enc.hmac"
echo dump2 >"$SOURCE/hub-20261212-031500.dump.enc"; echo h2 >"$SOURCE/hub-20261212-031500.dump.enc.hmac"
echo 2026-12-12T02:15:00Z >"$SOURCE/laatste-geslaagd"
echo lock >"$SOURCE/.lock"; echo half >"$SOURCE/.bezig-123"; echo x >"$SOURCE/iets-anders.txt"
ln -s /etc/passwd "$SOURCE/aquatech-20261212-040000.dump.enc"
find "$SOURCE" -maxdepth 1 -type f \( -name '*.enc' -o -name '*.hmac' \) -exec chmod 600 {} +
run hub-prod || fail "mirror"
TARGET="$STACK_DIR/backups"
[ "$(ls "$TARGET" | sort | tr '\n' ' ')" = "aquatech-20261211-031500.dump.enc aquatech-20261211-031500.dump.enc.hmac hub-20261212-031500.dump.enc hub-20261212-031500.dump.enc.hmac laatste-geslaagd " ] \
  || fail "only dumps, hmac files and laatste-geslaagd: $(ls -A "$TARGET")"
[ "$(stat -c %a "$TARGET")" = 750 ] || fail "directory 0750"
[ "$(stat -c %a "$TARGET/hub-20261212-031500.dump.enc")" = 640 ] || fail "files 0640"
grep -q "chown root:82 $TARGET\$" "$FAKE_STATE/calls" || fail "directory group of the app user"
[ "$SOURCE/hub-20261212-031500.dump.enc" -ef "$TARGET/hub-20261212-031500.dump.enc" ] || fail "mirror is a hard link, not a second copy"
[ ! -e "$TARGET/iets-anders.txt" ] || fail "files that are not dumps are not mirrored"
grep -q '5 gekopieerd' "$WORK/out" || fail "count"
pass "mirrors dumps readable for the app user, skips symlinks and other files, leaves the source alone"

: >"$FAKE_STATE/calls"
run hub-prod || fail "second run"
grep -q '0 gekopieerd, 0 verwijderd' "$WORK/out" || fail "nothing to do the second time"
rm "$SOURCE/aquatech-20261211-031500.dump.enc" "$SOURCE/aquatech-20261211-031500.dump.enc.hmac"
echo dump3 >"$SOURCE/aquatech-20261213-031500.dump.enc"
run hub-prod || fail "third run"
[ ! -e "$TARGET/aquatech-20261211-031500.dump.enc" ] || fail "removed from the mirror"
[ -f "$TARGET/aquatech-20261213-031500.dump.enc" ] || fail "new dump copied"
pass "idempotent; follows the retention of the source"

run hub-prod --installeren || fail "install"
for unit in service path timer; do [ -f "$SYSTEMD_DIR/hub-back-ups-zichtbaar.$unit" ] || fail "unit $unit"; done
grep -q "PathChanged=$SOURCE/laatste-geslaagd" "$SYSTEMD_DIR/hub-back-ups-zichtbaar.path" || fail "path watches laatste-geslaagd"
grep -q 'enable --now hub-back-ups-zichtbaar.path hub-back-ups-zichtbaar.timer' "$FAKE_STATE/calls" || fail "units enabled"
pass "--installeren puts the units in place"

echo "all 0005 tests passed"
