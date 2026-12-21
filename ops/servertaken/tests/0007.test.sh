#!/usr/bin/env bash
# Tests servertaak 0007 (restore test of the whole system from a backup) with a fake `docker` (also `docker compose`),
# `id`, `chown` and `systemctl` on PATH, real openssl and tar for the encrypted backups.
# Run: bash ops/servertaken/tests/0007.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" OLD_APP_DIR="$WORK/old" SYSTEMD_DIR="$WORK/units" READY_POLL_SEC=0
export MEMINFO="$WORK/meminfo"
STACK_DIR="$HUB_ROOT/hub-prod"
SOURCE="$OLD_APP_DIR/backups/postgres"
KEY="$OLD_APP_DIR/secrets/master-key"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/backups" "$STACK_DIR/secrets" "$WORK/bin" "$FAKE_STATE" "$SOURCE" "$SYSTEMD_DIR" "$OLD_APP_DIR/secrets"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC"/ops/compose*.yaml "$STACK_DIR/repo/ops/"
TASK="$STACK_DIR/repo/ops/servertaken/0007-hersteltest-back-up.sh"
RESULT="$STACK_DIR/backups/hersteltest.json"
printf 'APP_IMAGE=ghcr.io/example/hub@sha256:abc\nWEB_IMAGE=ghcr.io/example/web@sha256:def\n' >"$STACK_DIR/images.env"
printf 'STACK_NAME=hub-prod\nDB_MODE=bestaand\nAPP_URL=https://example.invalid\nAPP_DOMAIN=example.invalid\n' >"$STACK_DIR/.env"
for name in app_key db_migrate_password db_app_password; do echo "geheim-$name" >"$STACK_DIR/secrets/$name"; done
echo "geheime-hoofdsleutel" >"$KEY"
printf 'MemTotal: 6000000 kB\nMemAvailable: 4000000 kB\n' >"$MEMINFO"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "chown $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chown"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/systemctl"
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: records calls; answers per sub-command from FAKE_* variables.
echo "docker $*" >>"$FAKE_STATE/calls"
all="$*"
counts() { # <side>
  if [ "$1" = prod ]; then printf '%s\n' "users|10" "orders|100"; else printf '%s\n' "users|10" "orders|${FAKE_ORDERS_TEST:-98}"; fi
}
psql_answer() { # <side>
  case "$all" in
    *"count(*) AS c"*) counts "$1" ;;
    *information_schema*) if [ "$1" = prod ]; then printf '%s\n' orders users ${FAKE_EXTRA_PROD_TABLE:-}; else printf '%s\n' orders users; fi ;;
    *hub.migrations*) if [ "$1" = prod ]; then echo 300; else echo "${FAKE_MIG_TEST:-300}"; fi ;;
    *hub.users*) echo "${FAKE_USERS:-4}" ;;
  esac
}
case "$1" in
  compose)
    case "$all" in
      *" down "*) ;;
      *" up "*" db"|*" up "*" db "*) [ -z "${FAKE_DB_UP_FAIL:-}" ] || { echo "db exited" >&2; exit 1; } ;;
      *" up "*) [ -z "${FAKE_UP_FAIL:-}" ] || { echo "app unhealthy" >&2; exit 1; } ;;
      *" ps -q db"*) echo testdb ;;
      *" ps "*) echo "app Up (unhealthy)" ;;
      *"exec -T web wget"*) case "$all" in *"${FAKE_WEB_FAIL:-geen-pad}"*) exit 1 ;; esac ;;
      *"exec -T app php artisan migrate:status"*) printf '%s\n' "${FAKE_APP_OUT:-All migrations ran}"; exit "${FAKE_APP_RC:-0}" ;;
      *"exec -T db psql"*) psql_answer test ;;
    esac ;;
  inspect) case "$all" in *Health*) echo "${FAKE_HEALTH:-healthy}" ;; *) echo postgres:17 ;; esac ;;
  cp|run|network|rm) ;;
  exec)
    case "$all" in
      *"pg_restore -l"*) cat >/dev/null; echo "1; 1259 16385 TABLE hub users app" ;;
      *pg_restore*) [ -z "${FAKE_RESTORE_ERROR:-}" ] || { echo "pg_restore: error: ${FAKE_RESTORE_ERROR}" >&2; exit 1; } ;;
      *psql*) psql_answer prod ;;
    esac ;;
