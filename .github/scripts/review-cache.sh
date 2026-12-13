#!/usr/bin/env bash
# Review cache voor de Claude-reviews: een review geldt voor de eigen wijziging van de PR, niet voor de basis.
# Een rebase of samenvoeging van master die de eigen diff niet verandert, hoeft dus geen nieuwe review.
#
#   review-cache.sh hash <basis-ref> <kop-ref>      geeft de sleutel van de eigen diff (patch-id, zonder regelnummers)
#   review-cache.sh lookup <soort> <sleutel> <pr>   exit 0 bij een eerder akkoord op precies deze sleutel
#   review-cache.sh store <soort> <sleutel> <pr>    legt een akkoord vast (alleen aanroepen na een akkoord-oordeel)
#
# <soort> is code of security. Het akkoord staat als opmerking van github-actions[bot] op de PR met een marker.
# Een gewijzigde diff geeft een andere sleutel en dus altijd een verse, volledige review. Verhoog CACHE_VERSION
# als de reviewprompts veranderen: oude akkoorden tellen dan niet meer.
# Vereist (lookup/store): GH_TOKEN, GITHUB_REPOSITORY, gh en jq.
set -uo pipefail
CACHE_VERSION=1

case "${1:-}" in
  hash)
    patch=$(git diff --no-color --binary "$2...$3" | git patch-id --stable | cut -d' ' -f1) || exit 1
    [ -n "$patch" ] || { echo "lege diff" >&2; exit 1; }
    printf '%s:%s' "$CACHE_VERSION" "$patch" | sha256sum | cut -d' ' -f1
    ;;
  lookup)
    marker="<!-- claude-review-cache:$2 -->"
    gh api "repos/$GITHUB_REPOSITORY/issues/$4/comments" --paginate --jq \
      '.[] | select(.user.login == "github-actions[bot]") | .body' 2>/dev/null \
      | grep -Fq "$marker hash=$3" 
    ;;
  store)
    marker="<!-- claude-review-cache:$2 -->"
    body="$marker hash=$3
Claude $2 review: akkoord voor diff \`${3:0:12}\`. Een push die de eigen diff niet wijzigt (rebase, samenvoeging van master) hergebruikt dit oordeel."
    id=$(gh api "repos/$GITHUB_REPOSITORY/issues/$4/comments" --paginate --jq \
      ".[] | select(.user.login == \"github-actions[bot]\" and (.body | startswith(\"$marker\"))) | .id" | head -n 1)
    if [ -n "$id" ]; then
      gh api -X PATCH "repos/$GITHUB_REPOSITORY/issues/comments/$id" -f body="$body" >/dev/null
    else
      gh api -X POST "repos/$GITHUB_REPOSITORY/issues/$4/comments" -f body="$body" >/dev/null
    fi
    ;;
  *) echo "gebruik: hash|lookup|store" >&2; exit 2 ;;
esac
