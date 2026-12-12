import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { writeFiles } from './helpers.mjs';

const script = join(dirname(fileURLToPath(import.meta.url)), '..', 'session-start-nieuw.sh');

/** @param {string} dir @param {Record<string, string>} env */
function run(dir, env = {}) {
  return spawnSync('bash', [script], { encoding: 'utf8', env: { ...process.env, CLAUDE_PROJECT_DIR: dir, GITHUB_ACTIONS: '', AQUATECH_HOOKS_OFF: '', ...env } });
}

test('is silent and exits 0 in CI and without the new stack', () => {
  const empty = mkdtempSync(join(tmpdir(), 'session-start-'));
  assert.deepEqual([run(empty).status, run(empty).stdout], [0, '']);
  const project = mkdtempSync(join(tmpdir(), 'session-start-'));
  writeFiles(project, { 'backend/composer.json': '{ "require": { "php": "^99.0" } }\n' });
  const inCi = run(project, { GITHUB_ACTIONS: 'true' });
  assert.deepEqual([inCi.status, inCi.stdout], [0, '']);
});

test('never fails and reports an older local PHP in one line', () => {
  const project = mkdtempSync(join(tmpdir(), 'session-start-'));
  writeFiles(project, { 'backend/composer.json': '{ "require": { "php": "^99.0" } }\n' });
  const result = run(project);
  assert.equal(result.status, 0);
  const phpLines = result.stdout.split('\n').filter((line) => /PHP (?:\d|ontbreekt)/.test(line) && /99\.0/.test(line));
  assert.equal(phpLines.length, 1, result.stdout);
});
