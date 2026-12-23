// Tests of the guardrail: run with `node --test .claude/hooks/` (no database needed).
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, symlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { checkBash, checkFile } from './guard.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const edit = (oldText, newText) => [{ old: oldText, new: newText }];
const denied = (result) => result.deny.length > 0;

test('release files are forbidden', () => {
  assert.ok(denied(checkFile('CHANGELOG.md', edit('a', 'b'))));
  assert.ok(denied(checkFile('backend/resources/releases/releases.js', edit("{ text: 'x' }", "{ text: 'y' }"))));
  assert.ok(!denied(checkFile('docs/CHANGELOG-notes.md', edit('a', 'b'))));
});

test('releases.js: only adding an audience is allowed', () => {
  const old = "{ text: 'x' },";
  assert.ok(!denied(checkFile('backend/resources/releases/releases.js', edit(old, "{ text: 'x', for: ['voorraad'] },"))));
  assert.ok(denied(checkFile('backend/resources/releases/releases.js', edit("{ text: 'x', for: ['a'] },", "{ text: 'x', for: ['b'] },"))));
});

test('SQLite is blocked in the new stack and the ops scripts', () => {
  assert.ok(denied(checkFile('backend/app/Domains/X/X.php', edit('', "$pdo = new PDO('sqlite:/tmp/x.sqlite');"))));
  assert.ok(denied(checkFile('frontend/src/x.ts', edit('', "import Database from 'better-sqlite3'"))));
  assert.ok(denied(checkFile('ops/servertaken/9999-x.sh', edit('', 'sqlite3 /tmp/x.db'))));
  assert.ok(!denied(checkFile('docs/x.md', edit('', 'no sqlite3 here'))));
});

test('existing violations do not block (only new lines count)', () => {
  const old = 'sqlite3 /tmp/x.db';
  assert.ok(!denied(checkFile('ops/servertaken/9999-x.sh', edit(old, `${old}\n# note`))));
});

test('skipping or isolating a test is blocked', () => {
  assert.ok(denied(checkFile('frontend/src/views/__tests__/X.spec.ts', edit('', "it.skip('a', () => {})"))));
  assert.ok(denied(checkFile('deploy/apps01/tests/x.test.js', edit('', "test.only('a', () => {})"))));
  assert.ok(!denied(checkFile('frontend/src/views/__tests__/X.spec.ts', edit('', "it('a', () => {})"))));
});

test('secrets and model names', () => {
  assert.ok(denied(checkFile('docs/x.md', edit('', 'sk-ant-api03-abcdefghijklmnopqrstuvwxyz'))));
  assert.ok(denied(checkFile('docs/x.md', edit('', 'gebruik claude-' + 'son' + 'net-5-5'))));
  assert.ok(!denied(checkFile('docs/x.md', edit('', 'gewone tekst'))));
});

test('CSV gives a warning, not a block', () => {
  const result = checkFile('backend/app/Domains/Sales/X.php', edit('', "return response($body, 200, ['Content-Type' => 'text/csv']);"));
  assert.equal(result.deny.length, 0);
  assert.equal(result.warn.length, 1);
});

test('workflow and guardrails ask for confirmation; master blocks editing', () => {
  assert.equal(checkFile('.github/workflows/claude-review.yml', edit('a', 'b')).ask.length, 1);
  assert.equal(checkFile('.claude/hooks/guard.mjs', edit('a', 'b')).ask.length, 1);
  assert.ok(denied(checkFile('docs/x.md', edit('a', 'b'), true)));
});

test('Bash: admin-merge, pkill, raw-URL, develop, force-push, master', () => {
  assert.ok(denied(checkBash('gh pr merge 12 --squash --admin')));
  assert.ok(!denied(checkBash('gh pr merge 12 --squash --auto')));
  assert.ok(denied(checkBash('pkill -f node')));
  assert.ok(!denied(checkBash('kill $(lsof -ti tcp:3300)')));
  assert.ok(denied(checkBash('curl https://raw.githubusercontent.com/danieldh00/Aquatech/master/a.sh')));
  assert.ok(!denied(checkBash(`curl https://raw.githubusercontent.com/danieldh00/Aquatech/${'a'.repeat(40)}/a.sh`)));
  for (const push of ['develop', 'HEAD:develop', 'HEAD:refs/heads/develop', '+develop', ':develop', '"develop"', "'HEAD:develop'"]) assert.ok(denied(checkBash(`git push origin ${push}`)), push);
  assert.ok(denied(checkBash('git -C /x push origin develop')));
  for (const push of ['git push', 'git push -u origin HEAD', 'git merge x && git push origin']) assert.ok(denied(checkBash(push, { branch: 'develop' })), push);
  assert.ok(!denied(checkBash('git push -u origin claude/x', { branch: 'develop' })));
  // Normal work on develop, the base of every pull request (ADR 0167).
  for (const work of ['git merge origin/develop', 'git checkout -b claude/x origin/develop', 'git switch develop', 'git push origin claude/develop-x', 'git push origin claude/x\ngit checkout develop', 'git commit -m "Hook refuses a push to develop"']) assert.ok(!denied(checkBash(work)), work);
  assert.ok(denied(checkBash('git push --force origin claude/x')));
  assert.ok(!denied(checkBash('git push --force-with-lease -u origin claude/x')));
  assert.ok(denied(checkBash('git push origin HEAD:master')));
  assert.ok(denied(checkBash('git commit -m x', { branch: 'master' })));
  assert.ok(!denied(checkBash('git commit -m x', { branch: 'claude/x' })));
  assert.ok(denied(checkBash("sed -i 's/a/b/' CHANGELOG.md")));
  assert.ok(!denied(checkBash('cat CHANGELOG.md | head')));
  assert.ok(denied(checkBash('gh api -X PUT repos/o/r/branches/master/protection')));
});

