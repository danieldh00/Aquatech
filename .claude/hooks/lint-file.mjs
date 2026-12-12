#!/usr/bin/env node
// PostToolUse for the new stack: lints the file Claude just edited. ESLint for frontend/ code (reports),
// Pint for backend/ PHP (formats in place). Never blocks: problems are handed to Claude as extra context and the
// exit code is always 0. Silent when the tool is not installed or cannot run. hub/ is handled by post-edit.mjs.
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { extname, isAbsolute, join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { editedFile, parseHookInput } from './lib/input.mjs';

/**
 * Decides which linter applies to a file. Exported for tests.
 * @param {string} file absolute path
 * @param {string} projectDir
 * @returns {{ tool: 'eslint' | 'pint', cwd: string, bin: string, args: string[] } | null}
 */
export function linterFor(file, projectDir) {
  const rel = relative(projectDir, file).split('\\').join('/');
  if (rel.startsWith('frontend/') && ['.ts', '.tsx', '.vue', '.js', '.mjs', '.cjs'].includes(extname(file))) {
    const cwd = join(projectDir, 'frontend');
    return { tool: 'eslint', cwd, bin: join(cwd, 'node_modules', '.bin', 'eslint'), args: ['--max-warnings=0', '--no-warn-ignored', file] };
  }
  if (rel.startsWith('backend/') && extname(file) === '.php' && !rel.startsWith('backend/vendor/')) {
    const cwd = join(projectDir, 'backend');
    return { tool: 'pint', cwd, bin: join(cwd, 'vendor', 'bin', 'pint'), args: ['--quiet', file] };
  }
  return null;
}

/**
 * Runs the linter for a hook call and returns the report for Claude, or null when there is nothing to say.
 * Exit code 1 means "problems found"; anything else (tool crashed, wrong PHP version, timeout) stays silent.
 * @param {import('./lib/input.mjs').HookInput} input
 * @returns {string | null}
 */
export function lintReport(input) {
  const edited = editedFile(input);
  if (edited === null) return null;
  const file = isAbsolute(edited) ? edited : resolve(input.cwd, edited);
  const linter = linterFor(file, input.projectDir);
  if (linter === null || !existsSync(linter.bin) || !existsSync(file)) return null;
  const result = spawnSync(linter.bin, linter.args, { cwd: linter.cwd, encoding: 'utf8', timeout: 90_000 });
  if (result.status !== 1) return null;
  return `${linter.tool} meldt problemen in ${file}:\n${result.stdout}${result.stderr}`.trim();
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  try {
    const report = process.env.AQUATECH_HOOKS_OFF === '1' ? null : lintReport(parseHookInput(readFileSync(0, 'utf8')));
    if (report !== null) {
      process.stdout.write(JSON.stringify({ hookSpecificOutput: { hookEventName: 'PostToolUse', additionalContext: report } }));
    }
  } catch {
    // never block or fail the edit
  }
  process.exit(0);
}
