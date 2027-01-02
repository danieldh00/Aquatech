#!/usr/bin/env bash
# Tests the fixed command of a stand-alone server (deploy/vps/servertaken.sh, Melding: TAK-0335) with a fake `curl`
# that serves files of this repository, fake server tasks and a fake `id` and `systemctl` on PATH.
# Run: bash ops/servertaken/tests/vps-servertaken.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPO_SRC="$(cd "$HERE/../../.." && pwd)"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" APPS01_DIR="$WORK/apps01" FAKE_STATE="$WORK/state" FAKE_REPO="$WORK/github"
STACK_DIR="$HUB_ROOT/hub-test"; LEDGER="$STACK_DIR/update/status/host-tasks.json"
SHA=0123456789abcdef0123456789abcdef01234567
mkdir -p "$WORK/bin" "$FAKE_STATE" "$FAKE_REPO/deploy/vps" "$FAKE_REPO/ops/servertaken" "$FAKE_REPO/backend/resources/servertaken"
LIST="$REPO_SRC/backend/resources/servertaken/vps.txt"
cp "$REPO_SRC/deploy/vps/servertaken.sh" "$FAKE_REPO/deploy/vps/"
cp "$LIST" "$FAKE_REPO/backend/resources/servertaken/"
cp "$REPO_SRC"/ops/servertaken/{lib,back-up-lib,switch-lib}.sh "$FAKE_REPO/ops/servertaken/"

# Every server task records its call; it fails when $FAKE_STATE/fail names it. 0001 makes the stack like the real one.
for script in 0002-stack-bijwerken 0006-updaten-vanuit-de-app 0015-vps-voorbereiden 0021-wal-archief-vps 0011-github-toegang 0001-stack-aanmaken 0023-ontwikkelomgeving 0024-wordpress-shop 0009-back-ups-beheren 0025-livegang-controle 0030-productie-vullen 0031-website-overnemen 0033-artikelen-overnemen; do
  cat >"$FAKE_REPO/ops/servertaken/$script.sh" <<'SH'
#!/usr/bin/env bash
name="$(basename "$0" .sh)"
echo "${name%%-*} $*" >>"$FAKE_STATE/calls"
echo "${name%%-*} ${REQUIRE_DISK_MIN_GB:-}" >>"$FAKE_STATE/disk"
! grep -qx "${name%%-*}" "$FAKE_STATE/fail" 2>/dev/null || { echo "kapot"; exit 1; }
case "$name $*" in
  0001-*)
    dir="$HUB_ROOT/$1"; mkdir -p "$dir/secrets" "$dir/repo/ops/servertaken"
    cp "$FAKE_REPO"/ops/servertaken/*.sh "$dir/repo/ops/servertaken/"
    [ -f "$dir/.env" ] || { printf 'APP_URL=%s\nAPP_DOMAIN=%s\nDB_MODE=%s\nINGRESS=%s\n' "$APP_URL" "$APP_DOMAIN" "$DB_MODE" "$INGRESS" >"$dir/.env"; : >"$dir/secrets/tunnel_token"; } ;;
  0021-*sleutel-zetten) mkdir -p "$HUB_ROOT/$1/server/secrets"; cat >"$HUB_ROOT/$1/server/secrets/master-key" ;;
esac
SH
done
printf '#!/usr/bin/env bash\ncat "$FAKE_STATE/uid" 2>/dev/null || echo 0\n' >"$WORK/bin/id"
printf '#!/usr/bin/env bash\n[ -e "$FAKE_STATE/units-active" ]\n' >"$WORK/bin/systemctl"
printf '#!/usr/bin/env bash\ncat "$FAKE_STATE/old-website" 2>/dev/null || true\n' >"$WORK/bin/docker"
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
out=""; url=""
while [ $# -gt 0 ]; do case "$1" in -o) out="$2"; shift ;; -m | -H) shift ;; http*) url="$1" ;; esac; shift; done
echo "$url" >>"$FAKE_STATE/urls"
[ ! -e "$FAKE_STATE/offline" ] || exit 22
case "$url" in
  https://api.github.com/repos/*/commits/master) printf '%s' 0123456789abcdef0123456789abcdef01234567 ;;
  https://raw.githubusercontent.com/danieldh00/Aquatech/0123456789abcdef0123456789abcdef01234567/*) cp "$FAKE_REPO/${url#*/0123456789abcdef0123456789abcdef01234567/}" "$out" ;;
  *) exit 22 ;;
