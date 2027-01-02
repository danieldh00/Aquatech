#!/usr/bin/env bash
# Tests servertaak 0033 (article data of the test stand to the production Hub) with a fake `docker` and `id` on PATH.
# Run: bash ops/servertaken/tests/0033.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0033-artikelen-overnemen.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" FAKE_STATE="$WORK/state" LOCK_WAIT=0 MIN_FREE_AFTER_PCT=0
HOME_DIR="$WORK/server"; COPIES="$HOME_DIR/backups/artikelen"; DUMPS="$HOME_DIR/backups/postgres"
mkdir -p "$WORK/bin" "$FAKE_STATE" "$DUMPS" "$HOME_DIR/secrets"
head -c 32 /dev/urandom | base64 >"$HOME_DIR/secrets/master-key"
for stack in hub-test hub-prod; do
  mkdir -p "$HUB_ROOT/$stack/repo/ops"
  printf 'STACK_NAME=%s\nDB_MODE=eigen\nBACKUP_HOME=%s\n' "$stack" "$HOME_DIR" >"$HUB_ROOT/$stack/.env"; : >"$HUB_ROOT/$stack/images.env"
done
printf '#!/usr/bin/env bash\ncat "$FAKE_STATE/uid" 2>/dev/null || echo 0\n' >"$WORK/bin/id"
# Fake docker. Every Hub writes its own content; the takeover keeps what it got.
cat >"$WORK/bin/docker" <<'SH'
#!/usr/bin/env bash
all="$*"; stack=hub-test; [[ "$all" != *hub-prod* ]] || stack=hub-prod
echo "$stack ${all#* artisan }" >>"$FAKE_STATE/calls"
case "$all" in
  *"count(*) from hub.articles"*) cat "$FAKE_STATE/articles" ;;
  inspect*) echo healthy ;;
  *" pg_dump "*) [ ! -e "$FAKE_STATE/dump-fails" ] || exit 1; echo 'de hele database' ;;
  *"artisan list --raw"*) [ -e "$FAKE_STATE/old-version" ] || printf 'artikelgegevens:exporteren  x\nartikelgegevens:overnemen  x\n' ;;
  *artikelgegevens:exporteren*) printf 'kop\ngeheime rij van %s\nstaart\n' "$stack"; [ ! -e "$FAKE_STATE/export-fails" ] || exit 1 ;;
  *artikelgegevens:overnemen*) cat >"$FAKE_STATE/received"; [ ! -e "$FAKE_STATE/import-fails" ] || { echo 'In deze Hub is zelf iets gewijzigd' >&2; exit 1; } ;;
esac
SH
chmod +x "$WORK/bin/"*; export PATH="$WORK/bin:$PATH"
echo 5 >"$FAKE_STATE/articles"
run() { : >"$FAKE_STATE/calls"; rm -f "$FAKE_STATE/received"; bash "$TASK" "$@" </dev/null >"$WORK/out" 2>&1; }
pass() { echo "ok - $*"; }
fail() { echo "not ok - $*"; cat "$WORK/out" "$FAKE_STATE/calls"; exit 1; }
untouched() { [ ! -e "$FAKE_STATE/received" ] || fail "$1: something was taken over"; }
copies() { find "$COPIES" -type f 2>/dev/null | wc -l; }

if run hub-test --overnemen; then fail "only production receives"; fi; untouched target
if run hub-prod --alles; then fail "unknown option"; fi; untouched option
echo 1000 >"$FAKE_STATE/uid"; if run hub-prod; then fail "non-root"; fi; rm "$FAKE_STATE/uid"; untouched user
touch "$FAKE_STATE/old-version"; if run hub-prod; then fail "older version"; fi; grep -q 'werk beide Hubs eerst bij' "$WORK/out" || fail "says why"; rm "$FAKE_STATE/old-version"; untouched version
echo x >"$FAKE_STATE/articles"; if run hub-prod --overnemen; then fail "no answer of the database"; fi; untouched database
echo 0 >"$FAKE_STATE/articles"; run hub-prod || fail "an empty Hub is for 0030"; untouched empty; echo 5 >"$FAKE_STATE/articles"
exec 5>"$HUB_ROOT/hub-test/.update.lock"; flock 5; if run hub-prod; then fail "during an update"; fi; untouched update; exec 5>&-
pass "refuses another target, option, user or version, an update that runs, and leaves an empty Hub alone"

run hub-prod || fail "the trial"
grep -qx 'hub-prod artikelgegevens:overnemen --proef --no-interaction' "$FAKE_STATE/calls" || fail "without an option it is a trial"
grep -q 'geheime rij van hub-test' "$FAKE_STATE/received" || fail "the rows arrive"
[ "$(copies)" = 0 ] && [ -z "$(ls "$DUMPS")" ] || fail "a trial writes nothing on the server"
pass "the trial only looks"

if run hub-prod --terug; then fail "nothing to go back to"; fi; untouched "way back"
touch "$FAKE_STATE/dump-fails"; if run hub-prod --overnemen; then fail "no back-up"; fi; untouched back-up; rm "$FAKE_STATE/dump-fails"
touch "$FAKE_STATE/export-fails"; if run hub-prod --overnemen; then fail "no copy"; fi; untouched copy; rm "$FAKE_STATE/export-fails"
touch "$FAKE_STATE/import-fails"; if run hub-prod --overnemen; then fail "a refusal fails the task"; fi
[ "$(copies)" = 0 ] || fail "a failed run leaves no copy to go back to"; rm "$FAKE_STATE/import-fails"
pass "without a back-up and a copy nothing is taken over"

rm -f "$DUMPS"/*; run hub-prod --overnemen || fail "the move"
grep -qx 'hub-prod artikelgegevens:overnemen --no-interaction' "$FAKE_STATE/calls" || fail "the real thing, without replacing own changes"
[ "$(find "$DUMPS" -name 'hub-*.dump.enc' | wc -l)" = 1 ] && [ "$(copies)" = 2 ] || fail "a back-up, and a copy with its check"
grep -q 'geheime rij' "$WORK/out" && fail "the rows are never shown"
[ -z "$(grep -rl 'geheime rij' "$HOME_DIR" "$HUB_ROOT" || true)" ] || fail "the rows are never readable on disk"
[ "$(stat -c %a "$COPIES" "$COPIES"/*.enc | tr '\n' ' ')" = '700 600 ' ] || fail "only root reads the copy"
run hub-prod --overnemen --vervangen || fail "own changes too"
grep -qx 'hub-prod artikelgegevens:overnemen --vervangen --no-interaction' "$FAKE_STATE/calls" || fail "passes the choice on"
pass "the move makes a back-up and an encrypted copy first"

run hub-prod --terug || fail "the way back"
grep -qx 'hub-prod artikelgegevens:overnemen --terugzetten --no-interaction' "$FAKE_STATE/calls" || fail "as its own data, so own changes stay known"
grep -q 'geheime rij van hub-prod' "$FAKE_STATE/received" || fail "puts the article data of production itself back"
grep -q '^hub-test' "$FAKE_STATE/calls" && fail "the test stand has no part in it"
echo kapot >>"$(find "$COPIES" -name '*.enc' | sort | tail -n1)"
if run hub-prod --terug; then fail "a damaged copy"; fi; untouched damaged; grep -q beschadigd "$WORK/out" || fail "says why"
pass "the way back uses the copy, and refuses a damaged one"
echo "all 0033 tests passed"
