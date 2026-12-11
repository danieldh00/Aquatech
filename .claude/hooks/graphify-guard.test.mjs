// Tests voor de Graphify-nudge: draaien met `node --test .claude/hooks/` (geen graph of netwerk nodig).
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const script = join(root, '.claude/hooks/graphify-guard.sh');
const settings = JSON.parse(readFileSync(join(root, '.claude/settings.json'), 'utf8'));
const call = JSON.stringify({ tool_name: 'Grep', tool_input: { pattern: 'createApp' } });

/** Draait de nudge in een projectmap met een nepgraphify op het pad en geeft het resultaat terug. */
function run(directory, withGraph, extraEnv = {}) {
  const bin = join(directory, 'bin');
  mkdirSync(bin, { recursive: true });
  writeFileSync(join(bin, 'graphify'), '#!/usr/bin/env bash\necho \'{"hookSpecificOutput":{"additionalContext":"nudge"}}\'\nexit 3\n', { mode: 0o755 });
  if (withGraph) {
    mkdirSync(join(directory, 'graphify-out'), { recursive: true });
    writeFileSync(join(directory, 'graphify-out/graph.json'), '{}');
  }
  return spawnSync('bash', [script, 'search'], {
    input: call,
    encoding: 'utf8',
    env: { ...process.env, CLAUDE_PROJECT_DIR: directory, GITHUB_ACTIONS: '', PATH: `${bin}:${process.env.PATH}`, ...extraEnv },
  });
}

test('met graph: geeft de hint door en eindigt altijd met exitcode 0', () => {
  const result = run(mkdtempSync(join(tmpdir(), 'gg-')), true);
  assert.equal(result.status, 0);
  assert.match(result.stdout, /additionalContext/);
});

test('zonder graph of in CI: stil en exitcode 0', () => {
  assert.equal(run(mkdtempSync(join(tmpdir(), 'gg-')), false).stdout, '');
  const inCi = run(mkdtempSync(join(tmpdir(), 'gg-')), true, { GITHUB_ACTIONS: 'true' });
  assert.equal(inCi.status, 0);
  assert.equal(inCi.stdout, '');
});

test('settings: nudge naast guard.mjs, nooit in plaats van', () => {
  const pre = settings.hooks.PreToolUse;
  const commands = (matcher) => pre.filter((entry) => entry.matcher === matcher).flatMap((entry) => entry.hooks.map((hook) => hook.command));
  assert.ok(commands('Edit|Write|MultiEdit|Bash').some((command) => command.includes('guard.mjs')));
  assert.ok(commands('Bash|Grep').some((command) => command.includes('graphify-guard.sh') && command.endsWith('search')));
  assert.ok(commands('Read|Glob').some((command) => command.includes('graphify-guard.sh') && command.endsWith('read')));
});
