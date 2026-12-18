#!/usr/bin/env bash
# Geeft de bestanden (zonder .md) die deze PR-run echt moet controleren, één per regel, of de enkele regel ALLES
# als dat niet te bepalen is. Een lege uitvoer betekent: niets dat tests of scans nodig heeft (alleen documentatie).
#
# Twee regels:
# 1. Alle bestanden van de PR ten opzichte van de basis, zonder .md. Dit is de standaard.
# 2. Bij een volgende push (synchronize) wordt alleen gekeken naar wat nieuw is sinds de vorige geteste kop. Dat
#    levert alleen een lege lijst op als de push uitsluitend .md-bestanden wijzigt (ook binnen een samenvoeging van
#    master: komt er code mee binnen, dan draait alles voor die code).
#    Voorwaarde: de vorige kop heeft geen mislukte of nog lopende controles (de Claude-reviews tellen niet mee).
# MD_TELT_MEE='<regex>' laat .md-bestanden die daarop passen toch meetellen.
# Bij elke twijfel (API-fout, meer dan 300 bestanden in een vergelijking) komt het resultaat van regel 1.
# Vereist: GH_TOKEN, GITHUB_REPOSITORY, GITHUB_EVENT_PATH (staan in elke Actions-run), jq en curl; gh is optioneel.
set -uo pipefail

# De zelf-gehoste runner heeft geen `gh`: dan was elke run "ALLES" en deed het filter niets. Minimale vervanger voor
# `gh api <pad> [--paginate] [--jq <filter>]` met curl (alleen wat dit script gebruikt: GET, volgt Link: rel="next").
if ! command -v gh >/dev/null 2>&1; then
  gh() {
    [ "${1:-}" = api ] || return 1
    shift
    local pad="$1" filter="." url body headers
    shift
    while [ $# -gt 0 ]; do
      case "$1" in --jq) filter="$2"; shift ;; esac
      shift
    done
    case "$pad" in *\?*) pad="$pad&per_page=100" ;; *) pad="$pad?per_page=100" ;; esac
    url="https://api.github.com/$pad"
    while [ -n "$url" ]; do
      headers=$(mktemp)
      body=$(curl -fsS -D "$headers" -H "Authorization: Bearer $GH_TOKEN" -H "Accept: application/vnd.github+json" "$url") || { rm -f "$headers"; return 1; }
      jq -r "$filter" <<<"$body" || { rm -f "$headers"; return 1; }
      url=$(sed -n 's/^[Ll]ink:.*<\([^>]*\)>; rel="next".*/\1/p' "$headers" | head -1)
      rm -f "$headers"
      # The token only goes to api.github.com, never to a host named in a Link header.
      [ -z "$url" ] || [ "${url#https://api.github.com/}" != "$url" ] || return 1
    done
  }
fi

repo="$GITHUB_REPOSITORY"
number=$(jq -r '.pull_request.number // empty' "$GITHUB_EVENT_PATH")
action=$(jq -r '.action // empty' "$GITHUB_EVENT_PATH")
before=$(jq -r '.before // empty' "$GITHUB_EVENT_PATH")
head=$(jq -r '.pull_request.head.sha // empty' "$GITHUB_EVENT_PATH")

# Optioneel: MD_TELT_MEE='<regex>' houdt .md-bestanden die daarop passen toch in de lijst (bv. documentatie die tests lezen).
zonder_markdown() { awk -v keep="${MD_TELT_MEE:-}" '$0 !~ /\.md$/ || (keep != "" && $0 ~ keep)'; }

# Bestanden van een vergelijking; stopt met een fout als de lijst mogelijk onvolledig is.
vergelijk() {
  local json
  json=$(gh api "repos/$repo/compare/$1...$2" --paginate --jq '[.files[]?.filename] | join("\n")') || return 1
  # De compare-API kapt af bij 300 bestanden zonder foutmelding: dan is de lijst niet te vertrouwen.
  [ "$(grep -c . <<<"$json" || true)" -lt 300 ] || return 1
  printf '%s\n' "$json"
}

[ -n "$number" ] || { echo ALLES; exit 0; }

pr_files=$(gh api "repos/$repo/pulls/$number/files" --paginate --jq '.[].filename') || { echo ALLES; exit 0; }
alle=$(zonder_markdown <<<"$pr_files")

if [ "$action" = synchronize ] && [ -n "$before" ] && [ -n "$head" ]; then
  # Mislukte of lopende controles op de vorige kop: dan niets overslaan.
  runs=$(gh api "repos/$repo/commits/$before/check-runs" --paginate --jq \
    '.check_runs[] | select((.name | startswith("Claude") | not) and (.status != "completed" or (.conclusion | IN("failure","cancelled","timed_out","action_required")))) | .name' 2>/dev/null) && gelukt=1 || gelukt=0
  open=$(grep -c . <<<"$runs" || true)
  totaal=$(gh api "repos/$repo/commits/$before/check-runs" --jq '.total_count' 2>/dev/null || echo 0)
  if [ "$gelukt" = 1 ] && [ "$open" = 0 ] && [ "${totaal:-0}" -gt 0 ]; then
    sinds=$(vergelijk "$before" "$head") || sinds=ALLES
    if [ "$sinds" != ALLES ]; then
      # Alles wat sinds de vorige kop binnenkwam telt, ook code die via een samenvoeging van master komt: de
      # samenvoeging zelf is nergens getest, dus alleen een push met uitsluitend .md-wijzigingen slaat over.
      printf '%s\n' "$sinds" | zonder_markdown | sed '/^$/d'
      exit 0
    fi
  fi
fi

printf '%s\n' "$alle" | sed '/^$/d'
