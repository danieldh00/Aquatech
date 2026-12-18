#!/usr/bin/env bash
# Tests servertaak 0013 (remove the old app) with fake `docker`, `id` and `systemctl` on PATH.
# Run: bash ops/servertaken/tests/0013.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units"
STACK_DIR="$HUB_ROOT/hub-prod"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/repo/deploy/apps01/localdb" "$STACK_DIR/secrets" "$WORK/bin" \
  "$FAKE_STATE" "$OLD_APP_DIR/secrets" "$OLD_APP_DIR/data" "$SYSTEMD_DIR"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC/deploy/apps01/compose.zonder-oude-app.yml" "$STACK_DIR/repo/deploy/apps01/"
# pg-backup.sh is replaced by a stub that records the call (the real one is covered elsewhere).
printf '#!/usr/bin/env bash\n[ ! -e "%s/backupfail" ] || exit 1\necho backup >>"%s/backup"\n' "$FAKE_STATE" "$FAKE_STATE" \
  >"$STACK_DIR/repo/deploy/apps01/localdb/pg-backup.sh"
TASK="$STACK_DIR/repo/ops/servertaken/0013-oude-app-verwijderen.sh"
echo masterkey >"$OLD_APP_DIR/secrets/master-key"
echo oldkey >"$OLD_APP_DIR/secrets/shop-api-key"
echo data >"$OLD_APP_DIR/data/keep"
for unit in aquatech-update.timer aquatech-update.path aquatech-restore-test.timer aquatech-pg-backup.timer hub-proef-bijwerken.timer; do
  touch "$SYSTEMD_DIR/$unit"
done
cat >"$STACK_DIR/.env" <<'ENV'
STACK_NAME=hub-prod
DB_MODE=bestaand
DB_DATABASE=aquatech
DB_SCHEMA=hub
ENV
OLD_FILES='compose.yml:compose.localdb.yml:compose.runtime-role.yml:compose.shop-api.yml'

cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE_STATE/docker"
case "$1" in
  compose) [[ "$2" == version ]] && cat "$FAKE_STATE/compose-version"; exit 0 ;;
  inspect)
    if [[ "$*" == *Health* ]]; then cat "$FAKE_STATE/health"; exit 0; fi
    if [[ "$*" == *State.Running* ]]; then echo true; exit 0; fi
    [ -e "$FAKE_STATE/oldapp" ] ;;
  ps)
    if [[ "$*" == *hub-proef* ]]; then cat "$FAKE_STATE/proef" 2>/dev/null; exit 0; fi
    echo cid-web ;;
  rm) rm -f "$FAKE_STATE/oldapp" ;;
  image) [[ "$2" == ls ]] && [ -e "$FAKE_STATE/oldapp-image" ] && echo img1; [[ "$2" == rm ]] && rm -f "$FAKE_STATE/oldapp-image"; exit 0 ;;
  exec) if [[ " $* " == *" psql "* ]]; then cat >>"$FAKE_STATE/sql"; fi; exit 0 ;;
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
reset() {
  rm -f "$FAKE_STATE"/{docker,sql,backup,backupfail,systemctl,proef}
  echo healthy >"$FAKE_STATE/health"; echo 2.29.7 >"$FAKE_STATE/compose-version"
  touch "$FAKE_STATE/oldapp" "$FAKE_STATE/oldapp-image"
  printf 'AQUATECH_TAG=latest\nCOMPOSE_FILE=%s\n' "$OLD_FILES" >"$OLD_APP_DIR/.env"; chmod 600 "$OLD_APP_DIR/.env"
  echo key >"$STACK_DIR/secrets/legacy_master_key"
}
nothing_changed() {
  grep -q "COMPOSE_FILE=$OLD_FILES\$" "$OLD_APP_DIR/.env" || fail "$1: old .env changed"
  [ -e "$FAKE_STATE/oldapp" ] || fail "$1: old app removed"
  [ ! -e "$FAKE_STATE/systemctl" ] || fail "$1: units touched"
  [ ! -e "$FAKE_STATE/sql" ] || fail "$1: rights changed"
  [ -e "$STACK_DIR/secrets/legacy_master_key" ] || fail "$1: key copy removed"
}

reset
if run hub-proef; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

