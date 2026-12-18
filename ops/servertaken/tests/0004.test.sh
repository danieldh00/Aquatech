#!/usr/bin/env bash
# Tests servertaak 0004 (overstap) with fake `docker` and `id` on PATH.
# Run: bash ops/servertaken/tests/0004.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" MEMINFO="$WORK/meminfo" SYSTEMD_DIR="$WORK/units"
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/repo/ops/docker/db" "$STACK_DIR/repo/deploy/apps01/localdb" \
  "$STACK_DIR/secrets" "$WORK/bin" "$FAKE_STATE" "$OLD_APP_DIR/secrets" "$WORK/units"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC/ops/docker/db/10-roles.sh" "$STACK_DIR/repo/ops/docker/db/"
cp "$REPO_SRC/deploy/apps01/compose.shop-api.yml" "$STACK_DIR/repo/deploy/apps01/"
# pg-backup.sh is replaced by a stub that records the call (the real one is covered elsewhere).
printf '#!/usr/bin/env bash\n[ ! -e "%s/backupfail" ] || exit 1\necho backup >>"%s/backup"\n' "$FAKE_STATE" "$FAKE_STATE" \
  >"$STACK_DIR/repo/deploy/apps01/localdb/pg-backup.sh"
TASK="$STACK_DIR/repo/ops/servertaken/0004-overstap.sh"
for name in app_key db_migrate_password db_app_password; do echo "secret-$name" >"$STACK_DIR/secrets/$name"; done
echo masterkey >"$OLD_APP_DIR/secrets/master-key"
cat >"$STACK_DIR/.env" <<'ENV'
STACK_NAME=hub-prod
IMAGE_CHANNEL=master
APP_IMAGE_REPO=ghcr.io/x/app
WEB_IMAGE_REPO=ghcr.io/x/web
APP_URL=https://prod.example.test
APP_DOMAIN=prod.example.test
DB_MODE=bestaand
DB_DATABASE=aquatech
DB_SCHEMA=hub
DB_HOST=postgres
DB_NETWORK=oldnet
OLD_APP_NETWORK=oldnet
IMAGE_SIGNATURE=off
ENV
printf 'IMAGE_TAG=latest\nCOMPOSE_FILE=compose.yml:compose.localdb.yml:compose.runtime-role.yml\n' >"$OLD_APP_DIR/.env"
chmod 600 "$OLD_APP_DIR/.env"
echo "MemAvailable: 3000000 kB" >"$MEMINFO"

cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/docker"
case "$1" in
  inspect) echo true ;;
  ps) [[ "$*" == *hub-proef* ]] && cat "$FAKE_STATE/proef" 2>/dev/null; true ;;
  exec)
    if [[ " $* " == *" psql "* ]]; then cat >>"$FAKE_STATE/sql"; exit 0; fi
    if [[ " $* " == *"cat >"* ]]; then cat >>"$FAKE_STATE/copied"; exit 0; fi
    if [[ " $* " == *"10-roles.sh"* ]]; then [ ! -e "$FAKE_STATE/rolesfail" ] || exit 1; fi
    exit 0 ;;
  image) echo "${@: -1}@sha256:abc" | sed 's/:master@/@/' ;;
  *) exit 0 ;;
esac
SH
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "$*" >>"%s/systemctl"\n' "$FAKE_STATE" >"$WORK/bin/systemctl"
chmod +x "$WORK/bin/docker" "$WORK/bin/id" "$WORK/bin/systemctl"
export PATH="$WORK/bin:$PATH" DOCKER_DATA_ROOT="$WORK"

run() { bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
reset() { rm -f "$FAKE_STATE"/{docker,sql,copied,backup,backupfail,rolesfail,proef}; }

if run hub-proef; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

reset; touch "$FAKE_STATE/backupfail"
if run hub-prod; then fail "backup failure must stop"; fi
if grep -q '10-roles' "$FAKE_STATE/docker" 2>/dev/null; then fail "nothing after a failed backup"; fi
grep -q 'compose.shop-api.yml' "$OLD_APP_DIR/.env" && fail "old app changed after failed backup"
pass "no backup, no overstap"

reset; echo "MemAvailable: 500000 kB" >"$MEMINFO"
if run hub-prod; then fail "low memory must stop"; fi
grep -q 'te weinig geheugen' "$WORK/out" || fail "memory message"
echo "MemAvailable: 3000000 kB" >"$MEMINFO"
pass "too little memory stops before anything changes"

reset; echo cid123 >"$FAKE_STATE/proef"
run hub-prod || fail "overstap"
grep -q backup "$FAKE_STATE/backup" || fail "backup made"
grep -q 'stop' "$FAKE_STATE/docker" || fail "test stack stopped"
grep -q 'sh /tmp/hub-rollen-.*/10-roles.sh' "$FAKE_STATE/docker" || fail "roles script run in the database container"
grep -q 'secret-db_migrate_password' "$FAKE_STATE/copied" || fail "password passed as a file"
if grep -q 'secret-db_' "$FAKE_STATE/docker"; then fail "password on a command line"; fi
grep -q 'ALTER ROLE app_migrate BYPASSRLS' "$FAKE_STATE/sql" || fail "takeover may read past row security"
grep -q 'GRANT SELECT ON ALL TABLES IN SCHEMA aquatech TO app_migrate' "$FAKE_STATE/sql" || fail "read right on old schema"
if grep -qiE 'GRANT (INSERT|UPDATE|DELETE|ALL)' "$FAKE_STATE/sql"; then fail "only read rights on the old schema"; fi
grep -q 'shop_clients' "$FAKE_STATE/sql" || fail "shop key registered"
grep -q '^shp_' "$OLD_APP_DIR/secrets/shop-api-key" || fail "shop key file"
grep -q 'COMPOSE_FILE=compose.yml:compose.localdb.yml:compose.runtime-role.yml:compose.shop-api.yml' "$OLD_APP_DIR/.env" || fail "override added"
grep -q 'IMAGE_TAG=latest' "$OLD_APP_DIR/.env" || fail "rest of old .env kept"
[ "$(stat -c %a "$OLD_APP_DIR/.env")" = 600 ] || fail "rights of old .env kept"
[ -f "$OLD_APP_DIR/compose.shop-api.yml" ] || fail "override installed"
grep -q 'up -d aquatech' "$FAKE_STATE/docker" || fail "old app restarted"
grep -q 'hub-web:8080' "$WORK/out" || fail "tunnel step named"
grep -q '0002-stack-bijwerken.sh hub-prod' "$WORK/units/hub-prod-bijwerken.service" || fail "update service runs 0002 for hub-prod"
grep -q 'OnCalendar=\*:11/15' "$WORK/units/hub-prod-bijwerken.timer" || fail "update timer every quarter"
grep -q 'enable --now hub-prod-bijwerken.timer' "$FAKE_STATE/systemctl" || fail "update timer enabled"
pass "overstap: backup, roles, read-only takeover rights, images, shop key, old shop on the new API, update timer"

key="$(cat "$OLD_APP_DIR/secrets/shop-api-key")"; reset
run hub-prod || fail "second run"
[ "$(cat "$OLD_APP_DIR/secrets/shop-api-key")" = "$key" ] || fail "shop key kept"
[ "$(grep -o 'compose.shop-api.yml' "$OLD_APP_DIR/.env" | wc -l)" = 1 ] || fail "override added once"
pass "idempotent"

reset
run hub-prod --terugval || fail "terugval"
grep -q 'COMPOSE_FILE=compose.yml:compose.localdb.yml:compose.runtime-role.yml$' "$OLD_APP_DIR/.env" || fail "override removed"
grep -q 'up -d aquatech' "$FAKE_STATE/docker" || fail "old app restarted"
grep -q 'compose.* stop' "$FAKE_STATE/docker" || fail "new stack stopped"
grep -q 'aquatech:3300' "$WORK/out" || fail "tunnel back named"
grep -q 'disable --now hub-prod-bijwerken.timer hub-prod-aanvraag.path' "$FAKE_STATE/systemctl" || fail "update timer and request watcher off on terugval"
pass "terugval puts the old shop back, switches the update timer off and stops the new stack"

reset; date >"$OLD_APP_DIR/.oude-app-verwijderd"
if run hub-prod --terugval; then fail "fallback after removal"; fi
grep -q 'oude app is verwijderd' "$WORK/out" || fail "removal message"
rm -f "$OLD_APP_DIR/.oude-app-verwijderd"
pass "after servertaak 0013 neither overstap nor terugval runs"

echo "all 0004 tests passed"
