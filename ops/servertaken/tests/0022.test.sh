#!/usr/bin/env bash
# Tests servertaak 0022 (restore test on the home Proxmox, ADR 0165) with a fake `curl` (the app's pull API, serving
# files from a directory), a fake `docker`, `id` and `systemctl` on PATH, and real openssl, gzip and tar.
# Run: bash ops/servertaken/tests/0022.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT

export CONFIG_DIR="$WORK/etc" WORK_ROOT="$WORK/var" SYSTEMD_DIR="$WORK/units" FAKE_STATE="$WORK/state" FAKE_SERVER="$WORK/server" READY_POLL_SEC=0
mkdir -p "$WORK/repo/ops/servertaken" "$WORK/bin" "$FAKE_STATE" "$FAKE_SERVER" "$SYSTEMD_DIR"
cp "$REPO_SRC"/ops/servertaken/*.sh "$WORK/repo/ops/servertaken/"
cp "$REPO_SRC"/ops/compose*.yaml "$WORK/repo/ops/"
TASK="$WORK/repo/ops/servertaken/0022-hersteltest-proxmox.sh"
KEY_TEXT='een-hoofdsleutel-van-minstens-tweeendertig-tekens'
TOKEN="$(printf 'c%.0s' $(seq 1 64))"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
cat >"$WORK/bin/systemctl" <<'SYSTEMCTL'
#!/usr/bin/env bash
echo "systemctl $*" >>"$FAKE_STATE/calls"
case "$*" in *is-active*) exit 1 ;; esac
exit 0
SYSTEMCTL
cat >"$WORK/bin/curl" <<'CURL'
#!/usr/bin/env bash
# Fake pull API: GET serves files from FAKE_SERVER, POST appends the body to reports; records the auth header file.
out="" data="" url="" header=""
while [ $# -gt 0 ]; do
  case "$1" in
    -o) out="$2"; shift ;;
    --data-binary) data="$2"; shift ;;
    -H) case "$2" in @*) header="$(cat "${2#@}")" ;; esac; shift ;;
    --max-time|--proto|-X) shift ;;
    http*) url="$1" ;;
  esac
  shift
done
echo "curl $url" >>"$FAKE_STATE/calls"
[ "$header" = "Authorization: Bearer $(cat "$FAKE_STATE/token")" ] || exit 22
path="${url#https://prod.example}"
if [ -n "$data" ]; then printf '%s\n' "$data" >>"$FAKE_STATE/reports"; exit 0; fi
case "$path" in
  "/api/backups/latest?kind=dump") src="$FAKE_SERVER/latest-dump.json" ;;
  "/api/backups/latest?kind=base") src="$FAKE_SERVER/latest-base.json" ;;
  /api/backups/files/*) src="$FAKE_SERVER/${path#/api/backups/files/}" ;;
  *) exit 22 ;;
esac
[ -f "$src" ] || exit 22
cp "$src" "$out"
CURL
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: a PostgreSQL that restores, migrates and replays.
echo "docker $*" >>"$FAKE_STATE/calls"
all="$*"
case "$1" in
  network|rm|cp|pull) ;;
  logs) echo "LOG:  restored log file \"000000010000000000000004\" from archive" ;;
  inspect) echo true ;;
  run) case "$all" in *"artisan migrate"*) [ -z "${FAKE_MIGRATE_FAIL:-}" ] || { echo "SQLSTATE[42P01]: kapot"; exit 1; } ;; esac ;;
  exec)
    case "$all" in
      *pg_isready*) ;;
      *"pg_restore -l"*) cat >/dev/null; printf '%s\n' "1; 2615 2200 SCHEMA - hub app" "2; 1259 16385 TABLE hub users app" ;;
      *pg_restore*) ;;
      *pg_is_in_recovery*) echo f ;;
      *psql*)
        cat >/dev/null 2>&1 || true
        case "$all" in *information_schema.tables*) echo "${FAKE_TABLES:-40}" ;; *hub.migrations*) echo 120 ;; esac ;;
    esac ;;
esac
exit 0
DOCKER
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"
echo "$TOKEN" >"$FAKE_STATE/token"

run() { : >"$FAKE_STATE/calls"; : >"$FAKE_STATE/reports"; bash "$TASK" "$@" <"${STDIN_FILE:-/dev/null}" >"$WORK/out" 2>&1; }
input() { printf '%s\n' "$1" >"$WORK/stdin"; STDIN_FILE="$WORK/stdin"; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; cat "$FAKE_STATE/reports" 2>/dev/null; exit 1; }
encrypt_to() { # <plain file> <encrypted file>: encrypted with the master key, with .hmac
  openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$CONFIG_DIR/master-key" <"$1" >"$2"
  mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$CONFIG_DIR/master-key"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$2" | cut -d' ' -f1 >"$2.hmac"
}

if run --nu; then fail "run without settings"; fi
grep -q -- '--instellen' "$WORK/out" || fail "settings hint"
if run --instellen http://prod.example; then fail "plain http refused"; fi
input kort
if run --instellen https://prod.example; then fail "short token"; fi
input "$TOKEN"
run --instellen https://prod.example || fail "settings"
[ "$(stat -c %a "$CONFIG_DIR/token")" = 400 ] || fail "token 0400"
input "$KEY_TEXT"
run --sleutel-zetten || fail "key"
[ "$(stat -c %a "$CONFIG_DIR/master-key")" = 400 ] || fail "key 0400"
STDIN_FILE=/dev/null
pass "--instellen takes only https and a full token; secrets are root-only"

# The newest dump and a base backup with two WAL files on the fake production server.
printf 'pg_dump-archief' >"$WORK/dump"
encrypt_to "$WORK/dump" "$FAKE_SERVER/hub-20261221-013000.dump.enc"
printf '{"kind":"dump","file":{"name":"hub-20261221-013000.dump.enc","size":15,"made_at":"2026-12-21T00:30:00+00:00"},"wal":[],"production":{"tables":40,"migrations":120}}' >"$FAKE_SERVER/latest-dump.json"
mkdir -p "$WORK/basedir"; echo 17 >"$WORK/basedir/PG_VERSION"; tar -cf "$WORK/base.tar" -C "$WORK/basedir" PG_VERSION
BASE=base-20261220-020000-000000010000000000000003.tar.enc
encrypt_to "$WORK/base.tar" "$FAKE_SERVER/$BASE"
for segment in 000000010000000000000003 000000010000000000000004; do
  head -c 1024 /dev/urandom | gzip -c >"$WORK/$segment.gz"
  encrypt_to "$WORK/$segment.gz" "$FAKE_SERVER/wal-$segment.gz.enc"
done
printf '{"kind":"base","file":{"name":"%s","size":10,"made_at":"2026-12-20T01:00:00+00:00"},"wal":["wal-000000010000000000000003.gz.enc","wal-000000010000000000000004.gz.enc"],"production":{"tables":40,"migrations":120}}' "$BASE" >"$FAKE_SERVER/latest-base.json"

run --nu || fail "run"
[ "$(grep -c '"state":"bezig"' "$FAKE_STATE/reports")" = 2 ] || fail "both tests report bezig first"
grep -q '"kind":"dump".*"state"' "$FAKE_STATE/reports" || true
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"geslaagd"' || fail "dump test passed"
grep '"kind":"keten"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"geslaagd"' || fail "replay test passed"
grep '"kind":"keten"' "$FAKE_STATE/reports" | tail -n1 | grep -q 'Laatste WAL-bestand teruggespeeld","ok":true' || fail "last WAL replayed"
grep -q 'artisan migrate' "$FAKE_STATE/calls" || fail "migrations of the production image"
grep -q -- '--network hub-hersteltest-net' "$FAKE_STATE/calls" || fail "throw-away network"
grep -q "network create --internal" "$FAKE_STATE/calls" || fail "internal network"
if grep -rq "$TOKEN" "$FAKE_STATE/calls" "$WORK/out"; then fail "token never on a command line or in the log"; fi
[ ! -e "$WORK_ROOT/.auth" ] || fail "auth header file removed"
[ -z "$(find "$WORK_ROOT" -mindepth 1 -maxdepth 1 -type d)" ] || fail "work directories removed"
pass "--nu restores the dump, migrates it, replays base + WAL and reports both outcomes"

FAKE_MIGRATE_FAIL=1 run --nu && fail "failed migration must fail the run"
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"mislukt".*kapot' || fail "migration failure reported"
pass "a failing migration is reported as mislukt with the error"

printf 'x' >>"$FAKE_SERVER/wal-000000010000000000000004.gz.enc"
run --nu && fail "tampered WAL must fail"
grep '"kind":"keten"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"mislukt"' || fail "tampered WAL reported"
pass "a WAL file that does not match its .hmac stops the replay test"

rm "$FAKE_SERVER/latest-dump.json"
run --nu && fail "missing dump"
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q 'niet worden opgehaald' || fail "missing dump reported"
pass "a dump the app cannot hand out is reported"

run --installeren || true
grep -q 'OnCalendar=Sun' "$SYSTEMD_DIR/hub-hersteltest-proxmox.timer" || fail "weekly timer"
grep -q -- '--nu' "$SYSTEMD_DIR/hub-hersteltest-proxmox.service" || fail "service runs the test"
pass "--installeren sets a weekly timer"
