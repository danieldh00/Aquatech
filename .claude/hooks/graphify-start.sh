#!/usr/bin/env bash
# SessionStart: bouwt de code-graph (Graphify) zodat threads `graphify def|callers|query` kunnen gebruiken.
# Alleen code (tree-sitter, geen model, geen sleutel). Vaste versie; nooit een fout die de sessie blokkeert.
GRAPHIFY_VERSION="0.9.129"
# Nooit in CI (review-jobs hebben geheimen; geen externe installatie naast PR-inhoud).
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  command -v uv >/dev/null 2>&1 || pip install -q "uv==0.11.32" >/dev/null 2>&1 || exit 0
  uv tool install -q "graphifyy==${GRAPHIFY_VERSION}" >/dev/null 2>&1 || exit 0
  export PATH="$(uv tool dir --bin 2>/dev/null):$PATH"
fi
# Scope: the frozen old app (hub/) stays out of the graph except the webshop storefront (see .claude/graphifyignore-hub.txt).
# GRAPHIFY_HUB=1 puts all of hub/ back in (for porting old behaviour to backend/ + frontend/).
if [ "$GRAPHIFY_HUB" = "1" ]; then rm -f hub/.graphifyignore; else cp .claude/graphifyignore-hub.txt hub/.graphifyignore 2>/dev/null; fi
graphify update . >/dev/null 2>&1 && echo "Graphify: graph klaar in graphify-out/ (zie CLAUDE.md, sectie Graphify)." || true
exit 0
