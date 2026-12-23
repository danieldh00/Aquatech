#!/usr/bin/env node
// git pre-push hook:
//  - refuses pushes to master (everything goes through a PR)
//  - runs the quick lint for the changed files of the new stack when the tools are installed:
//    ESLint for frontend/, Pint (--test) and PHPStan for backend/. Only changed files (PHPStan: the whole project), never the test suite.
//    These are the checks that failed CI most often (style and type errors the author never ran locally).
// A linter that is missing, crashes or times out never stops the push; only real lint findings do.
// git passes "<local ref> <local sha> <remote ref> <remote sha>" lines on stdin.
import { execFileSync, spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const ZERO = /^0+$/;
const LINT_TIMEOUT_MS = 60_000;
const PHPSTAN_TIMEOUT_MS = 180_000;

/**
 * @typedef {{ name: string, dir: string, bin: string, args: string[], matches: (path: string) => boolean, timeoutMs?: number, wholeProject?: boolean }} Linter
 */

/** @type {Linter[]} */
export const LINTERS = [
  {
    name: 'eslint',
    dir: 'frontend',
    bin: 'node_modules/.bin/eslint',
    args: ['--max-warnings=0', '--no-warn-ignored'],
    matches: (path) => /^frontend\/.+\.(?:ts|tsx|vue|js|mjs|cjs)$/.test(path),
  },
  {
    name: 'pint',
    dir: 'backend',
    bin: 'vendor/bin/pint',
    args: ['--test'],
    matches: (path) => /^backend\/(?!vendor\/).+\.php$/.test(path),
  },
  {
    name: 'phpstan',
    dir: 'backend',
    bin: 'vendor/bin/phpstan',
    args: ['analyse', '--no-progress', '--memory-limit=2G'],
    matches: (path) => /^backend\/(?:app|routes|database)\/.+\.php$/.test(path),
    timeoutMs: PHPSTAN_TIMEOUT_MS,
    // As in CI. On loose files it reports members that only an unchanged trait uses as unused.
    wholeProject: true,
  },
];

/** @param {string[]} args @param {string} cwd */
function git(args, cwd) {
  return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
}

/**
 * The commit to compare against: where this push diverges from master.
 * @param {string} sha @param {string} cwd
 */
function baseFor(sha, cwd) {
  for (const ref of ['origin/master', 'master']) {
    try {
      return git(['merge-base', sha, ref], cwd);
    } catch {
      // try the next ref
    }
  }
  return null;
}

/**
 * Runs one linter on the changed files it covers.
 * @param {Linter} linter @param {string[]} changed repo-relative paths @param {string} cwd repo root
 * @returns {string | null} the findings, or null when clean, not installed or not runnable
 */
export function runLinter(linter, changed, cwd) {
  const dir = join(cwd, linter.dir);
  const bin = join(dir, linter.bin);
  const files = changed.filter((path) => linter.matches(path) && existsSync(join(cwd, path)));
  if (files.length === 0 || !existsSync(bin)) return null;
  const relative = linter.wholeProject === true ? [] : files.map((path) => path.slice(linter.dir.length + 1));
  const result = spawnSync(bin, [...linter.args, ...relative], { cwd: dir, encoding: 'utf8', timeout: linter.timeoutMs ?? LINT_TIMEOUT_MS });
  if (result.status === 1) return `${linter.name} meldt problemen:\n${result.stdout}${result.stderr}`.trim();
  if (result.status !== 0) process.stderr.write(`pre-push: ${linter.name} kon niet draaien en is overgeslagen.\n`);
  return null;
}

/**
 * @param {string} stdin
 * @param {string} cwd
 * @returns {string[]} reasons to refuse; empty means the push may go ahead
 */
export function checkPush(stdin, cwd) {
  const problems = [];
  /** @type {Set<string>} */
  const changed = new Set();
  for (const line of stdin.split('\n')) {
    const [localRef, localSha, remoteRef] = line.trim().split(/\s+/);
    if (localRef === undefined || localSha === undefined || remoteRef === undefined) continue;
    if (/^refs\/heads\/(?:master|main)$/.test(remoteRef)) {
      problems.push(`Pushen naar ${remoteRef} is niet toegestaan. Push een eigen branch en open een PR.`);
      continue;
    }
    if (ZERO.test(localSha) || localSha !== currentHead(cwd)) continue; // deletion, or a ref whose files are not checked out
    const base = baseFor(localSha, cwd);
    if (base === null) continue; // unrelated history: nothing sensible to compare
    for (const path of git(['diff', '--name-only', '--diff-filter=d', `${base}..${localSha}`], cwd).split('\n')) {
      if (path !== '') changed.add(path);
    }
  }
  for (const linter of LINTERS) {
    const findings = runLinter(linter, [...changed], cwd);
    if (findings !== null) problems.push(findings);
  }
  return problems;
}

/** @param {string} cwd */
function currentHead(cwd) {
  try {
    return git(['rev-parse', 'HEAD'], cwd);
  } catch {
    return '';
  }
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const problems = checkPush(readFileSync(0, 'utf8'), git(['rev-parse', '--show-toplevel'], process.cwd()));
  if (problems.length > 0) {
    process.stderr.write(`pre-push geweigerd:\n- ${problems.join('\n- ')}\n`);
    process.exit(1);
  }
}
