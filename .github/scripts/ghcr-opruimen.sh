#!/usr/bin/env bash
# Keeps the newest N image versions per GHCR package and deletes the rest (private packages count against a small quota).
#
#   ghcr-opruimen.sh select <keep>       reads the versions JSON (GitHub API list) on stdin, prints the ids to delete
#   ghcr-opruimen.sh run <package>...    lists, selects and deletes (DRY_RUN=1 only prints); needs gh and GH_TOKEN
#
# What stays: every version whose tags include latest, master, stable or develop; the <keep> newest tagged image versions; the
# signature/attestation tags (sha256-<digest>, with or without .sig/.att) of the kept images; every untagged version created after the
# oldest kept image minus one hour (those are the per-platform manifests of kept multi-arch images).
# Everything else older than that goes. Owner: OWNER (default: the owner of GITHUB_REPOSITORY).
set -euo pipefail

select_ids() { # <keep>; JSON on stdin
  jq -r --argjson keep "$1" '
    def tags: (.metadata.container.tags // []);
    def is_attest: (tags | length > 0) and (tags | all(test("^sha256-[0-9a-f]{64}(\\.(sig|att))?$")));
    def pinned: (tags | any(. == "latest" or . == "master" or . == "stable" or . == "develop"));
    sort_by(.created_at) | reverse as $all
    | ($all | map(select((tags | length > 0) and (is_attest | not)))) as $images
    | ($images | map(select(pinned)) + ($images | map(select(pinned | not)) | .[0:$keep])) as $kept
    | ($kept | map(.name)) as $keptDigests
    | ($kept | map(.created_at) | min // "9999") as $oldest
    | ($oldest | sub("Z$"; "") | strptime("%Y-%m-%dT%H:%M:%S") | mktime - 3600) as $cutoff
    | $all[]
    | select(
        (pinned | not)
        and ((.name as $digest | $keptDigests | index($digest)) == null)
        and (if is_attest then
               ((tags | map(select(test("^sha256-"))) | map(sub("^sha256-"; "sha256:") | sub("\\.(sig|att)$"; ""))) as $targets
                | ($targets | any(. as $target | $keptDigests | index($target))) | not)
             elif (tags | length) == 0 then
               ((.created_at | sub("Z$"; "") | strptime("%Y-%m-%dT%H:%M:%S") | mktime) < $cutoff)
             else true end))
    | .id' 
}

run() {
  local owner="${OWNER:-${GITHUB_REPOSITORY%%/*}}" package ids id keep="${KEEP:-10}"
  for package in "$@"; do
    ids="$(gh api --paginate "users/$owner/packages/container/$package/versions?per_page=100" | jq -s 'add // []' | select_ids "$keep")"
    echo "$package: $(grep -c . <<<"$ids" || true) version(s) te verwijderen"
    for id in $ids; do
      if [ "${DRY_RUN:-0}" = 1 ]; then echo "  (proef) zou $id verwijderen"; continue; fi
      gh api -X DELETE "users/$owner/packages/container/$package/versions/$id" >/dev/null && echo "  verwijderd $id"
    done
  done
}

case "${1:-}" in
  select) select_ids "${2:-10}" ;;
  run) shift; run "$@" ;;
  *) echo "gebruik: select <keep> | run <package>..." >&2; exit 2 ;;
esac
