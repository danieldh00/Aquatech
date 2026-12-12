// Test helpers: build hook inputs and throwaway git repositories.
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';

/** @returns {import('../lib/input.mjs').HookInput} */
export function bash(command, cwd = process.cwd()) {
  return { toolName: 'Bash', toolInput: { command }, cwd, projectDir: cwd };
}

/** @returns {import('../lib/input.mjs').HookInput} */
export function edit(toolName, toolInput, cwd = process.cwd()) {
  return { toolName, toolInput, cwd, projectDir: cwd };
}

/** @param {string[]} args @param {string} cwd */
export function git(args, cwd) {
  return execFileSync('git', args, { cwd, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

/**
 * Creates a repo whose master (and origin/master) holds the given files, checked out on a feature branch.
 * @param {Record<string, string>} files
 */
export function makeRepo(files = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'guard-test-'));
  git(['init', '-q', '-b', 'master'], dir);
  git(['config', 'user.email', 'test@example.invalid'], dir);
  git(['config', 'user.name', 'Test'], dir);
  git(['config', 'commit.gpgsign', 'false'], dir);
  writeFiles(dir, { 'README.md': 'test\n', ...files });
  git(['add', '-A'], dir);
  git(['commit', '-qm', 'init'], dir);
  git(['update-ref', 'refs/remotes/origin/master', 'HEAD'], dir);
  git(['checkout', '-qb', 'feature'], dir);
  return dir;
}

/** @param {string} dir @param {Record<string, string>} files */
export function writeFiles(dir, files) {
  for (const [path, content] of Object.entries(files)) {
    mkdirSync(dirname(join(dir, path)), { recursive: true });
    writeFileSync(join(dir, path), content);
  }
}
