import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { chmodSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { linterFor } from '../lint-file.mjs';
import { writeFiles } from './helpers.mjs';

const hook = join(dirname(fileURLToPath(import.meta.url)), '..', 'lint-file.mjs');

/** @param {string} dir @param {string} file */
function run(dir, file) {
  const payload = { tool_name: 'Edit', tool_input: { file_path: join(dir, file) }, cwd: dir };
  return spawnSync('node', [hook], { input: JSON.stringify(payload), encoding: 'utf8', env: { ...process.env, CLAUDE_PROJECT_DIR: dir, AQUATECH_HOOKS_OFF: '' } });
}

/** @param {string} script body of a fake linter */
function projectWithLinters(script) {
  const dir = mkdtempSync(join(tmpdir(), 'lint-file-'));
  writeFiles(dir, {
    'frontend/src/x.ts': 'export {}\n',
    'backend/app/X.php': '<?php\n',
    'frontend/node_modules/.bin/eslint': `#!/bin/sh\n${script}\n`,
    'backend/vendor/bin/pint': `#!/bin/sh\n${script}\n`,
  });
  chmodSync(join(dir, 'frontend/node_modules/.bin/eslint'), 0o755);
  chmodSync(join(dir, 'backend/vendor/bin/pint'), 0o755);
  return dir;
}

test('picks ESLint for frontend code and Pint for backend PHP', () => {
  assert.equal(linterFor('/repo/frontend/src/App.vue', '/repo')?.tool, 'eslint');
  assert.equal(linterFor('/repo/frontend/src/api/status.ts', '/repo')?.tool, 'eslint');
  assert.equal(linterFor('/repo/backend/app/Models/User.php', '/repo')?.tool, 'pint');
});

test('skips everything else, including hub/', () => {
  for (const file of ['/repo/docs/x.md', '/repo/frontend/src/assets/main.css', '/repo/backend/composer.json', '/repo/backend/vendor/x/y.php', '/repo/hub/frontend/x/app.js', '/repo/hub/backend/src/server.js', '/elsewhere/x.ts']) {
    assert.equal(linterFor(file, '/repo'), null, file);
  }
});

test('is silent and exits 0 when the tool is not installed', () => {
  const dir = mkdtempSync(join(tmpdir(), 'lint-file-'));
  writeFiles(dir, { 'frontend/src/x.ts': 'export {}\n', 'backend/app/X.php': '<?php\n' });
  for (const file of ['frontend/src/x.ts', 'backend/app/X.php']) {
    const result = run(dir, file);
    assert.deepEqual([result.status, result.stdout, result.stderr], [0, '', ''], file);
  }
});

test('reports problems as context but never blocks', () => {
  const dir = projectWithLinters('echo "regel 1: fout"; exit 1');
  for (const file of ['frontend/src/x.ts', 'backend/app/X.php']) {
    const result = run(dir, file);
    assert.equal(result.status, 0, file);
    assert.match(JSON.parse(result.stdout).hookSpecificOutput.additionalContext, /regel 1: fout/);
  }
});

test('is silent when the linter passes or cannot run', () => {
  for (const script of ['exit 0', 'echo "PHP 8.5 required" >&2; exit 255', 'exit 2']) {
    const dir = projectWithLinters(script);
    for (const file of ['frontend/src/x.ts', 'backend/app/X.php']) {
      const result = run(dir, file);
      assert.deepEqual([result.status, result.stdout], [0, ''], `${script} ${file}`);
    }
  }
  assert.equal(spawnSync('node', [hook], { input: 'geen json', encoding: 'utf8' }).status, 0);
});
