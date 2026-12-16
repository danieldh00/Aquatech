#!/usr/bin/env bash
# Tests servertaak 0007 (weekly restore test of the back-up) with a fake `docker`, `id`, `chown` and `systemctl` on PATH
# and real openssl for the encrypted dump. Run: bash ops/servertaken/tests/0007.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units" READY_POLL_SEC=0
STACK_DIR="$HUB_ROOT/hub-prod"
SOURCE="$OLD_APP_DIR/backups/postgres"
KEY="$OLD_APP_DIR/secrets/master-key"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/backups" "$WORK/bin" "$FAKE_STATE" "$SOURCE" "$SYSTEMD_DIR" "$OLD_APP_DIR/secrets"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
TASK="$STACK_DIR/repo/ops/servertaken/0007-hersteltest-back-up.sh"
RESULT="$STACK_DIR/backups/hersteltest.json"
echo "APP_IMAGE=ghcr.io/example/hub@sha256:abc" >"$STACK_DIR/images.env"
echo "geheime-hoofdsleutel" >"$KEY"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "chown $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chown"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/systemctl"
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: records calls; answers per sub-command from FAKE_* variables.
echo "docker $*" >>"$FAKE_STATE/calls"
case "$1" in
  inspect) case "$*" in *Health*) echo "${FAKE_HEALTH:-healthy}" ;; *) echo postgres:17 ;; esac ;;
  network|rm) ;;
  run)
    case "$*" in
      *" -d "*) ;;
      *) printf '%s\n' "${FAKE_APP_OUT:-All migrations ran}"; exit "${FAKE_APP_RC:-0}" ;;
    esac ;;
  exec)
    all="$*"
    case "$all" in
      *pg_isready*) exit 0 ;;
      *"pg_restore -l"*) cat >/dev/null; echo "1; 1259 16385 TABLE hub users app" ;;
      *pg_restore*) cat >/dev/null; [ -z "${FAKE_RESTORE_ERROR:-}" ] || echo "pg_restore: error: ${FAKE_RESTORE_ERROR}" >&2 ;;
      *psql*)
        side=test; case "$all" in *aquatech-postgres*) side=prod ;; esac
        case "$all" in
          *"count(*) AS c"*) if [ "$side" = prod ]; then printf '%s\n' "users|10" "orders|100"; else printf '%s\n' "users|10" "orders|${FAKE_ORDERS_TEST:-98}"; fi ;;
          *information_schema*) if [ "$side" = prod ]; then printf '%s\n' orders users ${FAKE_EXTRA_PROD_TABLE:-}; else printf '%s\n' orders users; fi ;;
          *hub.migrations*) if [ "$side" = prod ]; then echo 300; else echo "${FAKE_MIG_TEST:-300}"; fi ;;
          *hub.users*) echo "${FAKE_USERS:-4}" ;;
          *) ;;
        esac ;;
    esac ;;
esac
exit 0
DOCKER
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"

run() { : >"$FAKE_STATE/calls"; bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; [ ! -f "$RESULT" ] || cat "$RESULT"; exit 1; }
state_is() { grep -q "\"state\":\"$1\"" "$RESULT"; }

make_dump() { # <name>
  printf 'dump-inhoud' | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" >"$SOURCE/$1"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$SOURCE/$1" | cut -d' ' -f1 >"$SOURCE/$1.hmac"
}

if run hub-test; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

if run hub-prod; then fail "no dump must fail"; fi
state_is mislukt || fail "no dump gives mislukt"; grep -q 'geen hub-\*.dump.enc\|Er staat geen' "$RESULT" || fail "no dump message"
pass "no dump = mislukt with a clear message"