test('Bash: redirect to release files, a copy of them and push followed by checkout', () => {
  assert.ok(denied(checkBash('echo x > CHANGELOG.md')));
  assert.ok(denied(checkBash('echo x >> ./CHANGELOG.md')));
  assert.ok(denied(checkBash('cp /tmp/a backend/resources/releases/releases.js')));
  assert.ok(!denied(checkBash('cp CHANGELOG.md /tmp/a')));
  assert.ok(!denied(checkBash('echo x > docs/MY-CHANGELOG.md')));
  assert.ok(!denied(checkBash('git push -u origin claude/x && git checkout master', { branch: 'claude/x' })));
  assert.ok(denied(checkBash('echo hoi; git push origin master', { branch: 'claude/x' })));
});

test('Bash: a Co-Authored-By line with a model name is allowed, the rest not', () => {
  const trailer = 'Co-Authored-By: Claude Son' + 'net 5.5 <noreply@anthropic.com>';
  assert.ok(!denied(checkBash(`git commit -m "fix\n\n${trailer}"`, { branch: 'claude/x' })));
  assert.ok(denied(checkBash('git commit -m "gemaakt met claude-' + 'opus-5-5"', { branch: 'claude/x' })));
});

test('Bash: Co-Authored-By on the same line as git commit is allowed', () => {
  const trailer = 'Co-Authored-By: Claude Hai' + 'ku 5.5 <noreply@anthropic.com>';
  assert.ok(!denied(checkBash(`git commit -m "Fix" -m "${trailer}"`, { branch: 'claude/x' })));
});

test('the hook also runs via a symlink to the project (no fail-open)', () => {
  const directory = mkdtempSync(join(tmpdir(), 'hook-'));
  const link = join(directory, 'project');
  symlinkSync(root, link, 'dir');
  const call = JSON.stringify({ tool_name: 'Edit', tool_input: { file_path: join(link, 'CHANGELOG.md'), old_string: 'a', new_string: 'b' } });
  const run = spawnSync('node', [join(link, '.claude/hooks/guard.mjs')], { input: call, env: { ...process.env, CLAUDE_PROJECT_DIR: link, AQUATECH_HOOKS_OFF: '' }, encoding: 'utf8' });
  assert.equal(run.status, 2, run.stderr);
});

test('the hook also blocks when only the file path runs via a symlink (reverse direction)', () => {
  const directory = mkdtempSync(join(tmpdir(), 'hook-'));
  const link = join(directory, 'project');
  symlinkSync(root, link, 'dir');
  const call = JSON.stringify({ tool_name: 'Write', tool_input: { file_path: join(link, 'CHANGELOG.md'), content: 'x' } });
  const run = spawnSync('node', [join(root, '.claude/hooks/guard.mjs')], { input: call, env: { ...process.env, CLAUDE_PROJECT_DIR: root, AQUATECH_HOOKS_OFF: '' }, encoding: 'utf8' });
  assert.equal(run.status, 2, run.stderr);
  const fresh = JSON.stringify({ tool_name: 'Write', tool_input: { file_path: join(link, 'backend/app/DoesNotExistYet/A.php'), content: "<?php $db = 'better-sqlite3';" } });
  const nieuweRun = spawnSync('node', [join(root, '.claude/hooks/guard.mjs')], { input: fresh, env: { ...process.env, CLAUDE_PROJECT_DIR: root, AQUATECH_HOOKS_OFF: '' }, encoding: 'utf8' });
  assert.equal(nieuweRun.status, 2, nieuweRun.stderr);
});

test('Bash: warning without a changes fragment', () => {
  const result = checkBash('git push -u origin claude/x', { branch: 'claude/x', appChangedWithoutFragment: true });
  assert.equal(result.warn.length, 1);
});

test('a new dependency gives a warning (not a block)', () => {
  const result = checkFile('frontend/package.json', edit('"a": 1', '"a": 1,\n    "left-pad": "^1.3.0"'));
  assert.equal(result.warn.length, 1);
  assert.ok(!denied(result));
  assert.equal(checkFile('backend/composer.json', edit('"a": 1', '"a": 1,\n    "vendor/package": "^2.0"')).warn.length, 1);
  assert.equal(checkFile('frontend/package.json', edit('"a": 1', '"a": 2')).warn.length, 0);
  assert.equal(checkFile('frontend/package.json', edit('"a": 1', '"a": 1,\n    "scripts": {}')).warn.length, 0);
});
