#!/usr/bin/env bash
# Runs the whole flow run on the sandbox of setup.sh and writes the Excel report.
# Usage: bash scripts/omzetting/flowrun/run.sh [--fresh] [inventory.json] [report.xlsx]
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
export FLOWRUN_WORK="${FLOWRUN_WORK:-/tmp/flowrun}"
FRESH=""; [ "${1:-}" = "--fresh" ] && { FRESH=--fresh; shift; }
INVENTORY="${1:-/mnt/project-files/omzetting/functie-inventaris-oud-nieuw.json}"
REPORT="${2:-$FLOWRUN_WORK/flowrun-report.xlsx}"
bash "$HERE/setup.sh" $FRESH
python3 "$HERE/map-routes.py" "$INVENTORY"
node "$HERE/run-get.mjs"
# Flows change data: order matters (F5 counts what F4 received). Each flow records itself in flows.jsonl.
for flow in f3-quote-accept f1-invoice f4-po-receive f5-stock-count f6-documents; do node "$HERE/flows/$flow.mjs" || echo "$flow failed"; done
bash "$HERE/flows/jobs.sh" | tee "$FLOWRUN_WORK/jobs.txt"
python3 "$HERE/report.py" "$INVENTORY" "$REPORT"
echo "Report: $REPORT"