make_dump hub-20261212-031500.dump.enc
touch -d '1 hour ago' "$SOURCE/hub-20261212-031500.dump.enc"
run hub-prod || fail "good run: $(cat "$RESULT")"
state_is geslaagd || fail "good run is geslaagd"
grep -q '"backup_name":"hub-20261212-031500.dump.enc"' "$RESULT" || fail "backup name"
grep -q '"tables":{"backup":2,"production":2}' "$RESULT" || fail "tables"
grep -q '"migrations":{"backup":300,"production":300}' "$RESULT" || fail "migrations"
grep -q '"ok":false' "$RESULT" && fail "all checks ok"
[ "$(stat -c %a "$RESULT")" = 640 ] || fail "result file 0640"
grep -q "chown root:82 " "$FAKE_STATE/calls" || fail "group of the app user"
grep -q 'docker run --rm .*--network hub-hersteltest-net-.*php artisan migrate:status' "$FAKE_STATE/calls" || fail "app check on the internal network"
grep -q 'network create --internal' "$FAKE_STATE/calls" || fail "internal network"
grep -q 'docker rm -f -v hub-hersteltest-db-' "$FAKE_STATE/calls" || fail "throw-away database removed"
grep -q 'network rm hub-hersteltest-net-' "$FAKE_STATE/calls" || fail "network removed"
pass "restores, compares, checks the app and cleans up"

FAKE_APP_RC=1 FAKE_APP_OUT="SQLSTATE[08006] connection refused" run hub-prod && fail "failing app must fail"
state_is mislukt || fail "app failure = mislukt"; grep -q 'start niet' "$RESULT" || fail "app message"
FAKE_APP_OUT="Pending  0042_x" run hub-prod && fail "pending migrations must fail"
state_is mislukt || fail "pending = mislukt"
pass "an app that does not start or sees pending migrations = mislukt"

FAKE_RESTORE_ERROR="relation exists" run hub-prod && fail "restore error"
state_is mislukt || fail "restore error = mislukt"
FAKE_HEALTH=unhealthy run hub-prod && fail "unhealthy production"
state_is mislukt || fail "unhealthy production = mislukt"
echo "andere-sleutel" >"$KEY.nieuw"; cp "$KEY" "$KEY.oud"; cp "$KEY.nieuw" "$KEY"
run hub-prod && fail "wrong key"; state_is mislukt || fail "wrong key = mislukt"; grep -q 'HMAC' "$RESULT" || fail "hmac message"
cp "$KEY.oud" "$KEY"
pass "restore errors, unhealthy production and a wrong key = mislukt"

FAKE_ORDERS_TEST=10 run hub-prod || fail "deviating rows still finishes"
state_is waarschuwing || fail "deviating rows = waarschuwing"; grep -q 'afwijkend aantal rijen' "$RESULT" || fail "rows message"
FAKE_MIG_TEST=290 run hub-prod || fail "older migrations"
state_is waarschuwing || fail "older migration state = waarschuwing"
FAKE_EXTRA_PROD_TABLE=nieuwe_tabel run hub-prod || fail "missing table"
state_is waarschuwing || fail "missing table = waarschuwing"
FAKE_USERS=0 run hub-prod || fail "no users"
state_is waarschuwing || fail "empty users = waarschuwing"
pass "deviations are a waarschuwing, not a failure"

rm "$SOURCE/hub-20261212-031500.dump.enc.hmac"
run hub-prod || fail "no hmac"
state_is waarschuwing || fail "missing hmac = waarschuwing"; grep -q 'geen integriteitscontrole' "$RESULT" || fail "hmac note"
touch -d '10 days ago' "$SOURCE/hub-20261212-031500.dump.enc"
run hub-prod && fail "old dump"; state_is mislukt || fail "10 day old dump = mislukt"
pass "missing hmac is a waarschuwing, a dump older than a week fails"

run hub-prod --installeren || true
for unit in service timer; do [ -f "$SYSTEMD_DIR/hub-hersteltest.$unit" ] || fail "unit $unit"; done
grep -q 'OnCalendar=Sun' "$SYSTEMD_DIR/hub-hersteltest.timer" || fail "weekly timer"
grep -q 'enable --now hub-hersteltest.timer' "$FAKE_STATE/calls" || fail "timer enabled"
pass "--installeren puts the weekly timer in place"

echo "all 0007 tests passed"