reset; echo unhealthy >"$FAKE_STATE/health"
if run hub-prod; then fail "unhealthy new stack must stop"; fi
grep -q 'niet gezond' "$WORK/out" || fail "health message"; [ ! -e "$FAKE_STATE/backup" ] || fail "no backup needed yet"
nothing_changed "unhealthy"
pass "an unhealthy new stack stops before anything changes"

reset; echo 2.17.3 >"$FAKE_STATE/compose-version"
if run hub-prod; then fail "old compose must stop"; fi
grep -q '2.20.2' "$WORK/out" || fail "compose version message"
nothing_changed "old compose"
pass "Docker Compose older than 2.20.2 stops before anything changes"

reset; touch "$FAKE_STATE/backupfail"
if run hub-prod; then fail "backup failure must stop"; fi
grep -q 'back-up mislukt' "$WORK/out" || fail "backup message"
nothing_changed "failed backup"
pass "no backup, nothing removed"

reset; echo cid-proef >"$FAKE_STATE/proef"
run hub-prod || fail "removal"
grep -q backup "$FAKE_STATE/backup" || fail "final backup made"
for unit in aquatech-update.timer aquatech-update.path aquatech-restore-test.timer hub-proef-bijwerken.timer; do
  grep -q "disable --now $unit" "$FAKE_STATE/systemctl" || fail "$unit disabled"
done
if grep -q 'pg-backup' "$FAKE_STATE/systemctl"; then fail "database backup timer stays on"; fi
grep -q 'stop cid-proef' "$FAKE_STATE/docker" || fail "test environment stopped"
grep -q 'COMPOSE_FILE=compose.yml:compose.localdb.yml:compose.runtime-role.yml:compose.zonder-oude-app.yml$' "$OLD_APP_DIR/.env" \
  || fail "override added, shop override removed"
grep -q 'AQUATECH_TAG=latest' "$OLD_APP_DIR/.env" || fail "rest of old .env kept"
[ "$(stat -c %a "$OLD_APP_DIR/.env")" = 600 ] || fail "rights of old .env kept"
[ -f "$OLD_APP_DIR/compose.zonder-oude-app.yml" ] || fail "override installed"
grep -q '^stop aquatech$' "$FAKE_STATE/docker" || fail "old app stopped"
grep -q '^rm aquatech$' "$FAKE_STATE/docker" || fail "old app removed"
grep -q 'image rm img1' "$FAKE_STATE/docker" || fail "old images removed"
if grep -qE '^(stop|rm) aquatech-(postgres|cloudflared)' "$FAKE_STATE/docker"; then fail "database and tunnel stay"; fi
if grep -q 'compose.*up' "$FAKE_STATE/docker"; then fail "nothing (re)started via compose"; fi
grep -q 'REVOKE SELECT ON ALL TABLES IN SCHEMA aquatech FROM app_migrate' "$FAKE_STATE/sql" || fail "read right revoked"
grep -q 'ALTER ROLE app_migrate NOBYPASSRLS' "$FAKE_STATE/sql" || fail "BYPASSRLS revoked"
if grep -qiE 'DROP|TRUNCATE|DELETE' "$FAKE_STATE/sql"; then fail "no data removed"; fi
[ ! -e "$STACK_DIR/secrets/legacy_master_key" ] || fail "key copy removed"
[ -s "$OLD_APP_DIR/secrets/master-key" ] || fail "original master key kept"
[ -s "$OLD_APP_DIR/data/keep" ] || fail "old data folder kept"
[ -s "$OLD_APP_DIR/.oude-app-verwijderd" ] || fail "marker written"
pass "removal: backup, units off, override, container and images gone, rights revoked, data and key kept"

rm -f "$FAKE_STATE"/{docker,sql,backup,systemctl}
run hub-prod || fail "second run"
grep -q backup "$FAKE_STATE/backup" || fail "second run backs up again"
[ "$(grep -o 'compose.zonder-oude-app.yml' "$OLD_APP_DIR/.env" | wc -l)" = 1 ] || fail "override added once"
if grep -qE '^(stop|rm) aquatech$' "$FAKE_STATE/docker"; then fail "no container to remove the second time"; fi
pass "idempotent"

echo "all 0013 tests passed"
