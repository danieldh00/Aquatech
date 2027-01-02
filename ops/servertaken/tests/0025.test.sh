#!/usr/bin/env bash
# Tests servertaak 0025 (go-live check, Melding: TAK-0539) with a fake `docker` and `id` on PATH.
# Run: bash ops/servertaken/tests/0025.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0025-livegang-controle.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" DOCKER_DATA_ROOT="$WORK" MIN_DISK_GB=0 MEMINFO="$WORK/meminfo"
STACK_DIR="$HUB_ROOT/hub-test"; STATUS="$STACK_DIR/update/status"
mkdir -p "$STATUS" "$STACK_DIR/update/request" "$STACK_DIR/secrets" "$STACK_DIR/server/secrets" "$WORK/bin" "$FAKE_STATE"
echo 'MemAvailable: 1024000 kB' >"$MEMINFO"
echo de-hoofdsleutel >"$STACK_DIR/server/secrets/master-key"; echo base64:app-sleutel >"$STACK_DIR/secrets/app_key"

now() { date -u -d "${1:-now}" +%Y-%m-%dT%H:%M:%SZ; }
good() {
  printf 'STACK_NAME=hub-test\nDB_MODE=eigen\nIMAGE_CHANNEL=master\nAPP_URL=https://winkel.example\nINGRESS=cloudflared\nEGRESS=open\nMAIL_ALWAYS_TO=\nBACKUP_HOME=%s/server\n' "$STACK_DIR" >"$STACK_DIR/.env"
  printf '{"archive_mode":"on","newest_shipped_at":"%s","error":"","checked_at":"%s"}' "$(now '-5 min')" "$(now)" >"$STATUS/wal.json"
  printf '{"current":"abc1234","opsBehind":false}' >"$STATUS/status.json"
  printf '{"files":["base-%s-020000-000000010000000000000003.tar.enc"]}' "$(date -d '-2 day' +%Y%m%d)" >"$STACK_DIR/update/request/drive-gekopieerd.json"
  printf 'dump|geslaagd|%s|t\nketen|geslaagd|%s|f\n' "$(now '-1 day')" "$(now '-1 day')" >"$FAKE_STATE/runs"
  echo f >"$FAKE_STATE/old-table-gone"; echo '3|3|' >"$FAKE_STATE/copied"
  rm -f "$FAKE_STATE/broken" "$FAKE_STATE/extra"
}
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
cat >"$WORK/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
tr "\n" " " <<<"$*" >>"$FAKE_STATE/calls"; echo >>"$FAKE_STATE/calls"
case "$1" in
  # Containers are found by service; after an update their number is no longer 1. <service>-b is the set without visitors.
  ps) service="$(grep -o 'compose.service=[a-z-]*' <<<"$*")"; service="${service#*=}"
    echo "$service-7"; grep -x "$service-b" "$FAKE_STATE/extra" 2>/dev/null ;;
  inspect) case "$*" in *nl.aquatech.slot*) [[ "$*" == *-b ]] && echo b || echo a; exit 0 ;; esac
    grep -qx "${@: -1}" "$FAKE_STATE/broken" 2>/dev/null && echo "running unhealthy" || echo "running healthy" ;;
  exec) case "$*" in
      *to_regclass*) cat "$FAKE_STATE/old-table-gone" ;;
      *purchase_order_documents*) cat "$FAKE_STATE/copied" ;;
      *) cat "$FAKE_STATE/runs" ;;
    esac ;;
