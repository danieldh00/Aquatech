#!/usr/bin/env bash
# Tests servertaak 0026 (copies of the backups kept at home, ADR 0184) with a fake `curl` (the app's pull API, serving files
# from a directory), a fake `df`, `id` and `systemctl` on PATH, and real openssl and find.
# Run: bash ops/servertaken/tests/0026.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "${WORK:?}"' EXIT

export CONFIG_DIR="$WORK/etc" SYSTEMD_DIR="$WORK/units" FAKE_STATE="$WORK/state" FAKE_SERVER="$WORK/server"
COPIES="$WORK/data/kopie"
mkdir -p "$WORK/bin" "$FAKE_STATE" "$FAKE_SERVER" "$SYSTEMD_DIR" "$CONFIG_DIR"
TASK="$HERE/../0026-kopie-bewaren-proxmox.sh"
TOKEN="$(printf 'c%.0s' $(seq 1 64))"

printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\necho "systemctl $*" >>"$FAKE_STATE/calls"\n' >"$WORK/bin/systemctl"
# 100 GB in total; what is free comes from the test (in GB).
cat >"$WORK/bin/df" <<'DF'
#!/usr/bin/env bash
echo "Filesystem 1024-blocks Used Available Capacity Mounted on"
echo "/dev/x 104857600 1 $(( $(cat "$FAKE_STATE/free-gb") * 1048576 )) 1% /"
DF
cat >"$WORK/bin/curl" <<'CURL'
#!/usr/bin/env bash
# Fake pull API: GET serves files from FAKE_SERVER, POST keeps the last report.
out="" data="" url="" header=""
while [ $# -gt 0 ]; do
  case "$1" in
    -o) out="$2"; shift ;;
    --data-binary) data="$2"; shift ;;
    -H) case "$2" in @*) header="$(cat "${2#@}")" ;; esac; shift ;;
    -D|-w|--retry|--max-time|--max-filesize|--proto|-X) shift ;;
    http*) url="$1" ;;
  esac
  shift
done
echo "curl $url" >>"$FAKE_STATE/calls"
path="${url#https://prod.example}"
if [ -n "$data" ]; then echo "$path $data" >"$FAKE_STATE/report"; exit 0; fi
[ "$header" = "Authorization: Bearer $(cat "$CONFIG_DIR/token")" ] || { printf 401; exit 0; }
case "$path" in
  "/api/backups/latest?kind=dump") src="$FAKE_SERVER/latest-dump.json" ;;
  "/api/backups/latest?kind=base") src="$FAKE_SERVER/latest-base.json" ;;
  *) src="$FAKE_SERVER/${path#/api/backups/files/}" ;;
esac
[ -f "$src" ] || { printf 404; exit 0; }
cp "$src" "$out"; printf 200
CURL
chmod +x "$WORK/bin/"*
export PATH="$WORK/bin:$PATH"
echo 50 >"$FAKE_STATE/free-gb"

