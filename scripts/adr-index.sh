#!/usr/bin/env bash
# Print de lijst met beslissingsdossiers (nummer en titel) uit docs/adr/NNNN-*.md.
# De lijst wordt niet meer met de hand bijgehouden (dat gaf mergeconflicten tussen parallelle PR's).
# Gebruik: scripts/adr-index.sh
set -euo pipefail
dir="$(cd "$(dirname "$0")/../docs/adr" && pwd)"
printf '| Nr | Besluit |\n|---|---|\n'
for file in "$dir"/[0-9][0-9][0-9][0-9]-*.md; do
  number=$(basename "$file" | cut -c1-4)
  title=$(head -n1 "$file" | sed -E 's/^# *(ADR +)?[0-9]{4}[: ]* *//')
  printf '| %s | %s |\n' "$number" "$title"
done
