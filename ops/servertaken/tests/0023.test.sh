#!/usr/bin/env bash
# Tests servertaak 0023 with a fake 0002 and `docker`. Run: bash ops/servertaken/tests/0023.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
# A copy of the task next to a fake 0002, so --aanzetten does not run the real update.
mkdir -p "$WORK/tasks" "$WORK/bin" "$WORK/root/hub-prod/repo/ops"
cp "$HERE/../0023-ontwikkelomgeving.sh" "$HERE/../lib.sh" "$WORK/tasks/"
printf '#!/usr/bin/env bash\necho "0002 $*" >>"%s/calls"\n' "$WORK" >"$WORK/tasks/0002-stack-bijwerken.sh"
printf '#!/usr/bin/env bash\necho "$*" >>"%s/calls"\n' "$WORK" >"$WORK/bin/docker"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH" HUB_ROOT="$WORK/root"
ENV="$WORK/root/hub-prod/.env"
printf 'STACK_NAME=hub-prod\nIMAGE_CHANNEL=master\nDB_MODE=bestaand\n' >"$ENV"
touch "$WORK/root/hub-prod/repo/ops/compose.yaml"
run() { bash "$WORK/tasks/0023-ontwikkelomgeving.sh" hub-prod "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }

if run --testdata-opnieuw; then fail "test data refused while off"; fi
run --aanzetten || fail "aanzetten"
grep -qx 'IMAGE_CHANNEL=develop' "$ENV" && grep -qx 'TESTDATA=aan' "$ENV" || fail ".env switched to develop with test data"
grep -q '0002 hub-prod --force' "$WORK/calls" || fail "update started"
run --aanzetten || fail "second aanzetten"; [ "$(grep -c '^TESTDATA=' "$ENV")" = 1 ] || fail "idempotent .env"
pass "--aanzetten follows develop, switches test data on and updates"

run --testdata-opnieuw || fail "opnieuw"; grep -q 'exec -T app php artisan testdata:vullen --opnieuw' "$WORK/calls" || fail "reset via artisan"
run --testdata-weg || fail "weg"; grep -q 'testdata:vullen --weg' "$WORK/calls" || fail "remove via artisan"
pass "--testdata-opnieuw and --testdata-weg call the app"

run --uitzetten || fail "uitzetten"
grep -qx 'IMAGE_CHANNEL=master' "$ENV" && grep -qx 'TESTDATA=uit' "$ENV" || fail ".env back to master"
pass "--uitzetten goes back to master without test data"

sed -i 's/^DB_MODE=.*/DB_MODE=eigen/' "$ENV"
if run --aanzetten; then fail "a stack with its own database (the VPS) must be refused"; fi
grep -q 'alleen voor de stack op apps01' "$WORK/out" || fail "refusal explained"
grep -qx 'IMAGE_CHANNEL=master' "$ENV" || fail "VPS .env untouched"
pass "the VPS stack is refused"
if run --onzin; then fail "unknown option"; fi
echo "all 0023 tests passed"
