// The rules in rules/ are wired into the existing guard.mjs next to rules.mjs.
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { RULES } from '../guard.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const guard = join(here, '..', 'guard.mjs');

/** @param {object} payload @param {string} projectDir */
function run(payload, projectDir) {
  return spawnSync('node', [guard], { input: JSON.stringify({ cwd: projectDir, ...payload }), encoding: 'utf8', env: { ...process.env, CLAUDE_PROJECT_DIR: projectDir, AQUATECH_HOOKS_OFF: '' } });
}

test('every rule in rules/ is registered and has its own test file', () => {
  const ruleFiles = readdirSync(join(here, '..', 'rules')).filter((file) => file.endsWith('.mjs'));
  assert.deepEqual(RULES.map((rule) => `${rule.name}.mjs`).sort(), ruleFiles.sort());
  const tests = new Set(readdirSync(here));
  for (const file of ruleFiles) assert.ok(tests.has(file.replace('.mjs', '.test.mjs')), `missing test for ${file}`);
});

test('guard exits 2 with the rule name when a rule blocks', () => {
  const dir = mkdtempSync(join(tmpdir(), 'guard-rules-'));
  const result = run({ tool_name: 'Bash', tool_input: { command: 'ssh beheer@server uptime' } }, dir);
  assert.equal(result.status, 2);
  assert.match(result.stderr, /\[server-commands\]/);
});

test('guard stays silent when nothing blocks', () => {
  const dir = mkdtempSync(join(tmpdir(), 'guard-rules-'));
  const result = run({ tool_name: 'Bash', tool_input: { command: 'ls' } }, dir);
  assert.equal(result.status, 0);
  assert.equal(result.stderr, '');
});
