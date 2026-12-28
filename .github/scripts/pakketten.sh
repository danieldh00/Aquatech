#!/usr/bin/env bash
# Security advisories in the installed packages (Melding: TAK-0547): finds them and updates only the packages they name.
#
#   pakketten.sh <folder>...   per folder: composer.lock and/or package-lock.json. Changes only those lock files and prints a
#                              report in Markdown. Exit 0 = nothing (left) to report, 1 = an advisory without an update
#                              within the version limits, or an audit that could not run.
#
# No package code runs: no install, no scripts, no plugins. Used by .github/workflows/pakketten.yml; also usable by hand.
set -euo pipefail

LEFT=0

# Packages with an advisory, one per line. An audit that gives no JSON is a failure, never "nothing found".
composer_found() {
  local json
  json="$(composer audit --locked --no-interaction --no-plugins --abandoned=ignore --format=json 2>/dev/null)" || true
  [ -n "$json" ] || return 1
  jq -r '.advisories | if type == "object" then keys[] elif . == [] then empty else error("unexpected") end' <<<"$json"
}
npm_found() {
  local json
  json="$(npm audit --package-lock-only --json 2>/dev/null)" || true
  jq -e '.vulnerabilities | type == "object"' <<<"$json" >/dev/null || return 1
  jq -r '.vulnerabilities[] | select(.severity | IN("moderate", "high", "critical")) | .name' <<<"$json"
}

check() { # <kind> <folder> <lock file>
  local before after
  before="$("$1_found")" || { printf -- '- `%s/%s`: de controle zelf is mislukt.\n' "$2" "$3"; LEFT=1; return 0; }
  [ -n "$before" ] || { printf -- '- `%s/%s`: geen adviezen.\n' "$2" "$3"; return 0; }
  "$1_fix" "$before" >&2 || true
  after="$("$1_found")" || { printf -- '- `%s/%s`: de controle na het bijwerken is mislukt.\n' "$2" "$3"; LEFT=1; return 0; }
  printf -- '- `%s/%s`: advies voor %s.\n' "$2" "$3" "$(paste -sd ' ' <<<"$before")"
  if [ -n "$after" ]; then
    printf '  Nog zonder passende update: %s.\n' "$(paste -sd ' ' <<<"$after")"; LEFT=1
  fi
}
composer_fix() {
  local packages
  mapfile -t packages <<<"$1"
  composer update "${packages[@]}" --with-dependencies --minimal-changes --no-install --no-scripts --no-plugins --no-interaction --no-progress
}
npm_fix() { npm audit fix --package-lock-only --ignore-scripts --no-fund; }

[ $# -gt 0 ] || { echo "gebruik: pakketten.sh <map>..." >&2; exit 2; }
root="$PWD"
for folder in "$@"; do
  cd "$root/$folder"
  if [ -f composer.lock ]; then check composer "$folder" composer.lock; fi
  if [ -f package-lock.json ]; then check npm "$folder" package-lock.json; fi
done
exit "$LEFT"
