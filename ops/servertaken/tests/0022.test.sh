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
out="" data="" url="" header="" dump="" code=0
while [ $# -gt 0 ]; do
  case "$1" in
    -o) out="$2"; shift ;;
    -D) dump="$2"; shift ;;
    -w) code=1; shift ;;
    --retry) shift ;;
    --data-binary) data="$2"; shift ;;
    -H) case "$2" in @*) header="$(cat "${2#@}")" ;; esac; shift ;;
    --max-time|--max-filesize|--proto|-X) shift ;;
    http*) url="$1" ;;
  esac
  shift
done
echo "curl $url" >>"$FAKE_STATE/calls"
# With -w the status code is printed and the exit code is 0 (as real curl without -f); otherwise -f behaviour.
answer() { if [ "$code" = 1 ]; then printf '%s' "$1"; exit 0; fi; [ "$1" = 200 ] || exit 22; exit 0; }
[ "$header" = "Authorization: Bearer $(cat "$FAKE_STATE/token")" ] || answer 401
path="${url#https://prod.example}"
if [ -n "$data" ]; then printf '%s\n' "$data" >>"$FAKE_STATE/reports"; exit 0; fi
# Rate limit: while $FAKE_STATE/limit holds a number above 0, a GET answers 429 with Retry-After and counts down.
left="$(cat "$FAKE_STATE/limit" 2>/dev/null || echo 0)"
if [ "$left" -gt 0 ]; then
  echo $((left - 1)) >"$FAKE_STATE/limit"; echo limited >>"$FAKE_STATE/limited"
  [ -z "$dump" ] || printf 'HTTP/2 429\r\nretry-after: 7\r\n\r\n' >"$dump"
  answer 429