run() { : >"$FAKE_STATE/calls"; bash "$TASK" "$@" <"${STDIN_FILE:-/dev/null}" >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out" "$FAKE_STATE/report" 2>/dev/null; ls -lR "$COPIES" 2>/dev/null; exit 1; }
serve() { # <name>: a file on the server with the right .hmac
  printf 'inhoud van %s' "$1" >"$FAKE_SERVER/$1"
  local mac_key; mac_key="$( { printf 'aquatech-dump-hmac\n'; cat "$CONFIG_DIR/master-key"; } | sha256sum | cut -d' ' -f1)"
  openssl dgst -sha256 -mac HMAC -macopt "hexkey:$mac_key" -r "$FAKE_SERVER/$1" | cut -d' ' -f1 >"$FAKE_SERVER/$1.hmac"
}
latest() { # <dump|base> <name> [wal names...]
  local kind="$1" name="$2" wal=""; shift 2
  [ $# -eq 0 ] || wal="$(printf '"%s",' "$@")"
  printf '{"kind":"%s","file":{"name":"%s","size":10,"made_at":"2026-12-20T01:00:00+00:00"},"wal":[%s],"production":{"tables":40,"migrations":120,"build":""}}' "$kind" "$name" "${wal%,}" >"$FAKE_SERVER/latest-$kind.json"
}
wal() { printf 'wal-0000000100000000%08X.gz.enc' "$1"; }
age() { find "$COPIES" -maxdepth 1 -type f -name "$1" -exec touch -d "-$2 days" {} +; } # <pattern> <days>
report() { grep -q "^/api/backups/copy-result .*$1" "$FAKE_STATE/report"; }

if COPY_DIR="$COPIES" run --installeren; then fail "without the restore test"; fi
grep -q 'servertaak 0022' "$WORK/out" || fail "points at 0022"
for bad in / /data "/var/../etc" relatief; do
  if COPY_DIR="$bad" run --diagnose; then fail "folder $bad must be refused"; fi
done
echo https://prod.example >"$CONFIG_DIR/url"; echo "$TOKEN" >"$CONFIG_DIR/token"; echo een-hoofdsleutel-van-minstens-tweeendertig-tekens >"$CONFIG_DIR/master-key"
mkdir -p "$COPIES"; touch "$COPIES/iets-anders"
if COPY_DIR="$COPIES" run --installeren; then fail "a folder with other files"; fi
rm "${COPIES:?}/iets-anders"
COPY_DIR="$COPIES" run --installeren || fail "install without an app key"
grep -q 'app-sleutel overgeslagen' "$WORK/out" || fail "says that the app key is still missing"
grep -q 'OnCalendar=\*-\*-\* \*:20:00' "$SYSTEMD_DIR/hub-kopie-bewaren.timer" || fail "hourly timer"
grep -q 'start --no-block hub-kopie-bewaren.service' "$FAKE_STATE/calls" || fail "first round in the background"
APP_KEY="base64:$(printf 'k%.0s' $(seq 1 43))="; echo "$APP_KEY" >"$WORK/stdin"
STDIN_FILE="$WORK/stdin" run --installeren || fail "install again"
[ "$(cat "$CONFIG_DIR/app-key")" = "$APP_KEY" ] || fail "app key stored"
grep -q "app-sleutel:  $(printf %s "$APP_KEY" | sha256sum | cut -c1-12)" "$WORK/out" || fail "fingerprint shown"
if grep -qF "$APP_KEY" "$WORK/out" "$FAKE_STATE/calls"; then fail "app key in the output"; fi
[ "$(cat "$CONFIG_DIR/kopie-map")" = "$COPIES" ] || fail "folder remembered"
pass "--installeren needs 0022, asks for the app key once, remembers the folder and sets the timer"

B1=base-20261201-020000-000000010000000000000003.tar.enc
for name in hub-20261201-013000.dump.enc "$B1" "$(wal 3)" "$(wal 4)"; do serve "$name"; done
latest dump hub-20261201-013000.dump.enc; latest base "$B1" "$(wal 3)" "$(wal 4)"
run --nu || fail "first round"
for name in hub-20261201-013000.dump.enc "$B1" "$(wal 3)" "$(wal 4)"; do cmp -s "$FAKE_SERVER/$name" "$COPIES/$name" && [ -f "$COPIES/$name.hmac" ] || fail "$name kept"; done
report '"state":"ok".*"newest_dump":"hub-20261201-013000.dump.enc".*"dumps":1,"bases":1,"wal":2' || fail "report"
report "\"master_key\":\"$(sha256sum "$CONFIG_DIR/master-key" | cut -c1-12)\",\"app_key\":\"$(printf %s "$APP_KEY" | sha256sum | cut -c1-12)\"}" || fail "fingerprints of both keys"
if grep -qF -e "$APP_KEY" -e "$(cat "$CONFIG_DIR/master-key")" "$FAKE_STATE/report"; then fail "a key in the report"; fi
[ -z "$(ls -A "$COPIES/.bezig")" ] || fail "nothing left of the round, the token header included"
if grep -q "$TOKEN" "$WORK/out" "$FAKE_STATE/calls"; then fail "token shown"; fi
run --nu || fail "second round"
[ "$(grep -c '/files/' "$FAKE_STATE/calls")" = 0 ] || fail "nothing is fetched twice"
pass "a round keeps the dump, the full backup and its WAL files, and reports"

# The server is taken over: other content under a known name, and a new file that fails its check.
printf 'gewist' >"$FAKE_SERVER/hub-20261201-013000.dump.enc"
serve hub-20261202-013000.dump.enc; printf 'x' >>"$FAKE_SERVER/hub-20261202-013000.dump.enc"; latest dump hub-20261202-013000.dump.enc
age '*' 60
run --nu && fail "a damaged file must fail the round"
grep -q 'inhoud van' "$COPIES/hub-20261201-013000.dump.enc" || fail "a copy is never replaced"
[ ! -e "$COPIES/hub-20261202-013000.dump.enc" ] || fail "a file that fails its check is not kept"
[ -f "$COPIES/$(wal 3)" ] || fail "a failed round removes nothing"
report '"state":"fout","message":"hub-20261202-013000.dump.enc klopt niet' || fail "reported"
# The bad dump stays the newest until the next night; WAL goes on coming in.
serve "$(wal 5)"; latest base "$B1" "$(wal 3)" "$(wal 4)" "$(wal 5)"; run --nu && fail "still a damaged dump"
[ -f "$COPIES/$(wal 5)" ] || fail "a bad dump does not hold up the WAL files"
report 'hub-20261202-013000.dump.enc klopt niet' || fail "the first error is the one reported"
rm -f "${COPIES:?}/$(wal 5)" "$COPIES/$(wal 5).hmac" "${FAKE_SERVER:?}/$(wal 5)"; latest base "$B1" "$(wal 3)" "$(wal 4)"
latest dump '../../etc/passwd'; run --nu && fail "a strange name must fail"
pass "a server that was taken over cannot change a copy or slip in a damaged file"

echo 8 >"$FAKE_STATE/free-gb"; serve hub-20261202-013000.dump.enc; latest dump hub-20261202-013000.dump.enc
run --nu && fail "a full disk must stop the round"
report '"state":"fout","message":"De schijf van de VM is te vol' || fail "full disk reported"
grep -q '/files/' "$FAKE_STATE/calls" && fail "nothing fetched on a full disk"
# Copies past their days (aged 60 days above) go, so that a full disk frees itself; the newest three always stay.
for day in 21 22 23 24; do printf x >"$COPIES/hub-202611$day-013000.dump.enc"; printf x >"$COPIES/hub-202611$day-013000.dump.enc.hmac"; done
age 'hub-*' 60; run --nu && fail "still full"
[ "$(cd "$COPIES" && ls hub-*.dump.enc | xargs)" = "hub-20261123-013000.dump.enc hub-20261124-013000.dump.enc hub-20261201-013000.dump.enc" ] || fail "a full disk frees expired copies only"
age 'hub-*' 5; serve hub-20261202-013000.dump.enc; run --nu && fail "still full, nothing expired"
[ "$(cd "$COPIES" && ls hub-*.dump.enc | wc -l)" = 3 ] || fail "copies within their days stay on a full disk"
echo 50 >"$FAKE_STATE/free-gb"
pass "nothing is fetched when less than 10% of the disk would stay free"

# One WAL file gone: the ones after it still come in, and the round says what is missing.
serve "$(wal 6)"; latest base "$B1" "$(wal 3)" "$(wal 4)" "$(wal 5)" "$(wal 6)"
run --nu && fail "a missing WAL file must fail the round"
[ -f "$COPIES/$(wal 6)" ] || fail "later WAL still fetched"
report "$(wal 5) kon niet worden opgehaald" || fail "names the missing file"
latest base "$B1" "$(wal 3)" "$(wal 4)" "$(wal 6)"
pass "a missing WAL file is named and does not hold up the rest"

# Clean-up: by the day it was fetched, and always the newest three dumps and two full backups.
for day in 03 04 05 06; do serve "hub-202612$day-013000.dump.enc"; latest dump "hub-202612$day-013000.dump.enc"; run --nu || fail "day $day"; done
B2=base-20261208-020000-000000010000000000000010.tar.enc; B3=base-20261215-020000-000000010000000000000020.tar.enc
for name in "$B2" "$B3"; do serve "$name"; done
for number in $(seq 5 32); do serve "$(wal "$number")"; done
latest base "$B2" "$(wal 16)"; 
# What was archived between the last round and the new full backup is in no list, but the older one needs it.
rm "${FAKE_SERVER:?}/$(wal 9)"
run --nu && fail "a hole before the new full backup must fail the round"
report "$(wal 9) kon niet worden opgehaald" || fail "names the hole"
serve "$(wal 9)"; run --nu || fail "second base"
for number in $(seq 3 16); do [ -f "$COPIES/$(wal "$number")" ] || fail "WAL $number between two full backups"; done
age '*' 13; latest base "$B3" "$(wal 32)"; run --nu || fail "third base"
[ "$(find "$COPIES" -name 'base-*.tar.enc' | wc -l)" = 3 ] || fail "13 days old: everything stays"
age 'base-*' 15; age 'wal-*' 15; age 'hub-*' 31; run --nu || fail "clean-up"
[ "$(cd "$COPIES" && ls base-*.tar.enc | xargs)" = "$B2 $B3" ] || fail "newest two full backups stay"
[ "$(cd "$COPIES" && ls wal-*.gz.enc | xargs)" = "$(for number in $(seq 16 32); do wal "$number"; echo; done | xargs)" ] || fail "WAL from the oldest kept full backup on stays"
[ "$(cd "$COPIES" && ls hub-*.dump.enc | xargs)" = "hub-20261204-013000.dump.enc hub-20261205-013000.dump.enc hub-20261206-013000.dump.enc" ] || fail "newest three dumps stay"
[ "$(find "$COPIES" -name '*.hmac' | wc -l)" = 22 ] || fail "the .hmac goes with its file"
pass "old copies go after 30 and 14 days, never the newest ones"

# The database was rebuilt: the same WAL names with other content.
B4=base-20261220-020000-000000010000000000000010.tar.enc
serve "$B4"; serve "$(wal 16)"; latest base "$B4" "$(wal 16)"
run --nu || fail "new row"
[ "$(cd "$COPIES" && ls base-*.tar.enc wal-*.gz.enc | xargs)" = "$B4 $(wal 16)" ] || fail "only the new row in the folder"
[ -f "$(echo "$COPIES"/oud-*/"$B3")" ] && [ -f "$(echo "$COPIES"/oud-*/"$(wal 32)")" ] || fail "the old row is kept apart"
find "$COPIES"/oud-* -type f -exec touch -d '-31 days' {} +; run --nu || fail "old row clean-up"
[ -z "$(find "$COPIES" -name 'oud-*')" ] || fail "the old row goes after 30 days"
# Rebuilt again, now with a first full backup past the last one: the WAL file under the same name has other content.
B5=base-20261222-020000-000000010000000000000012.tar.enc; B6=base-20261223-020000-000000010000000000000012.tar.enc
serve "$(wal 18)"; latest base "$B4" "$(wal 16)" "$(wal 17)" "$(wal 18)"; run --nu || fail "row before the rebuild"
serve "$B5"; latest base "$B5" "$(wal 18)"; run --nu || fail "ordinary next full backup"
[ -z "$(find "$COPIES" -name 'oud-*')" ] || fail "the same content is the same row"
printf 'andere database' >"$FAKE_SERVER/$(wal 18)"
openssl dgst -sha256 -mac HMAC -macopt "hexkey:$( { printf 'aquatech-dump-hmac\n'; cat "$CONFIG_DIR/master-key"; } | sha256sum | cut -d' ' -f1)" -r "$FAKE_SERVER/$(wal 18)" | cut -d' ' -f1 >"$FAKE_SERVER/$(wal 18).hmac"
serve "$B6"; latest base "$B6" "$(wal 18)"; run --nu || fail "rebuilt past the last start"
[ "$(cat "$COPIES/$(wal 18)")" = "andere database" ] && [ -f "$(echo "$COPIES"/oud-*/"$B5")" ] || fail "other content under a known name is a new row"
pass "a rebuilt database gets a row of its own; the old one stays 30 days"

rm "${COPIES:?}/.aquatech-kopie"
run --nu && fail "a share that is not mounted must stop the round"
grep -q 'gekoppeld' "$WORK/out" || fail "says so"
pass "without the marker file nothing is written"