esac
DOCKER
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
run() { bash "$TASK" hub-test >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out"; exit 1; }
set_env() { sed -i "/^$1=/d" "$STACK_DIR/.env"; echo "$1=$2" >>"$STACK_DIR/.env"; }

good; before="$(find "$HUB_ROOT" -type f -exec sha256sum {} + | sort)"
run || fail "everything green"
if grep -q FOUT "$WORK/out"; then fail "no red line"; fi
grep -q "hoofdsleutel: vingerafdruk $(sha256sum "$STACK_DIR/server/secrets/master-key" | cut -c1-12)" "$WORK/out" || fail "fingerprint of the master key"
grep -q "app-sleutel: vingerafdruk $(printf base64:app-sleutel | sha256sum | cut -c1-12)" "$WORK/out" || fail "fingerprint of the app key without white space"
if grep -q -e de-hoofdsleutel -e base64:app-sleutel "$WORK/out" "$FAKE_STATE/calls"; then fail "a key was shown"; fi
[ "$(find "$HUB_ROOT" -type f -exec sha256sum {} + | sort)" = "$before" ] || fail "nothing changed on the server"
if grep -vE '^(inspect|exec|ps) ' "$FAKE_STATE/calls" | grep -q .; then fail "only reading docker commands"; fi
grep -q 'oude orderbestanden: 3 van 3 overgezet' "$WORK/out" || fail "count of the old order documents"
pass "a server that is ready: every line green, no key shown, nothing changed"

# Every fault turns exactly its own line red.
one_red() { # <text of the line> <what>
  if run; then fail "$2: must fail"; fi
  [ "$(grep -c '\[FOUT\]' "$WORK/out")" = 1 ] && grep -q "\[FOUT\] $1" "$WORK/out" || fail "$2: one red line"
  good
}
set_env IMAGE_CHANNEL develop; one_red 'versies' "channel"
set_env APP_URL https://develop.example; one_red 'adres' "test address"
set_env EGRESS dicht; one_red 'uitgang' "closed egress"
set_env EGRESS test; one_red 'uitgang: teststand' "egress of a test stand"
set_env MAIL_SETTINGS_WIN false; one_red 'mail' "mail settings"
set_env MAIL_ALWAYS_TO test@example.test; one_red 'mail' "mail to one address"
set_env TESTDATA aan; one_red 'testdata' "test data"
echo tunnel-7 >"$FAKE_STATE/broken"; one_red 'onderdelen: niet gezond: tunnel' "tunnel"
sed -i 's/"opsBehind":false/"opsBehind":true/' "$STATUS/status.json"; one_red 'serverbestanden: ouder' "server files"
sed -i 's/"opsBehind":false/"opsBehind":null/' "$STATUS/status.json"; one_red 'serverbestanden: niet te bepalen' "server files unknown"
sed -i 's/"on"/"off"/' "$STATUS/wal.json"; one_red 'WAL-archief' "archive off"
printf '{"archive_mode":"on","newest_shipped_at":"%s","error":"","checked_at":"%s"}' "$(now '-3 hour')" "$(now)" >"$STATUS/wal.json"; one_red 'WAL-archief' "old WAL"
rm "$STACK_DIR/update/request/drive-gekopieerd.json"; one_red 'basisback-up' "no base on Drive"
sed -i 's/keten|geslaagd/keten|mislukt/' "$FAKE_STATE/runs"; one_red 'hersteltest tot op de minuut: mislukt' "failed replay"
sed -i "s/^dump|geslaagd|[^|]*/dump|geslaagd|$(now '-20 day')/" "$FAKE_STATE/runs"; one_red 'hersteltest van de nachtelijke dump' "old dump test"
sed -i 's/|t$/|f/' "$FAKE_STATE/runs"; one_red 'app-sleutel' "app key not proven"
MIN_DISK_GB=999999 one_red 'schijf' "disk"
MIN_MEMORY_MB=999999 one_red 'geheugen' "memory"
echo ssr-7 >"$FAKE_STATE/broken"; echo ssr-b >"$FAKE_STATE/extra"; one_red 'onderdelen: niet gezond: ssr' "the set of the visitors, not the one next to it"
echo app-b | tee "$FAKE_STATE/broken" >"$FAKE_STATE/extra"; run || fail "a broken set without visitors is not a fault"; good
mkdir "$STACK_DIR/edge"; echo a >"$STACK_DIR/edge/slot"; echo hub-edge-7 >"$FAKE_STATE/broken"; one_red 'onderdelen: niet gezond: hub-edge' "the entrance"
echo '3|2|IO2027-0007' >"$FAKE_STATE/copied"; one_red 'oude orderbestanden: 2 van 3 overgezet, zonder kopie bij IO2027-0007' "a document without a copy"
: >"$FAKE_STATE/copied"; one_red 'oude orderbestanden: niet te tellen' "a failed count is never green"
: >"$FAKE_STATE/old-table-gone"; : >"$FAKE_STATE/copied"; one_red 'oude orderbestanden: niet te tellen' "no answer about the table"
echo t >"$FAKE_STATE/old-table-gone"; run || fail "the old table is gone"; if grep -q orderbestanden "$WORK/out"; then fail "no line without the old table"; fi; good
pass "every fault turns its own line red and the exit code to 1"

: >"$FAKE_STATE/runs"
if run; then fail "no restore test yet"; fi
[ "$(grep -c 'nog nooit gedaan' "$WORK/out")" = 2 ] || fail "both tests missing"
set_env DB_MODE bestaand
if run; then fail "a stack next to a shared database is refused"; fi
pass "without a restore test two red lines; only a stand-alone stack"
