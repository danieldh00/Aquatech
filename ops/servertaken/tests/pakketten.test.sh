#!/usr/bin/env bash
# Tests .github/scripts/pakketten.sh (Melding: TAK-0547) with a fake composer and npm: the audit answers from a file, an
# update replaces that file. Run: bash ops/servertaken/tests/pakketten.test.sh
set -euo pipefail
SCRIPT="$(cd "$(dirname "$0")/../../.." && pwd)/.github/scripts/pakketten.sh"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
mkdir -p "$T/bin" "$T/api" "$T/web"; touch "$T/api/composer.lock" "$T/web/package-lock.json"
cat >"$T/bin/composer" <<'F'
#!/usr/bin/env bash
echo "composer $*" >>"$CALLS"
if [ "$1" = audit ]; then cat audit.json; exit 1; fi
cp after.json audit.json
F
sed 's/composer/npm/; s/\[ "$1" = audit \]/[ "$2" != fix ]/' "$T/bin/composer" >"$T/bin/npm"
chmod +x "$T/bin/"*
export PATH="$T/bin:$PATH" CALLS="$T/calls"
fail() { echo "FAIL: $*" >&2; exit 1; }
run() { CODE=0; : >"$CALLS"; OUT="$(cd "$T" && bash "$SCRIPT" api web 2>/dev/null)" || CODE=$?; }
CLEAN_C='{"advisories":[]}'; CLEAN_N='{"vulnerabilities":{}}'
BAD_C='{"advisories":{"acme/mail":[{"advisoryId":"x"}]}}'
BAD_N='{"vulnerabilities":{"slug":{"name":"slug","severity":"high"},"tiny":{"name":"tiny","severity":"low"}}}'
set_up() { echo "$1" >"$T/api/audit.json"; echo "$2" >"$T/api/after.json"; echo "$3" >"$T/web/audit.json"; echo "$4" >"$T/web/after.json"; }

set_up "$CLEAN_C" "$CLEAN_C" "$CLEAN_N" "$CLEAN_N"; run
[ "$CODE" = 0 ] || fail "nothing found must be green: $OUT"
grep -Eq 'update|fix' "$CALLS" && fail "nothing found must change nothing"

set_up "$BAD_C" "$CLEAN_C" "$BAD_N" "$CLEAN_N"; run
[ "$CODE" = 0 ] || fail "a repaired advisory must be green: $OUT"
grep -q '^composer update acme/mail .*--no-install --no-scripts --no-plugins' "$CALLS" || fail "only the package of the advisory is updated, without running code"
grep -q '^npm audit fix --package-lock-only --ignore-scripts' "$CALLS" || fail "npm must only change the lock file"
grep -q 'advies voor acme/mail' <<<"$OUT" && grep -q 'advies voor slug\.' <<<"$OUT" || fail "report names the packages: $OUT"

set_up "$BAD_C" "$BAD_C" "$CLEAN_N" "$CLEAN_N"; run
[ "$CODE" = 1 ] && grep -q 'Nog zonder passende update: acme/mail' <<<"$OUT" || fail "an advisory without an update must be red: $OUT"

# An audit that did not run (registry down) is never "no advisories".
for broken in '' '{"error":{"code":"ENOTFOUND"}}' 'Service Unavailable'; do
  set_up "$broken" "$broken" "$broken" "$broken"; run
  [ "$CODE" = 1 ] && [ "$(grep -c 'controle zelf is mislukt' <<<"$OUT")" = 2 ] || fail "a failed audit ('$broken') must be red: $OUT"
done
echo "pakketten: ok"
