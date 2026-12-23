#!/usr/bin/env bash
# Prints the files (without .md) this pull request run really has to check, one per line, or the single line ALLES when that
# cannot be told. Empty output means: nothing that needs tests or scans (documentation only).
#
# Two rules:
# 1. All files of the pull request against its base, without .md. This is the default.
# 2. On a later push (synchronize) only what is new since the previous tested head counts. That gives an empty list only when
#    the push changes nothing but .md files (also within a merge of the base branch: when code comes in with it, everything
#    runs for that code). Condition: the push builds on the previous head (no force-push) and that head has no failed or
#    running checks (the Claude reviews do not count).
# MD_TELT_MEE='<regex>' makes .md files that match count anyway.
# On any doubt (API error, more than 300 files in a comparison) the result is that of rule 1.
# Needs: GH_TOKEN, GITHUB_REPOSITORY, GITHUB_EVENT_PATH (present in every Actions run), jq and curl; gh is optional.
# Test: backend/tests/Unit/OwnChangesScriptTest.php.
set -uo pipefail

# The self-hosted runner has no `gh`: every run was then "ALLES" and the filter did nothing. Minimal replacement of
# `gh api <path> [--paginate] [--jq <filter>]` with curl (only what this script uses: GET, follows Link: rel="next").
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

# Optional: MD_TELT_MEE='<regex>' keeps .md files that match in the list (e.g. documentation that tests read).
zonder_markdown() { awk -v keep="${MD_TELT_MEE:-}" '$0 !~ /\.md$/ || (keep != "" && $0 ~ keep)'; }

# Files that are new since an earlier head; fails when the list may be incomplete.
vergelijk() {
  local json
  # GitHub compares with the common ancestor: after a force-push that drops commits the list is empty or too short, while
  # the head it goes back to may have failed (Melding: TAK-0396). Only a head that builds on the earlier one counts.
  json=$(gh api "repos/$repo/compare/$1...$2" --paginate --jq 'if .status == "ahead" then [.files[]?.filename] | join("\n") else error("not ahead") end') || return 1
  # The compare API cuts off at 300 files without an error: the list cannot be trusted then.
  [ "$(grep -c . <<<"$json" || true)" -lt 300 ] || return 1
  printf '%s\n' "$json"
}

[ -n "$number" ] || { echo ALLES; exit 0; }

pr_files=$(gh api "repos/$repo/pulls/$number/files" --paginate --jq '.[].filename') || { echo ALLES; exit 0; }
alle=$(zonder_markdown <<<"$pr_files")

if [ "$action" = synchronize ] && [ -n "$before" ] && [ -n "$head" ]; then
  # Failed or running checks on the previous head: skip nothing.
  runs=$(gh api "repos/$repo/commits/$before/check-runs" --paginate --jq \
    '.check_runs[] | select((.name | startswith("Claude") | not) and (.status != "completed" or (.conclusion | IN("failure","cancelled","timed_out","action_required")))) | .name' 2>/dev/null) && gelukt=1 || gelukt=0
  open=$(grep -c . <<<"$runs" || true)
  totaal=$(gh api "repos/$repo/commits/$before/check-runs" --jq '.total_count' 2>/dev/null || echo 0)
  if [ "$gelukt" = 1 ] && [ "$open" = 0 ] && [ "${totaal:-0}" -gt 0 ]; then
    sinds=$(vergelijk "$before" "$head") || sinds=ALLES
    if [ "$sinds" != ALLES ]; then
      # Everything that came in since the previous head counts, also code from a merge of the base branch: that merge is
      # tested nowhere, so only a push with nothing but .md changes skips.
      printf '%s\n' "$sinds" | zonder_markdown | sed '/^$/d'
      exit 0
    fi
  fi
fi

printf '%s\n' "$alle" | sed '/^$/d'
