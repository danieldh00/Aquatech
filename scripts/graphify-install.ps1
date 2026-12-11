<#
Zet de Graphify-opzet (code-graph voor Claude Code-sessies) in de repo waar je het draait.
Idempotent: overschrijft nooit .claude/settings.json of CLAUDE.md, voegt alleen toe wat ontbreekt.
Gebruik (in een repo-map): .\graphify-install.ps1 [-Path <repo-map>]
De hook zelf is een bash-script (Claude Code op Windows gebruikt Git Bash).
#>
param([string]$Path = '.')
$ErrorActionPreference = 'Stop'

$GraphifyVersion = '0.9.129'
$UvVersion = '0.11.32'

Set-Location $Path
$root = (git rev-parse --show-toplevel 2>$null)
if (-not $root) { throw "Geen git-repo: $(Get-Location)" }
Set-Location $root

$utf8 = New-Object System.Text.UTF8Encoding($false)
function Write-Text($file, $text) {
  [System.IO.File]::WriteAllText((Join-Path (Get-Location) $file), $text, $utf8)
}

New-Item -ItemType Directory -Force .claude/hooks | Out-Null

# 1. Hook-script (LF-regeleinden, altijd naar de vaste versie bijgewerkt)
$hook = @'
#!/usr/bin/env bash
# SessionStart: bouwt de code-graph (Graphify) zodat sessies `graphify def|callers|query` kunnen gebruiken.
# Alleen code (tree-sitter, geen model, geen sleutel). Vaste versie; nooit een fout die de sessie blokkeert.
GRAPHIFY_VERSION="@@GV@@"
# Nooit in CI (review-jobs hebben geheimen; geen externe installatie naast PR-inhoud).
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
if ! command -v graphify >/dev/null 2>&1; then
  command -v uv >/dev/null 2>&1 || pip install -q "uv==@@UV@@" >/dev/null 2>&1 || exit 0
  uv tool install -q "graphifyy==${GRAPHIFY_VERSION}" >/dev/null 2>&1 || exit 0
  export PATH="$(uv tool dir --bin 2>/dev/null):$PATH"
fi
graphify update . >/dev/null 2>&1 && echo "Graphify: graph klaar in graphify-out/." || true
exit 0
'@
$hook = $hook.Replace('@@GV@@', $GraphifyVersion).Replace('@@UV@@', $UvVersion) -replace "`r`n", "`n"
Write-Text '.claude/hooks/graphify-start.sh' ($hook + "`n")
Write-Host 'ok  .claude/hooks/graphify-start.sh'

# 1b. Nudge-hook (PreToolUse hint naar de graph; blokkeert nooit, werkt naast bestaande hooks)
$guard = @'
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
'@
$guard = $guard -replace "`r`n", "`n"
Write-Text '.claude/hooks/graphify-guard.sh' ($guard + "`n")
Write-Host 'ok  .claude/hooks/graphify-guard.sh'

# 2. settings.json samenvoegen
$settingsFile = '.claude/settings.json'
$command = 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-start.sh"'
if ((Test-Path $settingsFile) -and (Get-Content $settingsFile -Raw).Trim()) {
  $settings = Get-Content $settingsFile -Raw | ConvertFrom-Json
} else {
  $settings = [pscustomobject]@{}
}
function Ensure-Prop($obj, $name, $default) {
  if (-not $obj.PSObject.Properties[$name]) { $obj | Add-Member -NotePropertyName $name -NotePropertyValue $default }
}
Ensure-Prop $settings 'hooks' ([pscustomobject]@{})
Ensure-Prop $settings.hooks 'SessionStart' @()
$present = $false
foreach ($entry in @($settings.hooks.SessionStart)) {
  foreach ($h in @($entry.hooks)) { if ($h.command -eq $command) { $present = $true } }
}
if (-not $present) {
  $entry = [pscustomobject]@{ hooks = @([pscustomobject]@{ type = 'command'; command = $command }) }
  $settings.hooks.SessionStart = @($settings.hooks.SessionStart) + $entry
}
# Nudge-hooks: PreToolUse (Bash|Grep, Read|Glob) en SessionStart compact, elk één keer
function Add-Hook($event, $matcher, $cmd) {
  Ensure-Prop $settings.hooks $event @()
  $found = $false
  foreach ($entry in @($settings.hooks.$event)) {
    if ($entry.matcher -eq $matcher) { foreach ($h in @($entry.hooks)) { if ($h.command -eq $cmd) { $found = $true } } }
  }
  if (-not $found) {
    $new = [pscustomobject]@{ matcher = $matcher; hooks = @([pscustomobject]@{ type = 'command'; command = $cmd; timeout = 10 }) }
    $settings.hooks.$event = @($settings.hooks.$event) + $new
  }
}
Add-Hook 'PreToolUse' 'Bash|Grep' 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-guard.sh" search'
Add-Hook 'PreToolUse' 'Read|Glob' 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-guard.sh" read'
Add-Hook 'SessionStart' 'compact' 'bash "$CLAUDE_PROJECT_DIR/.claude/hooks/graphify-guard.sh" compact'
Ensure-Prop $settings 'permissions' ([pscustomobject]@{})
Ensure-Prop $settings.permissions 'allow' @()
if (@($settings.permissions.allow) -notcontains 'Bash(graphify:*)') {
  $settings.permissions.allow = @($settings.permissions.allow) + 'Bash(graphify:*)'
}
Write-Text $settingsFile (($settings | ConvertTo-Json -Depth 20) + "`n")
Write-Host "ok  $settingsFile"

# 3. .gitignore
if (-not (Test-Path .gitignore)) { New-Item .gitignore -ItemType File | Out-Null }
if (-not (Select-String -Path .gitignore -SimpleMatch -Pattern 'graphify-out/' -Quiet)) {
  Add-Content .gitignore "`n# Graphify (code-graph, lokaal gebouwd door .claude/hooks/graphify-start.sh)`ngraphify-out/"
}
Write-Host 'ok  .gitignore'

# 4. CLAUDE.md
if (-not (Test-Path CLAUDE.md)) { New-Item CLAUDE.md -ItemType File | Out-Null }
if (-not (Select-String -Path CLAUDE.md -Pattern '^## Graphify' -Quiet)) {
  $section = @'

## Graphify (code-graph voor sessies)
Hulpmiddel in de sessie: Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt bij sessiestart een kennisgraaf van de code (SessionStart-hook, geen model, geen sleutel; installatie van uv en graphifyy via PyPI, op vaste versie; de hook slaat CI over). Het zit niet in het product.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Leeg antwoord: val terug op `rg`.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit. Na grote wijzigingen: `graphify update .`.
- Sturing: `.claude/hooks/graphify-guard.sh` geeft bij Grep/Read een hint met graph-treffers (blokkeert nooit). Docs: `graphify section "<kopje>"`. Geen `graphify claude install`.
'@
  Add-Content CLAUDE.md ($section -replace "`r`n", "`n")
}
Write-Host 'ok  CLAUDE.md'
Write-Host 'Klaar. Controleer met git diff en commit zelf.'
