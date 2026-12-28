// PreToolUse-vangrail voor Claude Code: dwingt de "niet doen"-regels uit CLAUDE.md en AGENTS.md mechanisch af.
// Leest de toolaanroep als JSON van stdin; exitcode 2 + melding op stderr = geblokkeerd.
// Cross-platform (Node). Uitzetten voor één sessie kan alleen door de mens: omgevingsvariabele AQUATECH_HOOKS_OFF=1.
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, realpathSync } from 'node:fs';
import { basename, dirname, isAbsolute, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { ASK_FILES, BASH_RULES, FILE_RULES, RELEASE_FILES } from './rules.mjs';
import * as appliedMigrations from './rules/applied-migrations.mjs';
import * as serverCommands from './rules/server-commands.mjs';
import * as versionFilesNewStack from './rules/version-files-new-stack.mjs';

/** Losse regels uit rules/ (één regel per bestand, elk met een eigen test in __tests__/); naast de regels uit rules.mjs. */
export const RULES = [appliedMigrations, versionFilesNewStack, serverCommands];

/** Draait de losse regels uit rules/ op een aanroep ({ toolName, toolInput, cwd, projectDir }) en geeft de meldingen terug. */
export function checkRules(hookInput) {
  const problems = [];
  for (const rule of RULES) {
    try {
      const reason = rule.check(hookInput);
      if (reason !== null) problems.push(`[${rule.name}] ${reason}`);
    } catch {
      // een regel die zelf faalt blokkeert niets
    }
  }
  return problems;
}

/** Voert git uit in een map en geeft de uitvoer terug (leeg bij een fout). */
function git(directory, args) {
  try {
    return execFileSync('git', args, { cwd: directory, encoding: 'utf8', timeout: 8000, stdio: ['ignore', 'pipe', 'ignore'] }).trim();
  } catch {
    return '';
  }
}

/** Geeft de regels van `newText` terug die niet in `oldText` staan (zonder witruimte aan de randen). */
export function addedLines(oldText, newText) {
  const known = new Set(String(oldText || '').split(/\r?\n/).map((line) => line.trim()));
  return String(newText || '').split(/\r?\n/).filter((line) => line.trim() && !known.has(line.trim()));
}

/** Haalt de `for: [...]`-doelgroepen uit een stuk releases.js en normaliseert de witruimte. */
function stripAudience(text) {
  return String(text).replace(/,?\s*\bfor:\s*\[[^\]]*\]\s*,?/g, '').replace(/\s+/g, '');
}

