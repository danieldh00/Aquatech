#!/usr/bin/env bash
# al-getest.sh <job> <pattern>: exit code 0 when a push to master or develop does not have to run <job> again, because its result is
# known already. <pattern> matches the files that job is about. On any doubt (API error, no pull request, another tree) the exit
# code is 1 and the job runs. The pushed commit has to be one merge: the commit before the push is its first parent. Then either:
# 1. The push changes only the files release.yml writes (the merge of master back into develop). The same files go onto master
#    without a run as well ([skip ci]).
# 2. The pushed tree is the same as the tree of the head of its pull request, and that head contains the commit before the push:
#    the pull request run tested this very tree. And the pull request does not touch <pattern>, or <job> succeeded on that head.
# Needs: GH_TOKEN, GITHUB_REPOSITORY, GITHUB_SHA, GITHUB_EVENT_PATH, gh and jq.
# Test: backend/tests/Unit/AlreadyTestedScriptTest.php.
set -uo pipefail

job="$1"
pattern="$2"
api="repos/$GITHUB_REPOSITORY"
no() { echo "$job draait: $*"; exit 1; }
yes() { echo "$job overgeslagen: $*"; exit 0; }

before=$(jq -r '.before // empty' "$GITHUB_EVENT_PATH") || no "gebeurtenis niet te lezen"
commit=$(gh api "$api/commits/$GITHUB_SHA" --jq '"\(.commit.tree.sha) \(.parents[0].sha)"') || no "commit niet te lezen"
read -r tree parent <<<"$commit"
[ -n "$before" ] && [ "$before" = "$parent" ] || no "deze push is meer dan een merge"

# A renamed file counts with its old name too. GitHub cuts the list off at 300 files without an error.
files=$(gh api "$api/compare/$parent...$GITHUB_SHA" --jq '.files[] | .filename, (.previous_filename // empty)') || no "vergelijking mislukt"
count=$(grep -c . <<<"$files" || true)
if [ "$count" -gt 0 ] && [ "$count" -lt 300 ] \
  && ! grep -Evq '^(VERSION|CHANGELOG\.md|changes/[^/]+\.md|backend/resources/releases/releases\.js)$' <<<"$files"; then
  yes "alleen versie en releasenotes"
fi

head=$(gh api "$api/commits/$GITHUB_SHA/pulls" --jq "[.[] | select(.merged_at != null and .merge_commit_sha == \"$GITHUB_SHA\")][0].head.sha // empty") || no "pull request niet te lezen"
[ -n "$head" ] || no "geen pull request bij deze commit"
[ "$(gh api "$api/commits/$head" --jq .commit.tree.sha)" = "$tree" ] || no "de merge wijkt af van wat de pull request testte"
[ "$(gh api "$api/compare/$parent...$head" --jq .status)" = ahead ] || no "de pull request liep achter op de basis"
# The scope scripts themselves always count as touched, as in the workflows.
if [ "$count" -gt 0 ] && [ "$count" -lt 300 ] && ! grep -Eq "$pattern|^\.github/scripts/" <<<"$files"; then yes "niet geraakt"; fi
result=$(gh api "$api/commits/$head/check-runs?check_name=$job&filter=latest" --jq '[.check_runs[] | select(.app.slug == "github-actions") | .conclusion // "running"] | unique | join(" ")') || no "controles niet te lezen"
[ "$result" = success ] || no "op de pull request: ${result:-geen uitkomst}"
yes "geslaagd op de pull request met precies dezelfde inhoud"
