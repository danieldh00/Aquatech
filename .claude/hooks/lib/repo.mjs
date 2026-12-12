// Git helpers shared by the guard rules and the pre-push hook.
import { execFileSync } from 'node:child_process';
import { isAbsolute, relative, resolve } from 'node:path';

/**
 * Runs git and returns trimmed stdout, or null when git fails.
 * @param {string[]} args
 * @param {string} cwd
 */
export function git(args, cwd) {
  try {
    return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
  } catch {
    return null;
  }
}

/**
 * Path relative to the repository root, with forward slashes. Null when outside the repo.
 * @param {string} path
 * @param {string} cwd
 */
export function repoRelative(path, cwd) {
  const root = git(['rev-parse', '--show-toplevel'], cwd);
  if (root === null) return null;
  const absolute = isAbsolute(path) ? path : resolve(cwd, path);
  const rel = relative(root, absolute).split('\\').join('/');
  return rel.startsWith('..') ? null : rel;
}

/**
 * Whether a path exists on the default branch (origin/master, falling back to master).
 * @param {string} relPath
 * @param {string} cwd
 */
export function existsOnMaster(relPath, cwd) {
  for (const ref of ['origin/master', 'master']) {
    if (git(['cat-file', '-e', `${ref}:${relPath}`], cwd) !== null) return true;
  }
  return false;
}
