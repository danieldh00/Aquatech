#!/usr/bin/env bash
# PreToolUse-nudge: wijst Grep/Bash-zoekopdrachten en Read/Glob naar de code-graph (Graphify).
# Argument: `search` (Bash|Grep) of `read` (Read|Glob). Alleen een hint (additionalContext): blokkeert nooit,
# werkt naast guard.mjs (daar wint een deny). Stil zonder graph, zonder graphify of in CI.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" 2>/dev/null || exit 0
[ -f graphify-out/graph.json ] || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  export PATH="$(uv tool dir --bin 2>/dev/null):$HOME/.local/bin:$PATH"
  command -v graphify >/dev/null 2>&1 || exit 0
fi
graphify hook-guard "${1:-search}" 2>/dev/null
exit 0