esac
exit 0
DOCKER
REAL_DF="$(command -v df)"
cat >"$WORK/bin/df" <<DF
#!/usr/bin/env bash
# Fake df: a nearly full disk when FAKE_DF_AVAIL_KB is set, otherwise the real df.
if [ -n "\${FAKE_DF_AVAIL_KB:-}" ]; then
  echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
  echo "/dev/fake \${FAKE_DF_TOTAL_KB:-1000000} 0 \$FAKE_DF_AVAIL_KB 99% /"
  exit 0
fi
exec "$REAL_DF" "\$@"
DF
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"

run() { : >"$FAKE_STATE/calls"; bash "$TASK" "$@" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; [ ! -f "$RESULT" ] || cat "$RESULT"; exit 1; }
# The state of the newest run (the first "state" in the file).
state_is() { [ "$(grep -o '"state":"[a-z]*"' "$RESULT" | head -n1)" = "\"state\":\"$1\"" ]; }

make_dump() { # <name>
  printf 'dump-inhoud' | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" >"$SOURCE/$1"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$SOURCE/$1" | cut -d' ' -f1 >"$SOURCE/$1.hmac"
}

# A physical backup as servertaak 0009 makes it: encrypted tar with backup_manifest, .hmac and the manifest next to it.
make_physical() { # <chain> <stamp-kind>
  local dir="$STACK_DIR/fysiek/$1/$2" tmp="$WORK/tarbron"
  mkdir -p "$dir" "$tmp"; echo '{"PostgreSQL-Backup-Manifest-Version": 2}' >"$tmp/backup_manifest"; echo data >"$tmp/PG_VERSION"
  tar -cf - -C "$tmp" . | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$KEY" >"$dir/data.tar.enc"
  cp "$tmp/backup_manifest" "$dir/backup_manifest"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$KEY"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$dir/data.tar.enc" | cut -d' ' -f1 >"$dir/data.tar.enc.hmac"
  rm -rf "$tmp"
}

if run hub-test; then fail "other stack"; fi; grep -q 'alleen voor hub-prod' "$WORK/out" || fail "stack error"
pass "only the stack hub-prod is accepted"

if run hub-prod; then fail "no backup must fail"; fi
state_is mislukt || fail "no backup gives mislukt"; grep -q 'Geen back-up gevonden' "$RESULT" || fail "no backup message"
pass "no backup = mislukt with a clear message"

make_dump hub-20261212-031500.dump.enc
touch -d '1 hour ago' "$SOURCE/hub-20261212-031500.dump.enc"
run hub-prod || fail "dump run: $(cat "$RESULT")"
state_is waarschuwing || fail "dump-only run is a waarschuwing (no chain yet)"
grep -q 'Nog geen fysieke back-upketen' "$RESULT" || fail "note about the missing chain"
grep -q '"kind":"dump"' "$RESULT" || fail "kind dump"
grep -q 'compose -p hub-hersteltest .*compose.hersteltest.yaml' "$FAKE_STATE/calls" || fail "own compose project with the isolation file"
grep -q 'compose.hersteltest-keten.yaml' "$FAKE_STATE/calls" && fail "no chain file for a dump"
grep -q 'pg_restore -U postgres -d aquatech --role=app_migrate' "$FAKE_STATE/calls" || fail "dump restored into the test database"
pass "without a chain the nightly dump is used, with a note"

