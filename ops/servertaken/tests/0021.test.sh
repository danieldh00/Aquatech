#!/usr/bin/env bash
# Tests servertaak 0021 (WAL archive and base backup for the cloud copy on a stack with its own database, ADR 0165)
# and the shared functions in back-up-lib.sh, with a fake `docker`, `id`, `chgrp`, `chown` and `systemctl` on PATH and
# real openssl, gzip and tar.
# Run: bash ops/servertaken/tests/0021.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" SYSTEMD_DIR="$WORK/units" READY_POLL_SEC=0
STACK_DIR="$HUB_ROOT/hub-test"
STATUS_DIR="$STACK_DIR/update/status"
REQUEST_DIR="$STACK_DIR/update/request"
SPOOL="$STACK_DIR/wal-spool"
mkdir -p "$STACK_DIR/repo/ops/servertaken" "$STACK_DIR/repo/deploy/apps01/localdb" "$WORK/bin" "$FAKE_STATE" "$SYSTEMD_DIR" "$REQUEST_DIR" "$SPOOL"
cp "$REPO_SRC"/ops/servertaken/*.sh "$STACK_DIR/repo/ops/servertaken/"
cp "$REPO_SRC"/ops/compose*.yaml "$STACK_DIR/repo/ops/"
cp "$REPO_SRC"/deploy/apps01/localdb/pg-backup.sh "$STACK_DIR/repo/deploy/apps01/localdb/"
TASK="$STACK_DIR/repo/ops/servertaken/0021-wal-archief-vps.sh"
printf 'STACK_NAME=hub-test\nDB_MODE=eigen\nINGRESS=cloudflared\n' >"$STACK_DIR/.env"
: >"$STACK_DIR/images.env"
echo off >"$FAKE_STATE/archive_mode"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "chgrp $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chgrp"
printf '#!/usr/bin/env bash\necho "chown $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/chown"
cat >"$WORK/bin/systemctl" <<'SYSTEMCTL'
#!/usr/bin/env bash
echo "systemctl $*" >>"$FAKE_STATE/calls"
case "$*" in *is-active*) exit 1 ;; esac
exit 0
SYSTEMCTL
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: records calls; a PostgreSQL 17 that archives, makes base backups and answers a few queries.
echo "docker $*" >>"$FAKE_STATE/calls"
all="$*"
case "$1" in
  compose|cp|run|network|rm) ;;
  restart) echo on >"$FAKE_STATE/archive_mode" ;;
  inspect) case "$all" in *Health*) echo "${FAKE_HEALTH:-healthy}" ;; *) echo postgres:17 ;; esac ;;
  exec)
    case "$all" in
      *"test -d /wal-spool"*) [ -z "${FAKE_NO_SPOOL:-}" ] || exit 1 ;;
      *"id -u postgres"*) echo 70 ;;
      *pg_basebackup*)
        tmp="$(mktemp -d)"
        printf '{ "PostgreSQL-Backup-Manifest-Version": 1,\n"WAL-Ranges": [\n{ "Timeline": 1, "Start-LSN": "0/3000028", "End-LSN": "0/3000120" }\n] }\n' >"$tmp/backup_manifest"
        echo 17 >"$tmp/PG_VERSION"; tar -cf - -C "$tmp" backup_manifest PG_VERSION; rm -rf "$tmp" ;;
      *psql*)
        input="$(cat 2>/dev/null || true)"; echo "SQL $all $input" >>"$FAKE_STATE/sql"
        case "$all $input" in
          *"SHOW archive_mode"*) cat "$FAKE_STATE/archive_mode" ;;
          *server_version_num*) echo 170002 ;;
          *pg_stat_archiver*) echo "12|${FAKE_FAILED:-0}|2026-12-21T20:00:00Z|${FAKE_LAST_FAILED:-}" ;;
          *pg_database_size*) echo 1048576 ;;
        esac ;;
    esac ;;
esac
exit 0
DOCKER
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"

run() { : >"$FAKE_STATE/calls"; : >"$FAKE_STATE/sql"; bash "$TASK" "$@" <"${STDIN_FILE:-/dev/null}" >"$WORK/out" 2>&1; }
key_input() { printf '%s\n' "$1" >"$WORK/stdin"; STDIN_FILE="$WORK/stdin"; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; for file in "$STATUS_DIR"/*.json; do [ -f "$file" ] && cat "$file"; done; exit 1; }

# --- guards ---
printf 'STACK_NAME=hub-test\nDB_MODE=bestaand\n' >"$WORK/env.bestaand"
cp "$STACK_DIR/.env" "$WORK/env.eigen"; cp "$WORK/env.bestaand" "$STACK_DIR/.env"
if run hub-test --timer; then fail "DB_MODE=bestaand refused"; fi
grep -q 'eigen database' "$WORK/out" || fail "mode message"
cp "$WORK/env.eigen" "$STACK_DIR/.env"
if run hub-test; then fail "no option"; fi
pass "only a stack with its own database and a known option"

if run hub-test --installeren; then fail "install without key"; fi
grep -q -- '--sleutel-zetten' "$WORK/out" || fail "key hint"
cmp -s "$WORK/env.eigen" "$STACK_DIR/.env" || fail "refused install leaves .env unchanged"
KEY="$STACK_DIR/server/secrets/master-key"
pass "--installeren refuses without a master key and leaves .env unchanged"

key_input kort
if run hub-test --sleutel-zetten; then fail "short key"; fi
cmp -s "$WORK/env.eigen" "$STACK_DIR/.env" && [ ! -e "$KEY" ] || fail "a refused key leaves .env unchanged, so updates go on"
key_input een-hoofdsleutel-van-minstens-tweeendertig-tekens
run hub-test --sleutel-zetten || fail "set key"
[ "$(stat -c %a "$KEY")" = 400 ] || fail "key 0400"
key_input een-andere-hoofdsleutel-van-minstens-32-tekens
if run hub-test --sleutel-zetten; then fail "key never overwritten"; fi
grep -q 'nooit overschreven' "$WORK/out" || fail "overwrite message"
STDIN_FILE=/dev/null
pass "--sleutel-zetten stores the key once (0400) and never overwrites it"

if FAKE_NO_SPOOL=1 run hub-test --installeren; then fail "install without /wal-spool mount"; fi
grep -q '0002 hub-test --force' "$WORK/out" || fail "spool mount hint"
pass "refuses when the database has no /wal-spool mount yet"

run hub-test --installeren || fail "install"
HOME_DIR="$(sed -n 's/^BACKUP_HOME=//p' "$STACK_DIR/.env")"
[ "$HOME_DIR" = "$STACK_DIR/server" ] || fail "BACKUP_HOME written"
grep -q '^BACKUP_CHAIN=off$' "$STACK_DIR/.env" && grep -q '^KEEP_HUB_DUMPS=1$' "$STACK_DIR/.env" || fail "retention settings written"
grep -q "ALTER SYSTEM SET archive_mode = on" "$FAKE_STATE/sql" || fail "archive_mode on"
grep -q "archive_command = 'if \[ -f /wal-spool/%f \]" "$FAKE_STATE/sql" || fail "archive_command"
grep -q "wal_recycle = off" "$FAKE_STATE/sql" || fail "wal_recycle off"
grep -q "docker restart hub-test-db-1" "$FAKE_STATE/calls" || fail "database restarted for archive_mode"
grep -q "chown 70:70 $SPOOL" "$FAKE_STATE/calls" || fail "spool owned by postgres"
for unit in hub-wal.timer hub-wal.service hub-pg-dump.timer hub-pg-dump.service hub-back-ups.timer hub-back-ups-zichtbaar.path hub-schijfruimte.timer; do
  [ -f "$SYSTEMD_DIR/$unit" ] || fail "unit $unit"
done
grep -q "PG_CONTAINER=hub-test-db-1" "$SYSTEMD_DIR/hub-pg-dump.service" || fail "dump against the stack's database"
grep -q "APP_DIR=$HOME_DIR" "$SYSTEMD_DIR/hub-pg-dump.service" || fail "dump into BACKUP_HOME"
grep -q "hub-test --timer" "$SYSTEMD_DIR/hub-wal.service" || fail "wal unit"
grep -q "0005-back-ups-zichtbaar.sh hub-test" "$SYSTEMD_DIR/hub-back-ups-zichtbaar.service" || fail "0005 for this stack"
if grep -q "summarize_wal = on" "$FAKE_STATE/sql"; then fail "no WAL summaries without a chain"; fi
base="$(find "$STACK_DIR/backups/base" -name 'base-*.tar.enc' -printf '%f\n')"
[[ "$base" =~ ^base-[0-9]{8}-[0-9]{6}-000000010000000000000003\.tar\.enc$ ]] || fail "base backup published with its first segment ($base)"
[ -f "$STACK_DIR/backups/base/$base.hmac" ] || fail "base .hmac"
[ "$(stat -c %a "$STACK_DIR/backups/base/$base")" = 640 ] || fail "base readable for the app group"
grep -q '"archive_mode":"on"' "$STATUS_DIR/wal.json" || fail "wal.json"
pass "--installeren turns on archiving, installs all backup units and publishes the first base backup"

# --- shipping ---
head -c 65536 /dev/urandom >"$WORK/segment"
cp "$WORK/segment" "$SPOOL/000000010000000000000004"
printf 'history' >"$SPOOL/00000002.history"
printf 'half' >"$SPOOL/000000010000000000000005.tmp"
run hub-test --timer || fail "timer"
out="$STACK_DIR/backups/wal/wal-000000010000000000000004.gz.enc"
[ -s "$out" ] && [ -s "$out.hmac" ] || fail "WAL shipped with .hmac"
[ -s "$STACK_DIR/backups/wal/wal-00000002.history.gz.enc" ] || fail "history shipped"
[ ! -e "$SPOOL/000000010000000000000004" ] || fail "spool file removed after shipping"
[ -e "$SPOOL/000000010000000000000005.tmp" ] || fail "half-written file left alone"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$KEY" <"$out" | gzip -dc | cmp -s - "$WORK/segment" || fail "WAL round trip"
[ "$(stat -c %a "$out")" = 640 ] || fail "WAL readable for the app group"
grep -q '"not_on_drive":3' "$STATUS_DIR/wal.json" || fail "three files not on Drive yet"
pass "--timer encrypts finished WAL files into the mirror and empties the spool"

# --- retention ---
touch -d '2 days ago' "$out" "$out.hmac" "$STACK_DIR/backups/wal/wal-00000002.history.gz.enc" "$STACK_DIR/backups/base/$base"
printf '{"names":["wal-000000010000000000000004.gz.enc","%s","../../etc/passwd"]}\n' "$base" >"$REQUEST_DIR/drive-gekopieerd.json"
run hub-test --timer || fail "timer prune"
[ ! -e "$out" ] && [ ! -e "$out.hmac" ] || fail "old WAL on Drive removed locally"
[ -e "$STACK_DIR/backups/wal/wal-00000002.history.gz.enc" ] || fail "old WAL not on Drive stays"
[ -e "$STACK_DIR/backups/base/$base" ] || fail "newest base always stays"
cp "$WORK/segment" "$SPOOL/000000010000000000000006"
printf '{"names":["wal-000000010000000000000006.gz.enc"]}\n' >"$REQUEST_DIR/drive-gekopieerd.json"
run hub-test --timer || fail "timer fresh"
[ -e "$STACK_DIR/backups/wal/wal-000000010000000000000006.gz.enc" ] || fail "a fresh WAL on Drive stays one day"
pass "a local copy goes only when it is on Drive and older than a day; the newest base stays"

FAKE_FAILED=3 FAKE_LAST_FAILED=2026-12-21T20:05:00Z run hub-test --timer || fail "timer status"
grep -q '"failed_count":3' "$STATUS_DIR/wal.json" || fail "failed count"
grep -q '"last_failed_at":"2026-12-21T20:05:00Z"' "$STATUS_DIR/wal.json" || fail "last failure"
pass "wal.json reports the archiver failures for Bewaking"

mv "$KEY" "$WORK/key.bak"
if run hub-test --timer; then fail "timer without key"; fi
grep -q 'Geen hoofdsleutel' "$STATUS_DIR/wal.json" || fail "missing key in status"
mv "$WORK/key.bak" "$KEY"
pass "without the master key the WAL stays in the spool and the status says why"

# --- start segment ---
source "$STACK_DIR/repo/ops/servertaken/lib.sh"
STACK=hub-test; use_stack hub-test
source "$STACK_DIR/repo/ops/servertaken/back-up-lib.sh"
printf '"WAL-Ranges": [\n{ "Timeline": 2, "Start-LSN": "1A/FF000028", "End-LSN": "1A/FF000100" }\n]\n' >"$WORK/manifest"
[ "$(start_segment "$WORK/manifest")" = 000000020000001A000000FF ] || fail "segment from LSN"
printf '{}' >"$WORK/manifest"
if start_segment "$WORK/manifest"; then fail "no range"; fi
pass "start_segment turns the manifest's start LSN into a WAL file name"
