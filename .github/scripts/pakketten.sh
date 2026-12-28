#!/usr/bin/env bash
# Security advisories in the installed packages (Melding: TAK-0547): finds them and updates only the packages they name.
#
#   pakketten.sh <folder>...   per folder: composer.lock and/or package-lock.json. Changes only those lock files and prints a
#                              report in Markdown. Exit 0 = nothing (left) to report, 1 = an advisory without an update
#                              within the version limits, or an audit that could not run.
#   pakketten.sh --nieuw <commit> <folder>
#                              compares the lock files with those of the commit and changes nothing. Exit 1 = a new advisory,
#                              or an audit that could not run. An advisory that was already there is no reason to stop.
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

# The advisories themselves, one "<package> <advisory>" per line, sorted for comm.
composer_advisories() {
  local json
  json="$(composer audit --locked --no-interaction --no-plugins --abandoned=ignore --format=json 2>/dev/null)" || true
  [ -n "$json" ] || return 1
  jq -r '.advisories | if type == "object" then to_entries[] | .key as $name | .value[] | "\($name) \(.advisoryId)" elif . == [] then empty else error("unexpected") end' <<<"$json" | sort -u
}
npm_advisories() {
  local json
  json="$(npm audit --package-lock-only --json 2>/dev/null)" || true
  jq -e '.vulnerabilities | type == "object"' <<<"$json" >/dev/null || return 1
  jq -r '.vulnerabilities[].via[] | objects | select(.severity | IN("moderate", "high", "critical")) | "\(.name) \(.url)"' <<<"$json" | sort -u
}
only_new() { # <kind> <commit> <manifest> <lock file>, in the folder itself
  local base now added
  base="$(mktemp -d)"
  git show "$2:./$3" >"$base/$3"
  git show "$2:./$4" >"$base/$4"
  (cd "$base" && "$1_advisories") >"$base/was" || { echo "$4: de controle van de vorige versie is mislukt."; return 1; }
  now="$("$1_advisories")" || { echo "$4: de controle zelf is mislukt."; return 1; }
  added="$(comm -13 "$base/was" - <<<"$now" | sed '/^$/d')"
  [ -z "$added" ] || { printf '%s: nieuw beveiligingsadvies:\n%s\n' "$4" "$added"; return 1; }
  echo "$4: geen nieuwe adviezen; $(grep -c . <<<"$now" || true) die er al waren."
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
  local packages package
  local options=(--with-dependencies --minimal-changes --no-install --no-scripts --no-plugins --no-interaction --no-progress)
  mapfile -t packages <<<"$1"
  composer update "${packages[@]}" "${options[@]}" && return 0
  # One package without a safe version fails the joint update: try each package on its own.
  for package in "${packages[@]}"; do composer update "$package" "${options[@]}" || true; done
}
npm_fix() { npm audit fix --package-lock-only --ignore-scripts --no-fund; }

[ $# -gt 0 ] || { echo "gebruik: pakketten.sh <map>..." >&2; exit 2; }
if [ "$1" = --nieuw ]; then
  [ $# = 3 ] || { echo "gebruik: pakketten.sh --nieuw <commit> <map>" >&2; exit 2; }
  cd "$3"
  if [ -f composer.lock ]; then only_new composer "$2" composer.json composer.lock || LEFT=1; fi
  if [ -f package-lock.json ]; then only_new npm "$2" package.json package-lock.json || LEFT=1; fi
  exit "$LEFT"
fi
root="$PWD"
for folder in "$@"; do
  cd "$root/$folder"
  if [ -f composer.lock ]; then check composer "$folder" composer.lock; fi
  if [ -f package-lock.json ]; then check npm "$folder" package-lock.json; fi
done
exit "$LEFT"
