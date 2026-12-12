#!/usr/bin/env bash
# Geeft de bestanden (zonder .md) die deze PR-run echt moet controleren, één per regel, of de enkele regel ALLES
# als dat niet te bepalen is. Een lege uitvoer betekent: niets dat tests of scans nodig heeft (alleen documentatie).
#
# Twee regels:
# 1. Alle bestanden van de PR ten opzichte van de basis, zonder .md. Dit is de standaard.
# 2. Bij een volgende push (synchronize) wordt alleen gekeken naar wat nieuw is sinds de vorige geteste kop: een
#    samenvoeging van master in de branch telt alleen voor de bestanden die van beide kanten afwijken (de
#    conflictoplossing; de tweede ouder moet de huidige kop van de basisbranch zijn), want de rest was al getest (op de branch) of komt van master (daar draait de CI zelf).
#    Voorwaarde: de vorige kop heeft geen mislukte of nog lopende controles (de Claude-reviews tellen niet mee).
# MD_TELT_MEE='<regex>' laat .md-bestanden die daarop passen toch meetellen.
# Bij elke twijfel (API-fout, meer dan 300 bestanden in een vergelijking) komt het resultaat van regel 1.
# Vereist: GH_TOKEN, GITHUB_REPOSITORY, GITHUB_EVENT_PATH (staan in elke Actions-run), gh en jq.
set -uo pipefail

repo="$GITHUB_REPOSITORY"
number=$(jq -r '.pull_request.number // empty' "$GITHUB_EVENT_PATH")
action=$(jq -r '.action // empty' "$GITHUB_EVENT_PATH")
before=$(jq -r '.before // empty' "$GITHUB_EVENT_PATH")
head=$(jq -r '.pull_request.head.sha // empty' "$GITHUB_EVENT_PATH")
base=$(jq -r '.pull_request.base.sha // empty' "$GITHUB_EVENT_PATH")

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
      parents=$(gh api "repos/$repo/commits/$head" --jq '.parents | map(.sha) | join(" ")' 2>/dev/null || echo "")
      read -r ouder1 ouder2 extra <<<"$parents"
      if [ -n "${ouder2:-}" ] && [ -z "${extra:-}" ] && [ "$ouder1" = "$before" ] && [ "$ouder2" = "$base" ]; then
        # Alleen een samenvoeging van de huidige kop van de basisbranch telt; een andere tweede ouder kan elke
        # commit zijn (ook een ongescande), dan valt het terug op alle PR-bestanden.
        # Samenvoeging van master: alleen bestanden die van beide ouders afwijken zijn nieuw werk.
        van_master=$(vergelijk "$ouder2" "$head") || van_master=ALLES
        if [ "$van_master" != ALLES ]; then
          eigen=$(comm -12 <(sort <<<"$sinds") <(sort <<<"$van_master") | zonder_markdown)
          printf '%s\n' "$eigen" | sed '/^$/d'
          exit 0
        fi
      elif [ -z "${ouder2:-}" ] && [ "$ouder1" = "$before" ]; then
        printf '%s\n' "$sinds" | zonder_markdown | sed '/^$/d'
        exit 0
      fi
    fi
  fi
fi

printf '%s\n' "$alle" | sed '/^$/d'
