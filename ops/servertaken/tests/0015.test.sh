#!/usr/bin/env bash
# Tests servertaak 0015 (VPS voorbereiden) in check mode with fakes. Run: bash ops/servertaken/tests/0015.test.sh
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
TASK="$HERE/../0015-vps-voorbereiden.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
export HUB_ROOT="$WORK/root" SYSTEMD_DIR="$WORK/systemd"
mkdir -p "$WORK/bin" "$SYSTEMD_DIR"
printf '#!/usr/bin/env bash\necho 0\n' >"$WORK/bin/id"
for c in curl systemctl apt-get; do printf '#!/usr/bin/env bash\necho "%s $*" >>"%s/calls"\n' "$c" "$WORK" >"$WORK/bin/$c"; done
chmod +x "$WORK"/bin/*
export PATH="$WORK/bin:$PATH"
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2 2>/dev/null || true; exit 1; }

if bash "$TASK" --rm >"$WORK/out" 2>&1; then fail "unknown option accepted"; fi
grep -q 'onbekende optie' "$WORK/out" || fail "option error"

# The sandbox has no docker/ufw/cosign: the check must report what is missing and change nothing.
# (If this machine is apps01 the task refuses, which is also what we want.)
bash "$TASK" --controleren >"$WORK/out" 2>&1 || fail "check mode failed"
grep -q 'ONTBREEKT: firewall' "$WORK/out" || grep -q 'ok: firewall' "$WORK/out" || fail "firewall step reported"
grep -q 'overgeslagen: kwartiertimer' "$WORK/out" || fail "timer skipped without hub-test"
[ ! -e "$WORK/calls" ] || fail "check mode must not install or start anything"
[ -z "$(ls -A "$SYSTEMD_DIR")" ] || fail "check mode wrote unit files"
echo "ok - 0015 check mode reports and changes nothing; unknown options are refused"
echo "all 0015 tests passed"