fi
case "$path" in
  "/api/backups/latest?kind=dump") src="$FAKE_SERVER/latest-dump.json" ;;
  "/api/backups/latest?kind=base") src="$FAKE_SERVER/latest-base.json" ;;
  /api/backups/files/*) src="$FAKE_SERVER/${path#/api/backups/files/}" ;;
  *) answer 404 ;;
esac
[ -f "$src" ] || answer 404
[ -z "$dump" ] || printf 'HTTP/2 200\r\n\r\n' >"$dump"
cp "$src" "$out"
answer 200
CURL
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
# Fake docker: a PostgreSQL that restores, migrates and replays.
echo "docker $*" >>"$FAKE_STATE/calls"
all="$*"
case "$1" in
  network|rm|cp) ;;
  pull) [ ! -e "$FAKE_STATE/pullfail" ] || exit 1 ;;
  # Enough log after the hit that a reader which stops early gives docker SIGPIPE (Melding: TAK-0527).
  logs) echo "LOG:  restored log file \"000000010000000000000004\" from archive"; seq -f 'LOG:  line %g' 20000 || exit 141 ;;
  inspect) echo true ;;
  run) case "$all" in *"artisan migrate"*) [ -z "${FAKE_MIGRATE_FAIL:-}" ] || { echo "SQLSTATE[42P01]: kapot"; exit 1; } ;;
    *back-ups:sleutelproef*) env_file="${all#*--env-file }"; cat "${env_file%% *}" >"$FAKE_STATE/proof-env"; echo "${FAKE_PROOF:-open}" ;; esac ;;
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
# Fake cosign: confirms a tag listed in $FAKE_STATE/signed and prints its digest like cosign's JSON.
cat >"$WORK/bin/cosign" <<'COSIGN'
#!/usr/bin/env bash
echo "cosign $*" >>"$FAKE_STATE/calls"
grep -qxF "${@: -1}" "$FAKE_STATE/signed" 2>/dev/null || exit 1
printf '[{"critical":{"image":{"docker-manifest-digest":"sha256:%s"}}}]' "$(printf 'd%.0s' $(seq 1 64))"
COSIGN
# Fake sleep: records the wait, never waits.
printf '#!/usr/bin/env bash\necho "sleep $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/sleep"
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"
BUILD="$(printf 'a1%.0s' $(seq 1 20))"; DIGEST="sha256:$(printf 'd%.0s' $(seq 1 64))"
printf '%s\n' "ghcr.io/danieldh00/aquatech-app:master" "ghcr.io/danieldh00/aquatech-app:$BUILD" >"$FAKE_STATE/signed"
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
printf '{"kind":"dump","file":{"name":"hub-20261221-013000.dump.enc","size":15,"made_at":"2026-12-21T00:30:00+00:00"},"wal":[],"production":{"tables":40,"migrations":120,"build":"%s"}}' "$BUILD" >"$FAKE_SERVER/latest-dump.json"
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
grep -q "cosign verify .*aquatech-app:$BUILD" "$FAKE_STATE/calls" || fail "signature of production's build checked"
grep -q "docker pull -q ghcr.io/danieldh00/aquatech-app@$DIGEST" "$FAKE_STATE/calls" || fail "app image pulled by verified digest"
grep -q "aquatech-app@$DIGEST php artisan migrate" "$FAKE_STATE/calls" || fail "migrations run with the verified digest"
pass "--nu restores the dump, migrates it with production's signed image, replays base + WAL and reports both outcomes"

# The pull API's rate limit (60 a minute, then 429 with Retry-After): the test waits and goes on (TAK-0329).
echo 3 >"$FAKE_STATE/limit"; : >"$FAKE_STATE/limited"
run --nu || fail "run with rate limit"
[ "$(wc -l <"$FAKE_STATE/limited")" = 3 ] || fail "three calls were limited"
[ "$(grep -c '^sleep 7$' "$FAKE_STATE/calls")" = 3 ] || fail "waited the Retry-After of the app after each 429"
grep '"kind":"keten"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"geslaagd"' || fail "replay test passed after 429s"
echo 99 >"$FAKE_STATE/limit"
API_RETRIES=2 run --nu && fail "an endless rate limit must fail the run"
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q 'niet worden opgehaald' || fail "gave up after API_RETRIES"
echo 0 >"$FAKE_STATE/limit"
pass "a 429 of the pull API waits for Retry-After and retries; an endless one fails after API_RETRIES"

# The app image: production's build when signed, else master; never unsigned, never a stale local copy.
printf '%s\n' "ghcr.io/danieldh00/aquatech-app:master" >"$FAKE_STATE/signed"
run --nu || fail "run with only master signed"
grep -q "aquatech-app@$DIGEST php artisan migrate" "$FAKE_STATE/calls" || fail "falls back to the signed master image"
: >"$FAKE_STATE/signed"
run --nu && fail "an unsigned app image must fail the dump test"
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q '"state":"mislukt".*geen bevestigde handtekening' || fail "unsigned image reported"
grep -q 'artisan migrate' "$FAKE_STATE/calls" && fail "no migration with an unsigned image"
printf '%s\n' "ghcr.io/danieldh00/aquatech-app:master" >"$FAKE_STATE/signed"; touch "$FAKE_STATE/pullfail"
run --nu && fail "a failed pull must fail the dump test"
grep -q 'artisan migrate' "$FAKE_STATE/calls" && fail "no migration with a local copy after a failed pull"
grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1 | grep -q 'kon niet worden opgehaald.*servertaak 0011' || fail "a failed pull names servertaak 0011"
rm "$FAKE_STATE/pullfail"
printf '%s\n' "ghcr.io/danieldh00/aquatech-app:master" "ghcr.io/danieldh00/aquatech-app:$BUILD" >"$FAKE_STATE/signed"
pass "only a signed app image pulled by digest migrates the restored dump; unsigned or unpullable fails the test"

# APP_IMAGE names one image outright, as a tag or already as a digest; both are checked and pulled by verified digest.
for ref in "registry.example:5000/aquatech-app:proef" "registry.example:5000/aquatech-app@$DIGEST"; do
  echo "$ref" >"$FAKE_STATE/signed"
  APP_IMAGE="$ref" run --nu || fail "run with APP_IMAGE=$ref"
  grep -qF "cosign verify" "$FAKE_STATE/calls" && grep -qF " $ref" "$FAKE_STATE/calls" || fail "signature of $ref checked"
  grep -qxF "docker pull -q registry.example:5000/aquatech-app@$DIGEST" "$FAKE_STATE/calls" || fail "$ref pulled by digest"
  grep -qF "aquatech-app:$BUILD" "$FAKE_STATE/calls" && fail "APP_IMAGE replaces production's build"
done
printf '%s\n' "ghcr.io/danieldh00/aquatech-app:master" "ghcr.io/danieldh00/aquatech-app:$BUILD" >"$FAKE_STATE/signed"
pass "APP_IMAGE works as repo:tag and as repo@sha256, also with a registry port"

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

# The app key from the vault (Melding: TAK-0539): proven on the restored dump, never on a command line.
printf '{"kind":"dump","file":{"name":"hub-20261221-013000.dump.enc","size":15,"made_at":"2026-12-21T00:30:00+00:00"},"wal":[],"production":{"tables":40,"migrations":120,"build":"%s"}}' "$BUILD" >"$FAKE_SERVER/latest-dump.json"
last_dump() { grep '"kind":"dump"' "$FAKE_STATE/reports" | tail -n1; }
run --nu || true
last_dump | grep -q '"state":"geslaagd".*0022 --app-sleutel-zetten' || fail "without the app key the test passes and says it was not tested"
APP_KEY="base64:$(printf 'k%.0s' $(seq 1 43))="
input "$APP_KEY"; run --app-sleutel-zetten || fail "store the app key"; STDIN_FILE=/dev/null
[ "$(stat -c %a "$CONFIG_DIR/app-key")" = 400 ] || fail "app key 0400"
grep -q "$(printf %s "$APP_KEY" | sha256sum | cut -c1-12)" "$WORK/out" || fail "fingerprint as the app shows it"
run --nu || true
last_dump | grep -q '"state":"geslaagd".*app-sleutel uit de kluis","ok":true' || fail "the app key opens the settings"
[ "$(cat "$FAKE_STATE/proof-env")" = "APP_KEY=$APP_KEY" ] || fail "the key goes in through a file"
if grep -rqF "$APP_KEY" "$FAKE_STATE/calls" "$FAKE_STATE/reports" "$WORK/out"; then fail "app key on a command line, in a report or in the log"; fi
# A wrong paste says what is wrong and leaves the stored key alone (Melding: TAK-0581).
refused() { # <pasted> <expected text>
  input "$1"; if run --app-sleutel-zetten; then fail "must be refused: $2"; fi; STDIN_FILE=/dev/null
  grep -q "$2.*niets opgeslagen" "$WORK/out" || fail "reason: $2"
  if [ -n "$1" ] && grep -qF "$1" "$WORK/out"; then fail "pasted value shown"; fi
  [ "$(cat "$CONFIG_DIR/app-key")" = "$APP_KEY" ] || fail "stored key replaced by a refused one"
}
refused 0123456789ab 'dit is de vingerafdruk'
refused "${APP_KEY#base64:}" "ontbreekt 'base64:'"
refused "${APP_KEY%kkk=}" 'niet compleet'
refused "$APP_KEY$APP_KEY" 'bevat te veel'
refused "${APP_KEY%k=}-=" 'verkeerd teken'
refused 'een-hoofdsleutel-van-minstens-tweeendertig-tekens-lang' 'niet de app-sleutel'
refused '' 'geen sleutel geplakt'
[ -z "$(find "$CONFIG_DIR" -name '.nieuw-*')" ] || fail "a refused key stays on disk"
FAKE_PROOF=dicht run --nu && fail "another app key must fail the run"
last_dump | grep -q '"state":"mislukt".*app-sleutel uit de kluis","ok":false' || fail "a wrong app key is reported"
FAKE_PROOF=ontbreekt run --nu || true
last_dump | grep -q '"state":"geslaagd".*nog geen proefwaarde' || fail "a backup without the value is a note"
pass "the app key from the vault is proven on the restored dump; a wrong one fails the test"

run --installeren || true
grep -q 'OnCalendar=Sun' "$SYSTEMD_DIR/hub-hersteltest-proxmox.timer" || fail "weekly timer"
grep -q -- '--nu' "$SYSTEMD_DIR/hub-hersteltest-proxmox.service" || fail "service runs the test"
pass "--installeren sets a weekly timer"
