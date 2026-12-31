#!/usr/bin/env bash
# Tests servertaak 0030 (fill the production Hub from the test stand) with a fake `docker` and `id` on PATH.
# Run: bash ops/servertaken/tests/0030.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0030-productie-vullen.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" LOCK_WAIT=0
mkdir -p "$WORK/bin" "$FAKE_STATE"
for stack in hub-test hub-prod; do
  mkdir -p "$HUB_ROOT/$stack/repo/ops"
  printf 'STACK_NAME=%s\nDB_MODE=eigen\nAPP_URL=https://%s.example.test\n' "$stack" "$stack" >"$HUB_ROOT/$stack/.env"; : >"$HUB_ROOT/$stack/images.env"
done
printf '#!/usr/bin/env bash\ncat "$FAKE_STATE/uid" 2>/dev/null || echo 0\n' >"$WORK/bin/id"
# Fake docker: `compose --env-file <stack>/.env … exec …`. Counts come from files; the import counts the lines it got.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
all="$*"; stack=hub-test; [[ "$all" != *"/hub-prod/.env"* ]] || stack=hub-prod
echo "$stack ${all#* exec }" >>"$FAKE_STATE/calls"
case "$all" in
  *"count(*) from hub."*) table="${all##*from hub.}"; cat "$FAKE_STATE/$stack-$table" ;;
  *startgegevens:exporteren*) printf 'kop\nrij met geheime inhoud\nstaart\n'; [ ! -e "$FAKE_STATE/export-fails" ] || exit 1 ;;
  *startgegevens:inlezen*) lines="$(cat)"; [ ! -e "$FAKE_STATE/import-fails" ] || { echo 'De twee Hubs hebben niet dezelfde versie.' >&2; exit 1; }
    wc -l <<<"$lines" >"$FAKE_STATE/received"; echo 3 >"$FAKE_STATE/$stack-articles"; echo 2 >"$FAKE_STATE/$stack-suppliers" ;;
esac
SH
chmod +x "$WORK/bin/"*; export PATH="$WORK/bin:$PATH"
reset() { rm -f "$FAKE_STATE"/*; for t in articles suppliers users; do echo 0 >"$FAKE_STATE/hub-prod-$t"; echo 9 >"$FAKE_STATE/hub-test-$t"; done; }
# setsid: no terminal, also when a person runs this test.
run() { : >"$FAKE_STATE/calls"; setsid -w bash "$TASK" "$@" </dev/null >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out" "$FAKE_STATE/calls"; exit 1; }

reset
if run hub-test; then fail "only production is filled"; fi
echo 1000 >"$FAKE_STATE/uid"; if run hub-prod; then fail "non-root"; fi; rm "$FAKE_STATE/uid"
mv "$HUB_ROOT/hub-test/.env" "$WORK/env"; if run hub-prod; then fail "no test stand"; fi; mv "$WORK/env" "$HUB_ROOT/hub-test/.env"
[ ! -s "$FAKE_STATE/calls" ] || fail "nothing ran"
pass "refuses the test stand as target, a normal user and a missing stack"

echo 1 >"$FAKE_STATE/hub-prod-users"
run hub-prod || fail "fill"
[ "$(cat "$FAKE_STATE/received")" = 3 ] || fail "every line arrives"
grep '^hub-test' "$FAKE_STATE/calls" | grep -qv 'startgegevens:exporteren' && fail "the test stand is only read"
grep '^hub-prod' "$FAKE_STATE/calls" | grep -q 'startgegevens:inlezen' || fail "read in at production"
grep -q 'geheime inhoud' "$WORK/out" && fail "the rows are never shown"
[ -z "$(grep -rl 'geheime inhoud' "$HUB_ROOT" || true)" ] || fail "the rows are never on disk"
pass "the rows go straight from the test stand into production"

run hub-prod || fail "second run"
grep -q startgegevens "$FAKE_STATE/calls" && fail "a filled Hub is left alone"
pass "a second run changes nothing"

for side in export import; do
  reset; touch "$FAKE_STATE/$side-fails"
  if run hub-prod; then fail "$side fails"; fi
  grep -q 'overnemen mislukt' "$WORK/out" && ! grep -q create-owner "$FAKE_STATE/calls" || fail "$side: stops with the reason"
done
pass "a failure on either side stops the task"

reset; echo x >"$FAKE_STATE/hub-prod-articles"
if run hub-prod; then fail "no answer of the database"; fi
grep -q startgegevens "$FAKE_STATE/calls" && fail "nothing is copied without a certain count"
reset; exec 5>"$HUB_ROOT/hub-test/.update.lock"; flock 5
if run hub-prod; then fail "during an update"; fi; grep -q 'loopt nog een update' "$WORK/out" || fail "says why"; exec 5>&-
pass "waits for a certain answer and never runs during an update"

reset
if run hub-prod; then fail "no terminal for the address"; fi
OWNER_EMAIL=geen-adres run hub-prod && fail "not an address"
OWNER_EMAIL=--help@x run hub-prod && fail "an option as address"
grep -q create-owner "$FAKE_STATE/calls" && fail "no account made"
OWNER_EMAIL=eigenaar@example.test run hub-prod && fail "the password needs a terminal"
grep -q 'wachtwoord' "$WORK/out" || fail "says why"
pass "the first account needs a valid address and a terminal for the password"
echo "all 0030 tests passed"
