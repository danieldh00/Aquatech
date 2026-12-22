#!/usr/bin/env bash
# Every servertaak script (ops/servertaken/NNNN-*.sh) must have the git exec bit: the fixed command and the runbooks run
# them directly (Melding: TAK-0344). lib.sh and back-up-lib.sh are sourced and stay non-executable.
# Run: bash ops/servertaken/tests/uitvoerbaar.test.sh
set -euo pipefail
cd "$(cd "$(dirname "$0")" && pwd)/../../.."
bad=0
while read -r mode _ _ path; do
  case "$path" in ops/servertaken/[0-9][0-9][0-9][0-9]-*.sh)
    if [ "$mode" != 100755 ]; then echo "FAIL: $path has mode $mode, expected 100755"; bad=1; fi ;;
  esac
done < <(git ls-files -s ops/servertaken)
[ "$bad" -eq 0 ] || exit 1
echo "ok uitvoerbaar"