# The fake docker accepts any compose file, so a file removed from the repo went unnoticed: the real restore test failed
# with "compose.smoke.yaml ... no such file or directory" (Melding: TAK-0315). Every file the task passes must exist,
# and together they must form a valid project (a real `docker compose config`, where docker is installed).
compose_set="$(grep -m1 -o 'compose -p hub-hersteltest .* up ' "$FAKE_STATE/calls")"
mapfile -t compose_paths < <(grep -oE -- '-f [^ ]+' <<<"$compose_set" | cut -c4-)
(( ${#compose_paths[@]} >= 3 )) || fail "compose files passed: ${compose_paths[*]}"
for path in "${compose_paths[@]}"; do
  [ -f "$path" ] || fail "compose file the task uses does not exist in the repo: ${path#"$STACK_DIR"/repo/}"
done
pass "every compose file of the restore test exists in the repo"

REAL_DOCKER="$(PATH="${PATH#"$WORK/bin:"}" command -v docker || true)"
if [ -n "$REAL_DOCKER" ] && "$REAL_DOCKER" compose version >/dev/null 2>&1; then
  for extra in "" "$STACK_DIR/repo/ops/compose.hersteltest-keten.yaml"; do
    files=(); for path in "${compose_paths[@]}" ${extra:+"$extra"}; do files+=(-f "$path"); done
    STACK_NAME=hub-hersteltest DB_HOST=db SECRETS_DIR="$WORK/secrets" HERSTEL_PGDATA="$WORK/pgdata" HERSTEL_DB_IMAGE=postgres:17 \
      "$REAL_DOCKER" compose -p hub-hersteltest "${files[@]}" --env-file "$STACK_DIR/.env" --env-file "$STACK_DIR/images.env" \
      config -q >"$WORK/out" 2>&1 || fail "docker compose config rejects the restore-test project${extra:+ (chain)}"
  done
  pass "docker compose accepts the restore-test project (dump and chain)"
else
  echo "skip - docker compose not installed; compose config not checked"
fi

NOW_STAMP="$(TZ=Europe/Amsterdam date -d '-2 hour' +%Y%m%d-%H%M%S)"
CHAIN_STAMP="$(TZ=Europe/Amsterdam date -d '-1 day' +%Y%m%d-%H%M%S)"
make_physical "$CHAIN_STAMP" "$CHAIN_STAMP-volledig"
make_physical "$CHAIN_STAMP" "$NOW_STAMP-incrementeel"
run hub-prod || fail "chain run: $(cat "$RESULT")"
state_is geslaagd || fail "chain run is geslaagd"
grep -q "\"backup_name\":\"$CHAIN_STAMP/$NOW_STAMP-incrementeel\"" "$RESULT" || fail "newest backup of the chain"
grep -q '"kind":"keten"' "$RESULT" || fail "kind keten"
grep -q 'pg_combinebackup /w/deel-0 /w/deel-1' "$FAKE_STATE/calls" || fail "full + incremental combined in order"
grep -q 'compose.hersteltest-keten.yaml' "$FAKE_STATE/calls" || fail "db on the restored data"
grep -q '"total_seconds":[0-9]' "$RESULT" || fail "total time"
for step in 'Vrij geheugen' 'Back-up ophalen' 'Database terugzetten' 'Containers starten' 'Rooktests' 'Gegevens vergelijken' 'Opruimen'; do
  grep -q "\"name\":\"$step" "$RESULT" || fail "step $step"
done
grep -q '"ok":false' <<<"$(grep -o '"run":{[^]]*\]' "$RESULT")" && fail "all steps ok"
grep -q 'exec -T web wget -qO /dev/null http://127.0.0.1:8080/up' "$FAKE_STATE/calls" || fail "smoke /up"
grep -q 'http://127.0.0.1:8080/app/login' "$FAKE_STATE/calls" || fail "smoke login page"
grep -q 'http://127.0.0.1:8080/test/' "$FAKE_STATE/calls" || fail "smoke shop page"
grep -q 'compose -p hub-hersteltest .* down -v' "$FAKE_STATE/calls" || fail "project removed"
[ "$(stat -c %a "$RESULT")" = 640 ] || fail "result file 0640"
grep -q "chown root:82 " "$FAKE_STATE/calls" || fail "group of the app user"
[ -z "$(ls -A "$STACK_DIR" | grep '^\.hersteltest-[A-Za-z0-9]\{6\}$' || true)" ] || fail "work dir removed"
pass "restores the newest chain, starts the whole stack, times every step, smoke checks and cleans up"

grep -q '"history":\[{' "$RESULT" || fail "history present"
[ "$(grep -o '"started_at"' "$RESULT" | wc -l)" -ge 3 ] || fail "history keeps earlier runs"
pass "history keeps earlier runs"

printf 'MemAvailable: 900000 kB\n' >"$MEMINFO"
run hub-prod || fail "low memory is not a failure"
state_is overgeslagen || fail "low memory = overgeslagen"; grep -q 'vrij geheugen' "$RESULT" || fail "memory message"
grep -q 'compose -p hub-hersteltest .* up' "$FAKE_STATE/calls" && fail "nothing started with low memory"
printf 'MemAvailable: 4000000 kB\n' >"$MEMINFO"
pass "too little free memory skips the test without starting anything"

FAKE_DF_AVAIL_KB=50000 FAKE_DF_TOTAL_KB=1000000 run hub-prod || fail "full disk is not a failure"
state_is overgeslagen || fail "full disk = overgeslagen"; grep -q 'te weinig vrije schijfruimte' "$RESULT" || fail "disk message"
grep -q 'compose -p hub-hersteltest .* up' "$FAKE_STATE/calls" && fail "nothing started on a full disk"
pass "too little free disk space skips the test without starting anything"

FAKE_UP_FAIL=1 run hub-prod && fail "unhealthy system"
state_is mislukt || fail "unhealthy = mislukt"; grep -q 'niet gezond' "$RESULT" || fail "unhealthy message"
grep -q 'compose -p hub-hersteltest .* down -v' "$FAKE_STATE/calls" || fail "removed after failure"
FAKE_DB_UP_FAIL=1 run hub-prod && fail "db does not start"
state_is mislukt || fail "db = mislukt"
FAKE_WEB_FAIL=/up run hub-prod && fail "/up fails"
state_is mislukt || fail "/up = mislukt"
FAKE_WEB_FAIL=/app/login run hub-prod && fail "login fails"
state_is mislukt || fail "login = mislukt"
FAKE_HEALTH=unhealthy run hub-prod && fail "unhealthy production"
state_is mislukt || fail "unhealthy production = mislukt"
pass "a system that does not get healthy or answer = mislukt, and is still removed"

FAKE_WEB_FAIL=/test/ run hub-prod || fail "shop page failing is a warning"
state_is waarschuwing || fail "shop = waarschuwing"
FAKE_ORDERS_TEST=10 run hub-prod || fail "deviating rows still finishes"
state_is waarschuwing || fail "deviating rows = waarschuwing"; grep -q 'afwijkend aantal rijen' "$RESULT" || fail "rows message"
FAKE_APP_OUT="Pending  0042_x" run hub-prod || fail "pending migrations finish"
state_is waarschuwing || fail "pending = waarschuwing"
FAKE_USERS=0 run hub-prod || fail "no users"
state_is waarschuwing || fail "empty users = waarschuwing"
BOOT_MAX_SEC=-1 run hub-prod || fail "slow boot"
state_is waarschuwing || fail "slow boot = waarschuwing"; grep -q 'Van leeg tot live duurde' "$RESULT" || fail "slow boot message"
pass "deviations are a waarschuwing, not a failure"

echo "andere-sleutel" >"$KEY.nieuw"; cp "$KEY" "$KEY.oud"; cp "$KEY.nieuw" "$KEY"
run hub-prod && fail "wrong key"; state_is mislukt || fail "wrong key = mislukt"; grep -q 'HMAC' "$RESULT" || fail "hmac message"
cp "$KEY.oud" "$KEY"
pass "a wrong key or changed backup = mislukt"

echo handmatig >"$STACK_DIR/.hersteltest-aanleiding"
run hub-prod || fail "manual run"
grep -q '"trigger":"handmatig"' "$RESULT" || fail "manual trigger recorded"
[ ! -f "$STACK_DIR/.hersteltest-aanleiding" ] || fail "trigger file removed"
pass "a manual start is recorded as such"

touch "$SYSTEMD_DIR/hub-hersteltest.timer"
run hub-prod --installeren || true
[ -f "$SYSTEMD_DIR/hub-hersteltest.service" ] || fail "service unit"
[ ! -f "$SYSTEMD_DIR/hub-hersteltest.timer" ] || fail "old fixed timer removed"
grep -q 'disable --now hub-hersteltest.timer' "$FAKE_STATE/calls" || fail "old timer disabled"
pass "--installeren puts the service in place and removes the fixed timer"

echo "all 0007 tests passed"
