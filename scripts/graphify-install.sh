#!/usr/bin/env bash
# Zet de Graphify-opzet (code-graph voor Claude Code-sessies) in de repo waar je het draait.
# Idempotent: tweede run verandert niets. Overschrijft nooit .claude/settings.json of CLAUDE.md,
# maar voegt alleen toe wat ontbreekt. Gebruik: bash graphify-install.sh [repo-map]
set -euo pipefail

GRAPHIFY_VERSION="0.9.129"
UV_VERSION="0.11.32"

TARGET="${1:-.}"
cd "$TARGET"
git rev-parse --show-toplevel >/dev/null 2>&1 || { echo "Geen git-repo: $(pwd)" >&2; exit 1; }
cd "$(git rev-parse --show-toplevel)"

mkdir -p .claude/hooks

# 1. Hook-script (altijd naar de vaste versie bijgewerkt)
cat > .claude/hooks/graphify-start.sh <<HOOK
#!/usr/bin/env bash
# SessionStart: bouwt de code-graph (Graphify) zodat sessies \`graphify def|callers|query\` kunnen gebruiken.
# Alleen code (tree-sitter, geen model, geen sleutel). Vaste versie; nooit een fout die de sessie blokkeert.
GRAPHIFY_VERSION="${GRAPHIFY_VERSION}"
# Nooit in CI (review-jobs hebben geheimen; geen externe installatie naast PR-inhoud).
[ -n "\$GITHUB_ACTIONS" ] && exit 0
cd "\${CLAUDE_PROJECT_DIR:-.}" || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  command -v uv >/dev/null 2>&1 || pip install -q "uv==${UV_VERSION}" >/dev/null 2>&1 || exit 0
  uv tool install -q "graphifyy==\${GRAPHIFY_VERSION}" >/dev/null 2>&1 || exit 0
  export PATH="\$(uv tool dir --bin 2>/dev/null):\$PATH"
fi
graphify update . >/dev/null 2>&1 && echo "Graphify: graph klaar in graphify-out/." || true
exit 0
HOOK
chmod +x .claude/hooks/graphify-start.sh
echo "ok  .claude/hooks/graphify-start.sh"

# 2. settings.json samenvoegen (hook + permissie), bestaande inhoud blijft staan
SETTINGS=".claude/settings.json"
[ -f "$SETTINGS" ] || echo '{}' > "$SETTINGS"
if command -v node >/dev/null 2>&1; then
  node - "$SETTINGS" <<'JS'
const fs = require('fs');
const file = process.argv[2];
const settings = JSON.parse(fs.readFileSync(file, 'utf8') || '{}');
const command = 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-start.sh"';
settings.hooks ??= {};
settings.hooks.SessionStart ??= [];
const present = settings.hooks.SessionStart.some((entry) =>
  (entry.hooks || []).some((hook) => hook.command === command));
if (!present) settings.hooks.SessionStart.push({ hooks: [{ type: 'command', command }] });
settings.permissions ??= {};
settings.permissions.allow ??= [];
if (!settings.permissions.allow.includes('Bash(graphify:*)')) settings.permissions.allow.push('Bash(graphify:*)');
fs.writeFileSync(file, JSON.stringify(settings, null, 2) + '\n');
JS
elif command -v jq >/dev/null 2>&1; then
  tmp="$(mktemp)"
  jq --arg cmd 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-start.sh"' '
    .hooks.SessionStart = ((.hooks.SessionStart // []) as $s
      | if any($s[]?; any(.hooks[]?; .command == $cmd)) then $s
        else $s + [{hooks: [{type: "command", command: $cmd}]}] end)
    | .permissions.allow = ((.permissions.allow // []) | if index("Bash(graphify:*)") then . else . + ["Bash(graphify:*)"] end)
  ' "$SETTINGS" > "$tmp" && mv "$tmp" "$SETTINGS"
else
  echo "Node of jq nodig om $SETTINGS samen te voegen." >&2; exit 1
fi
echo "ok  $SETTINGS"

# 2b. Nudge-hook (PreToolUse hint naar de graph; blokkeert nooit, werkt naast bestaande hooks)
cat > .claude/hooks/graphify-guard.sh <<'GUARD'
#!/usr/bin/env bash
# PreToolUse-nudge: wijst Grep/Bash-zoekopdrachten en Read/Glob naar de code-graph (Graphify).
# Argument: `search` (Bash|Grep) of `read` (Read|Glob). Alleen een hint: blokkeert nooit. Stil zonder graph, zonder graphify of in CI.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" 2>/dev/null || exit 0
[ -f graphify-out/graph.json ] || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  export PATH="$(uv tool dir --bin 2>/dev/null):$HOME/.local/bin:$PATH"
  command -v graphify >/dev/null 2>&1 || exit 0
fi
graphify hook-guard "${1:-search}" 2>/dev/null
exit 0
GUARD
chmod +x .claude/hooks/graphify-guard.sh
node - "$SETTINGS" <<'JS'
const fs = require('fs');
const file = process.argv[2];
const settings = JSON.parse(fs.readFileSync(file, 'utf8') || '{}');
const guard = (arg) => `bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-guard.sh" ${arg}`;
const add = (event, matcher, command) => {
  settings.hooks[event] ??= [];
  const present = settings.hooks[event].some((entry) => entry.matcher === matcher && (entry.hooks || []).some((hook) => hook.command === command));
  if (!present) settings.hooks[event].push({ matcher, hooks: [{ type: 'command', command, timeout: 10 }] });
};
add('PreToolUse', 'Bash|Grep', guard('search'));
add('PreToolUse', 'Read|Glob', guard('read'));
add('SessionStart', 'compact', guard('compact'));
fs.writeFileSync(file, JSON.stringify(settings, null, 2) + '\n');
JS
echo "ok  .claude/hooks/graphify-guard.sh"

# 3. .gitignore
touch .gitignore
if ! grep -qxF 'graphify-out/' .gitignore; then
  printf '\n# Graphify (code-graph, lokaal gebouwd door .claude/hooks/graphify-start.sh)\ngraphify-out/\n' >> .gitignore
fi
echo "ok  .gitignore"

# 4. CLAUDE.md (alleen toevoegen als de sectie ontbreekt)
touch CLAUDE.md
if ! grep -q '^## Graphify' CLAUDE.md; then
  cat >> CLAUDE.md <<MD

## Graphify (code-graph voor sessies)
Hulpmiddel in de sessie: Graphify (\`graphifyy\`, vaste versie in \`.claude/hooks/graphify-start.sh\`) bouwt bij sessiestart een kennisgraaf van de code (SessionStart-hook, geen model, geen sleutel; installatie van uv en graphifyy via PyPI, op vaste versie; de hook slaat CI over). Het zit niet in het product.
- \`graphify def NAAM\`, \`graphify callers NAAM\`, \`graphify importers BESTAND\`, \`graphify outline BESTAND\`, \`graphify query "vraag"\` geven file:line zonder brede greps. Leeg antwoord: val terug op \`rg\`.
- \`graphify-out/\` staat in \`.gitignore\` en wordt nooit gecommit. Na grote wijzigingen: \`graphify update .\`.
- Sturing: \`.claude/hooks/graphify-guard.sh\` geeft bij Grep/Read een hint met graph-treffers (blokkeert nooit). Docs: \`graphify section "<kopje>"\`. Geen \`graphify claude install\`.
MD
fi
echo "ok  CLAUDE.md"
echo "Klaar. Controleer met git diff en commit zelf."