esac
SH
chmod +x "$WORK"/bin/*; export PATH="$WORK/bin:$PATH"
# Made-up tunnel tokens: base64 of {"a":account,"t":tunnel,"s":secret}.
tunnel_token() { printf '{"a":"0123456789abcdef0123456789abcdef","t":"%s","s":"%s"}' "$1" "$(printf 'geen-echt-geheim' | base64)" | base64 -w0; }
tunnel_token 00000000-0000-4000-8000-000000000001 >"$WORK/token"; echo een-hoofdsleutel-van-minstens-tweeendertig-tekens >"$WORK/key"
export TUNNEL_TOKEN_FILE="$WORK/token" MASTER_KEY_FILE="$WORK/key"

run() { : >"$FAKE_STATE/calls"; : >"$FAKE_STATE/urls"; env -u STACK -u TASKS_REF -u YES "${VARS[@]}" bash "$REPO_SRC/deploy/vps/servertaken.sh" "$@" </dev/null >"$WORK/out" 2>&1; }
VARS=(APP_URL=https://hub.example.test)
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out" "$FAKE_STATE/calls"; exit 1; }
calls() { cut -d' ' -f1 "$FAKE_STATE/calls" | tr '\n' ' '; }

while IFS='|' read -r id title; do
  [[ "$id" =~ ^[0-9]{3}-[a-z0-9-]+$ ]] && [ -n "$title" ] || fail "line of vps.txt: $id|$title"
  grep -q "^vpstask_${id//-/_}()" "$REPO_SRC/deploy/vps/servertaken.sh" || fail "no function for $id"
done <"$LIST"
[ -z "$(cut -c1-3 "$LIST" | sort | uniq -d)" ] || fail "numbers in vps.txt are unique"
pass "every task in vps.txt has the fixed form and its function"

mkdir -p "$APPS01_DIR/pgdata"
if run --yes; then fail "ran on apps01"; fi
grep -q 'dit is apps01' "$WORK/out" || fail "apps01 message"
rm -r "$APPS01_DIR/pgdata"; mkdir -p "$APPS01_DIR/secrets"
run status || fail "a leftover key directory is not apps01"
echo 1000 >"$FAKE_STATE/uid"; if run status; then fail "ran without root"; fi; rm "$FAKE_STATE/uid"
touch "$FAKE_STATE/offline"; if run --yes; then fail "ran without GitHub"; fi
grep -q 'servertaak 0011' "$WORK/out" || fail "private repository hint"; rm "$FAKE_STATE/offline"
if run onzin; then fail "unknown action"; fi
[ ! -e "$HUB_ROOT" ] || fail "nothing may be created"
pass "refuses apps01, a normal user, an unknown action and an unreachable repository"

# An installed copy from before a new action (Melding: TAK-0585): the newest version decides, and takes its place.
export INSTALLED="$WORK/sbin/aquatech-servertaken"; mkdir -p "$WORK/sbin"
installed() { : >"$FAKE_STATE/calls"; : >"$FAKE_STATE/urls"; env -u STACK -u YES "${VARS[@]}" bash "$INSTALLED" "$@" </dev/null >"$WORK/out" 2>&1; }
older() { sed 's/^# Fixed server tasks/# Older copy: &/' "$REPO_SRC/deploy/vps/servertaken.sh" >"$INSTALLED"; }
sed -i 's/ | taak) ;;/ | taak | nieuwe-actie) ;;/' "$FAKE_REPO/deploy/vps/servertaken.sh"
grep -q nieuwe-actie "$FAKE_REPO/deploy/vps/servertaken.sh" || fail "the newest version has a new action"
older; installed nieuwe-actie || fail "an older copy refuses an action of the newest version"
cmp -s "$INSTALLED" "$FAKE_REPO/deploy/vps/servertaken.sh" && [ "$(stat -c %a "$INSTALLED")" = 755 ] || fail "the installed copy is replaced"
older; before="$(sha256sum "$INSTALLED")"
installed status || fail "status from the installed copy"
[ "$(sha256sum "$INSTALLED")" = "$before" ] || fail "status leaves the installed copy alone"
# A copy from before this change only fetches and starts the newest version; that one renews it.
printf '#!/usr/bin/env bash\nexport TASKS_REF=%s SERVERTAKEN_FETCHED=%s\nexec bash "$FAKE_REPO/deploy/vps/servertaken.sh" "$@"\n' "$SHA" "$SHA" >"$INSTALLED"
installed nieuwe-actie || fail "started by an old copy"
cmp -s "$INSTALLED" "$FAKE_REPO/deploy/vps/servertaken.sh" || fail "an old copy is renewed too"
if installed onzin; then fail "an unknown action is still refused"; fi
grep -q 'onbekende actie: onzin' "$WORK/out" || fail "says which action"
[ ! -s "$FAKE_STATE/calls" ] && [ -z "$(find "$WORK/sbin" -name '*.nieuw')" ] || fail "nothing ran and nothing left behind"
cp "$REPO_SRC/deploy/vps/servertaken.sh" "$FAKE_REPO/deploy/vps/"
pass "an older installed copy runs actions of the newest version and is replaced by it"

run status || fail "status"
[ "$(grep -c '\[ \]' "$WORK/out")" = "$(wc -l <"$LIST")" ] && [ ! -s "$FAKE_STATE/calls" ] || fail "status lists everything open and runs nothing"
grep '^https://raw' "$FAKE_STATE/urls" | grep -qv "/$SHA/" && fail "raw files only at a fixed commit"
if run; then :; fi
[ ! -s "$FAKE_STATE/calls" ] || fail "nothing runs without a confirmation"
pass "status changes nothing, a run needs a confirmation, every raw file is fetched at the commit"

echo 0002 >"$FAKE_STATE/fail"
if run --yes; then fail "a failing task must fail the run"; fi
[ "$(calls)" = "0015 0001 0002 " ] || fail "stops at the failing task: $(calls)"
grep -q '003-tunnel-token' "$LEDGER" || fail "earlier tasks recorded"
grep -q '004-stack-starten' "$LEDGER" && fail "the failed task is not recorded"
[ "$(cat "$STACK_DIR/secrets/tunnel_token")" = "$(cat "$WORK/token")" ] && [ "$(stat -c %a "$STACK_DIR/secrets/tunnel_token")" = 444 ] || fail "tunnel token stored 0444"
grep -q "^0001 hub-test $SHA$" "$FAKE_STATE/calls" || fail "0001 at the commit"
grep -q '^INGRESS=cloudflared$' "$STACK_DIR/.env" && grep -q '^APP_DOMAIN=hub.example.test$' "$STACK_DIR/.env" || fail "stand-alone stack settings"
pass "a new server: tasks run in order, a failure stops the run and stays open"

# The token of a stack that never started (Melding: TAK-0662): at a terminal (`script`), one line of input per question.
typed() { : >"$FAKE_STATE/calls"; env -u STACK -u TASKS_REF -u YES -u TUNNEL_TOKEN_FILE script -qec "bash '$REPO_SRC/deploy/vps/servertaken.sh' ${2:-}" /dev/null < <(while IFS= read -r line; do sleep 1; printf '%s\n' "$line"; done <<<"$1"; sleep 2) >"$WORK/out" 2>&1; }
stored() { cat "$STACK_DIR/secrets/tunnel_token"; }
other="$(tunnel_token 00000000-0000-4000-8000-000000000002)"; wrong="$(printf 'tunnel%.0s' $(seq 1 12))"
json="$(printf '{"iets":"anders","en":"dit is geen token van een tunnel maar wel base64 van JSON"}' | base64 -w0)"
typed "$(printf 'ja\n%s\n%s\nsudo cloudflared service install %s' "$wrong" "$json" "$other")" || true
[ "$(grep -c 'dat is geen tunnel-token' "$WORK/out")" = 2 ] && [ "$(stored)" = "$other" ] || fail "a wrong paste is asked again, the install command is fine"
grep -qF -e "$wrong" -e "$json" -e "$other" "$WORK/out" && fail "a pasted text was shown"
typed "$(printf 'ja\n\nx')" || true
grep -q 'blijft zoals het was' "$WORK/out" && [ "$(stored)" = "$other" ] && grep -q '^0002' "$FAKE_STATE/calls" || fail "Enter keeps the token"
chmod u+w "$STACK_DIR/secrets/tunnel_token"; printf '%s' "$wrong" >"$STACK_DIR/secrets/tunnel_token"
typed "$(printf 'ja\n\n%s' "$(cat "$WORK/token")")" || true
grep -q 'het opgeslagen tunnel-token klopt niet' "$WORK/out" && [ "$(stored)" = "$(cat "$WORK/token")" ] || fail "a wrong token from before is replaced, Enter does not keep it"
printf '%s' "$wrong" >"$WORK/wrong"; chmod u+w "$STACK_DIR/secrets/tunnel_token"; printf '%s' "$wrong" >"$STACK_DIR/secrets/tunnel_token"; VARS=("TUNNEL_TOKEN_FILE=$WORK/wrong")
if run --yes; then fail "a wrong token in the file"; fi
grep -q 'geen geldig tunnel-token; niets opgeslagen' "$WORK/out" && ! grep -q '^0002' "$FAKE_STATE/calls" || fail "a wrong token never reaches the start"
VARS=(); if run --yes; then fail "0002 still fails"; fi
[ "$(stored)" = "$(cat "$WORK/token")" ] || fail "the token of the file"
pass "a wrong tunnel token is asked again, also by a next run as long as the stack never started; nothing pasted is shown"

rm "$FAKE_STATE/fail"; VARS=()
run --yes || fail "second run"
[ "$(calls)" = "0001 0002 0006 0021 0021 0002 0002 0002 0024 0009 0002 0002 0002 0002 0002 " ] || fail "only the open tasks, from the newest checkout: $(calls)"
grep -q '^0002 hub-test --force$' "$FAKE_STATE/calls" && grep -q '^0021 hub-test --installeren$' "$FAKE_STATE/calls" || fail "arguments"
[ "$(stat -c %a "$LEDGER")" = 644 ] || fail "ledger readable by the app"
node -e 'const l=JSON.parse(require("fs").readFileSync(process.argv[1],"utf8")); if (Object.keys(l.done).length !== 19 || !l.checkedAt) process.exit(1)' "$LEDGER" || fail "ledger is valid JSON with every task"
grep -qF -e "$(cat "$WORK/token")" -e "$(cat "$WORK/key")" "$WORK/out" "$FAKE_STATE/calls" && fail "a secret was shown"
run || fail "third run"
grep -q 'Niets open' "$WORK/out" && [ ! -s "$FAKE_STATE/calls" ] || fail "nothing left to do"
pass "the next run finishes the open tasks; after that there is nothing to do"

# The VPS as it was set up by hand before this command existed: no ledger, everything in place.
rm "$LEDGER"; touch "$FAKE_STATE/units-active"; before="$(sha256sum "$STACK_DIR/.env" "$STACK_DIR/secrets/tunnel_token" "$STACK_DIR/server/secrets/master-key")"
run --yes || fail "existing server"
[ "$(calls)" = "0001 0015 0001 0002 0021 0002 0002 0002 0024 0009 0002 0002 0002 0002 0002 " ] || fail "existing server: $(calls)"
[ "$(sha256sum "$STACK_DIR/.env" "$STACK_DIR/secrets/tunnel_token" "$STACK_DIR/server/secrets/master-key")" = "$before" ] || fail "settings and secrets unchanged"
pass "a server that was set up by hand is taken over without touching its settings or secrets"

run taak 0021 --diagnose || fail "taak"
grep -qx '0021 hub-test --diagnose' "$FAKE_STATE/calls" || fail "taak passes the stack and the options"
grep -qx "0001 hub-test $SHA" "$FAKE_STATE/calls" || fail "taak runs the newest version of the task"
[ "$(tail -n2 "$FAKE_STATE/disk")" = "$(printf '0001 0\n0021 ')" ] || fail "the free-space limit is off for moving the checkout only"
run taak 0011 --status || fail "taak without stack"
grep -qx '0011 --status' "$FAKE_STATE/calls" || fail "0011 gets no stack"
if run taak 0023 aan; then fail "a task for apps01"; fi
if run taak ../x; then fail "not a number"; fi
[ ! -s "$FAKE_STATE/calls" ] || fail "refused before anything ran"
pass "taak runs one allowed server task on this stack, from the newest checkout"

run controle || fail "controle"
[ "$(cat "$FAKE_STATE/calls")" = '0025 hub-test' ] || fail "controle runs only 0025 and never moves the checkout"
echo 0025 >"$FAKE_STATE/fail"; if run controle; then fail "a red line must show in the exit code"; fi; rm "$FAKE_STATE/fail"
if run bijwerken; then fail "bijwerken needs a confirmation"; fi
[ ! -s "$FAKE_STATE/calls" ] || fail "nothing ran without a confirmation"
run bijwerken --yes || fail "bijwerken"
[ "$(cat "$FAKE_STATE/calls")" = "$(printf '0001 hub-test %s\n0002 hub-test --force' "$SHA")" ] || fail "bijwerken moves the checkout and restarts once"
# The real check gets every file it needs from the fixed command (Melding: TAK-0663).
mv "$FAKE_REPO/ops/servertaken/0025-livegang-controle.sh" "$WORK/0025.fake"; cp "$REPO_SRC/ops/servertaken/0025-livegang-controle.sh" "$FAKE_REPO/ops/servertaken/"
mv "$WORK/bin/docker" "$WORK/docker.fake"; printf '#!/usr/bin/env bash\nexit 0\n' >"$WORK/bin/docker"; chmod +x "$WORK/bin/docker"
if run controle; then fail "nothing runs here, so there are red lines"; fi
grep -q 'onderdelen: niet gezond' "$WORK/out" && grep -q 'geheugen' "$WORK/out" && grep -q 'app-sleutel' "$WORK/out" || fail "the real check runs to the end"
if grep -q -e 'No such file' -e 'unbound' "$WORK/out"; then fail "the real check misses a file"; fi
mv "$WORK/docker.fake" "$WORK/bin/docker"; mv "$WORK/0025.fake" "$FAKE_REPO/ops/servertaken/0025-livegang-controle.sh"
pass "controle only looks; bijwerken moves the server files to the commit and restarts the stack once, after a yes"

# The production Hub next to the test stand (Melding: TAK-0625, ADR 0192).
PROD="$HUB_ROOT/hub-prod"; PROD_LEDGER="$PROD/update/status/host-tasks.json"; test_before="$(cat "$LEDGER" "$STACK_DIR/.env" | sha256sum)"
export MEMINFO="$WORK/meminfo"; echo 'MemAvailable:     900000 kB' >"$MEMINFO"; VARS=(APP_URL=https://echt.example.test)
if run productie --yes; then fail "too little memory"; fi
grep -q 'te weinig vrij geheugen' "$WORK/out" && [ ! -s "$FAKE_STATE/calls" ] && [ ! -e "$PROD" ] || fail "nothing happens without memory"
echo 'MemAvailable:    4000000 kB' >"$MEMINFO"
if run productie; then fail "productie needs a confirmation"; fi
[ ! -s "$FAKE_STATE/calls" ] && [ ! -e "$PROD" ] || fail "nothing ran without a confirmation"
rm "$FAKE_STATE/units-active"; echo 0030 >"$FAKE_STATE/fail"; echo container >"$FAKE_STATE/old-website"
if run productie --yes; then fail "a failed fill must fail the run"; fi
[ "$(calls)" = "0015 0001 0002 0006 0021 0021 0009 0030 " ] || fail "starts once and leaves the shop alone: $(calls)"
grep -vE '^(0015|0001 hub-prod|0002 hub-prod|0006 hub-prod|0021 hub-prod|0009 hub-prod|0030 hub-prod)' "$FAKE_STATE/calls" | grep -q . && fail "another stack was touched"
grep -q '^APP_DOMAIN=echt.example.test$' "$PROD/.env" || fail "the address of production"
[ "$(cat "$LEDGER" "$STACK_DIR/.env" | sha256sum)" = "$test_before" ] || fail "the test stand is unchanged"
rm "$FAKE_STATE/fail"; echo 'MemAvailable:     900000 kB' >"$MEMINFO"
run productie --yes || fail "the second run finishes it, also with the memory in use"
[ "$(calls)" = "0001 0030 " ] || fail "only what was left: $(calls)"
grep -q '"018-' "$PROD_LEDGER" && fail "the requests wait for a normal run: the fill refuses a Hub that has requests"
rm "$FAKE_STATE/old-website"
pass "productie makes the second Hub with one start, fills it, and can be run again; the test stand and the shop stay as they are"

# The requests of the old website (Melding: TAK-0685): only on production, and only as long as the old website is on the server.
reopen() { sed -i 's/"018-[a-z-]*":"[^"]*"/"y":"y"/' "$LEDGER" "$PROD_LEDGER"; }
echo container >"$FAKE_STATE/old-website"; reopen; VARS=(STACK=hub-test); run --yes || fail "018 on the test stand"
grep -q '^0031' "$FAKE_STATE/calls" && fail "no real requests on the test stand"
VARS=(STACK=hub-prod); run --yes || fail "018 on production"
grep -qx '0031 hub-prod --aanvragen' "$FAKE_STATE/calls" || fail "fetches only the requests"
reopen; echo 0031 >"$FAKE_STATE/fail"; if run --yes; then fail "a failed fetch must fail the run"; fi
grep -q '"018-' "$PROD_LEDGER" && fail "a failed fetch stays open"; rm "$FAKE_STATE/fail" "$FAKE_STATE/old-website"
run --yes || fail "018 without the old website"; grep -q '^0031' "$FAKE_STATE/calls" && fail "nothing to fetch"
pass "the requests of the old website go to production once, never to the test stand"

# The trial of moving the article data (ADR 0200): only on production, and the list never starts the move itself.
sed -i 's/"019-[a-z-]*":"[^"]*"/"z":"z"/' "$LEDGER" "$PROD_LEDGER"; VARS=(STACK=hub-test); run --yes || fail "019 on the test stand"
grep -q '^0033' "$FAKE_STATE/calls" && fail "the test stand receives nothing"
VARS=(STACK=hub-prod); echo 0033 >"$FAKE_STATE/fail"; if run --yes; then fail "a failed trial must fail the run"; fi
grep -q '"019-' "$PROD_LEDGER" && fail "a failed trial stays open"; rm "$FAKE_STATE/fail"
run --yes || fail "019 on production"
[ "$(grep '^0033' "$FAKE_STATE/calls")" = '0033 hub-prod --proef' ] || fail "only a trial"
pass "the article data gets a trial on production only; the move is never in the list"

VARS=(); run status || fail "status with two stacks"
[ "$(grep -c '^Servertaken voor hub-' "$WORK/out")" = 2 ] || fail "status shows both"
sed -i 's/"013-[a-z-]*":"[^"]*"/"x":"x"/' "$LEDGER" "$PROD_LEDGER"
run --yes || fail "open tasks with two stacks"
[ "$(grep '^0002' "$FAKE_STATE/calls")" = "$(printf '0002 hub-test --force\n0002 hub-prod --force')" ] || fail "both, the test stand first"
echo 0025 >"$FAKE_STATE/fail"; if run controle; then fail "a red line in one of the two"; fi
[ "$(cat "$FAKE_STATE/calls")" = "$(printf '0025 hub-test\n0025 hub-prod')" ] || fail "controle looks at both"; rm "$FAKE_STATE/fail"
if run taak 0021 --diagnose; then fail "a task of a stack needs STACK"; fi
grep -q 'STACK=hub-test of STACK=hub-prod' "$WORK/out" && [ ! -s "$FAKE_STATE/calls" ] || fail "says how"
run taak 0024 --installeren || fail "the shop task"
[ "$(cat "$FAKE_STATE/calls")" = "$(printf '0001 hub-test %s\n0024 --installeren' "$SHA")" ] || fail "the shop task runs from the test stand, as before"
VARS=(STACK=hub-prod); run taak 0021 --diagnose || fail "STACK chooses"
grep -qx '0021 hub-prod --diagnose' "$FAKE_STATE/calls" || fail "the chosen stack"
VARS=(STACK=hub-test); if run productie --yes; then fail "productie is never hub-test"; fi
sed -i 's/^DB_MODE=.*/DB_MODE=bestaand/' "$STACK_DIR/.env"
if run status; then fail "a stack on an existing database"; fi
pass "with two stacks the command does both, a task needs STACK; only a stack with its own database"
echo "all vps-servertaken tests passed"