/** Telt het aantal `for:`-doelgroepen in een stuk tekst. */
function countAudience(text) {
  return (String(text).match(/\bfor:\s*\[/g) || []).length;
}

/** Controleert een wijziging aan een beschermd releasebestand en geeft een melding terug (of null). */
export function releaseProblem(rel, change) {
  if (rel === RELEASE_FILES.changelog) {
    return 'CHANGELOG.md nooit zelf aanraken: release.yml doet dat na de merge. Maak een changes/<naam>.md.';
  }
  if (rel === RELEASE_FILES.releases) {
    const audienceOnly = stripAudience(change.old) === stripAudience(change.new) && countAudience(change.new) > countAudience(change.old) && change.old.trim() !== '';
    return audienceOnly ? null : 'releases.js nooit zelf aanraken (alleen een ontbrekende doelgroep `for: [...]` toevoegen mag). Maak een changes/<naam>.md.';
  }
  return null;
}

/** Verzamelt de wijzigingen {old, new} van een Edit/Write/MultiEdit-aanroep. */
export function changesOf(toolName, input, existing) {
  if (toolName === 'Write') return [{ old: existing, new: input.content || '' }];
  if (toolName === 'MultiEdit') return (input.edits || []).map((edit) => ({ old: edit.old_string || '', new: edit.new_string || '' }));
  return [{ old: input.old_string || '', new: input.new_string || '' }];
}

/** Beoordeelt een bestandswijziging; geeft { deny, ask, warn } met meldingen terug. */
export function checkFile(rel, changes, onMaster) {
  const result = { deny: [], ask: [], warn: [] };
  if (onMaster) result.deny.push('Nooit rechtstreeks op master werken: maak een branch vers vanaf origin/develop (claude/<naam>).');
  for (const change of changes) {
    const problem = releaseProblem(rel, change);
    if (problem) result.deny.push(problem);
  }
  const added = changes.flatMap((change) => addedLines(change.old, change.new)).join('\n');
  for (const rule of FILE_RULES) {
    if (!rule.paden.test(rel) || (rule.nietIn && rule.nietIn.test(rel))) continue;
    if (rule.patroon.test(added)) (rule.niveau === 'warn' ? result.warn : result.deny).push(`[${rule.id}] ${rule.melding}`);
  }
  for (const entry of ASK_FILES) if (entry.pad.test(rel)) result.ask.push(entry.melding);
  return result;
}

/** Geeft true als één opdrachtdeel (zonder && ; |) een beschermd releasebestand beschrijft. */
export function writesReleaseFile(segment) {
  const protectedFile = /(?:(?<![\w.-])CHANGELOG\.md|backend\/resources\/releases\/releases\.js)(?=$|[\s'"])/;
  if (!protectedFile.test(segment)) return false;
  if (/(?:^|\s)(?:sed\s+(?:-\w*\s+)*-i|perl\s+-\w*i|tee\b)/.test(segment)) return true;
  if (new RegExp(`>>?\\s*["']?\\S*${protectedFile.source}`).test(segment)) return true;
  const words = segment.trim().split(/\s+/);
  const last = (words[words.length - 1] || '').replace(/^["']|["']$/g, '');
  return /^(?:mv|cp|git\s+(?:checkout|restore))\b/.test(segment.trim()) && protectedFile.test(last);
}

/** Beoordeelt een Bash-opdracht; geeft { deny, ask, warn } met meldingen terug. */
export function checkBash(command, context = {}) {
  const result = { deny: [], ask: [], warn: [] };
  for (const rule of BASH_RULES) {
    if (rule.alleenBij && !rule.alleenBij.test(command)) continue;
    const text = rule.negeerTekst ? command.replace(rule.negeerTekst, '') : command;
    if (rule.patroon.test(text)) result.deny.push(`[${rule.id}] ${rule.melding}`);
  }
  const segments = command.split(/&&|\|\||;|\||\r?\n/);
  if (segments.some(writesReleaseFile)) {
    result.deny.push('[releasebestanden] CHANGELOG.md en releases.js nooit zelf aanraken: maak een changes/<naam>.md.');
  }
  const pushSegments = segments.filter((segment) => /\bgit\s+push\b/.test(segment));
  const isPush = pushSegments.length > 0;
  if (/\bgit\s+(?:commit|push)\b/.test(command) && context.branch === 'master') {
    result.deny.push('[master] Nooit rechtstreeks op master committen of pushen: werk in een eigen branch.');
  }
  if (pushSegments.some((segment) => /(?:\s|:)(?:refs\/heads\/)?master(?:\s|$)/.test(segment))) {
    result.deny.push('[master] Nooit naar master pushen: maak een PR.');
  }
  // On develop a push without a branch name goes to develop as well; the rule `develop` sees the ones that name it.
  const pushesCurrent = (segment) => {
    const [, ...refs] = segment.replace(/^.*?\bpush\b/, '').split(/\s+/).filter((word) => word && !word.startsWith('-'));
    return !refs.length || refs.includes('HEAD');
  };
  if (context.branch === 'develop' && pushSegments.some(pushesCurrent)) {
    result.deny.push('[develop] Never push to develop directly: open a PR with base develop (ADR 0167).');
  }
  if (pushSegments.some((segment) => /\s(?:--force(?![-\w])|-f)(?:\s|$)/.test(segment))) {
    result.deny.push('[force-push] Geen force-push (gebruik --force-with-lease alleen op je eigen branch na een merge).');
  }
  if (isPush && context.appChangedWithoutFragment) {
    result.warn.push('Er is een wijziging in backend/ of frontend/ maar nog geen changes/<naam>.md (zonder fragment faalt version-must-increase; alleen docs/CI: label geen-releasenotes).');
  }
  return result;
}

/** Geeft het echte pad van een bestand, of van de dichtstbijzijnde bestaande map erboven plus de rest (voor een nieuw bestand). */
export function realPathOf(path) {
  const rest = [];
  let current = path;
  while (!existsSync(current) && dirname(current) !== current) {
    rest.unshift(basename(current));
    current = dirname(current);
  }
  return resolve(realpathSync(current), ...rest);
}

/** Leest stdin volledig als tekst. */
async function readStdin() {
  const chunks = [];
  for await (const chunk of process.stdin) chunks.push(chunk);
  return Buffer.concat(chunks).toString('utf8');
}

/** Zet het resultaat om in een exitcode en uitvoer voor Claude Code. */
function finish(result) {
  if (result.deny.length) {
    process.stderr.write(`Geblokkeerd door de projectvangrail (.claude/hooks):\n- ${result.deny.join('\n- ')}\n`);
    process.exit(2);
  }
  const output = { hookEventName: 'PreToolUse' };
  if (result.ask.length) {
    output.permissionDecision = 'ask';
    output.permissionDecisionReason = result.ask.join(' ');
  }
  if (result.warn.length) output.additionalContext = `Let op: ${result.warn.join(' ')}`;
  if (output.permissionDecision || output.additionalContext) process.stdout.write(JSON.stringify({ hookSpecificOutput: output }));
  process.exit(0);
}

/** Hoofdprogramma: leest de aanroep en beoordeelt hem. */
async function main() {
  if (process.env.AQUATECH_HOOKS_OFF === '1') process.exit(0);
  let call;
  try {
    call = JSON.parse(await readStdin());
  } catch {
    process.exit(0);
  }
  const input = call.tool_input || {};
  const root = realPathOf(resolve(process.env.CLAUDE_PROJECT_DIR || call.cwd || process.cwd()));
  const branch = git(root, ['rev-parse', '--abbrev-ref', 'HEAD']);
  const hookInput = { toolName: call.tool_name || '', toolInput: input, cwd: call.cwd ? realPathOf(resolve(call.cwd)) : root, projectDir: root };
  if (call.tool_name === 'Bash') {
    let appChangedWithoutFragment = false;
    if (/\bgit\s+push\b/.test(input.command || '')) {
      const files = git(root, ['diff', '--name-only', 'origin/develop...HEAD']).split('\n').filter(Boolean);
      appChangedWithoutFragment = files.some((file) => /^(backend|frontend)\//.test(file)) && !files.some((file) => /^changes\/(?!README\.md$).+\.md$/.test(file));
    }
    const bashResult = checkBash(input.command || '', { branch, appChangedWithoutFragment });
    bashResult.deny.push(...checkRules(hookInput));
    finish(bashResult);
    return;
  }
  if (!input.file_path) process.exit(0);
  const absolute = realPathOf(isAbsolute(input.file_path) ? input.file_path : resolve(root, input.file_path));
  const rel = relative(root, absolute).split('\\').join('/');
  if (rel.startsWith('..')) process.exit(0);
  const existing = call.tool_name === 'Write' && existsSync(absolute) ? readFileSync(absolute, 'utf8') : '';
  const fileResult = checkFile(rel, changesOf(call.tool_name, input, existing), branch === 'master');
  fileResult.deny.push(...checkRules({ ...hookInput, toolInput: { ...input, file_path: absolute } }));
  finish(fileResult);
}

if (process.argv[1] && realpathSync(fileURLToPath(import.meta.url)) === realpathSync(process.argv[1])) await main();
