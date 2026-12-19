// New stack (backend/, frontend/): versions are git tags (vX.Y.Z) plus GitHub Releases, made only by the
// release workflow from changes/ fragments. There is no VERSION or CHANGELOG.md file for the new stack and the
// version fields in frontend/package.json and backend/composer.json are never bumped by hand.
// CHANGELOG.md and releases.js are also guarded by RELEASE_FILES in rules.mjs.
import { existsSync, readFileSync } from 'node:fs';
import { isAbsolute, relative, resolve } from 'node:path';
import { bashCommand, editedFile, isRecord } from '../lib/input.mjs';
import { gitSubcommand, simpleCommands, writeTargets } from '../lib/shell.mjs';

export const name = 'version-files-new-stack';

const GENERATED = /^(?:(?:backend|frontend)\/)?(?:VERSION|CHANGELOG\.md)$/;
const VERSIONED = new Set(['frontend/package.json', 'backend/composer.json']);
const MESSAGE =
  'Versies van de nieuwe stack (tags vX.Y.Z, GitHub Releases) maakt alleen de release-workflow; er is geen VERSION of CHANGELOG.md en het versieveld in frontend/package.json en backend/composer.json wijzig je niet met de hand. Voeg een fragment toe in changes/<naam>.md.';

/**
 * Path relative to the project root, with forward slashes. Null when outside the project.
 * @param {string} path @param {import('../lib/input.mjs').HookInput} input
 */
function projectRelative(path, input) {
  const absolute = isAbsolute(path) ? path : resolve(input.cwd, path);
  const rel = relative(input.projectDir, absolute).split('\\').join('/');
  return rel.startsWith('..') ? null : rel;
}

/** @param {string} path @param {import('../lib/input.mjs').HookInput} input */
function isGenerated(path, input) {
  const rel = projectRelative(path, input);
  return rel !== null && GENERATED.test(rel);
}

/** @param {string} text */
function versionOf(text) {
  return (text.match(/"version"\s*:\s*"[^"]*"/) ?? [''])[0];
}

/**
 * Whether an edit of a manifest changes (or adds) its version field.
 * @param {string} file absolute or relative path @param {import('../lib/input.mjs').HookInput} input
 */
function changesVersion(file, input) {
  const { toolInput } = input;
  /** @type {{ before: string, after: string }[]} */
  const changes = [];
  if (typeof toolInput.content === 'string') {
    const absolute = isAbsolute(file) ? file : resolve(input.cwd, file);
    changes.push({ before: existsSync(absolute) ? readFileSync(absolute, 'utf8') : '', after: toolInput.content });
  }
  const edits = Array.isArray(toolInput.edits) ? toolInput.edits.filter(isRecord) : [toolInput];
  for (const edit of edits) {
    if (typeof edit.new_string === 'string') changes.push({ before: typeof edit.old_string === 'string' ? edit.old_string : '', after: edit.new_string });
  }
  return changes.some(({ before, after }) => versionOf(after) !== '' && versionOf(after) !== versionOf(before) && before !== '');
}

/**
 * `git tag` writes unless it only lists (`git tag`, `-l`, `--list`, `--contains`, ...).
 * @param {string[]} args
 */
function isTagWrite(args) {
  if (args.length === 0) return false;
  const listing = ['-l', '--list', '--contains', '--no-contains', '--merged', '--no-merged', '--points-at', '-n', '--column', '--sort', '-v', '--verify'];
  return !args.some((a) => listing.includes(a) || a.startsWith('--sort=') || a.startsWith('--format='));
}

/** @param {import('../lib/input.mjs').HookInput} input */
export function check(input) {
  const file = editedFile(input);
  if (file !== null) {
    if (isGenerated(file, input)) return MESSAGE;
    const rel = projectRelative(file, input);
    return rel !== null && VERSIONED.has(rel) && changesVersion(file, input) ? MESSAGE : null;
  }

  const command = bashCommand(input);
  if (command === '') return null;
  if (writeTargets(command).some((target) => isGenerated(target, input))) return MESSAGE;

  for (const tokens of simpleCommands(command)) {
    if (tokens[0] === 'npm' && tokens[1] === 'version') return '`npm version` is geblokkeerd. ' + MESSAGE;
    if (tokens[0] === 'composer' && tokens[1] === 'config' && tokens[2] === 'version') return MESSAGE;
    if (tokens[0] === 'gh' && tokens[1] === 'release' && ['create', 'edit', 'delete', 'upload'].includes(tokens[2] ?? '')) return MESSAGE;
    const gitCmd = gitSubcommand(tokens);
    if (gitCmd !== null && gitCmd.sub === 'tag' && isTagWrite(gitCmd.args)) return MESSAGE;
    if (gitCmd !== null && gitCmd.sub === 'push' && gitCmd.args.some((a) => a === '--tags' || a === '--follow-tags' || /(?:^|:)(?:refs\/tags\/)?v\d/.test(a))) {
      return MESSAGE;
    }
  }
  return null;
}
