import assert from 'node:assert/strict';
import { chmodSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';
import { checkPush } from '../../../.githooks/pre-push.mjs';
import { git, makeRepo, writeFiles } from './helpers.mjs';

const ZERO = '0'.repeat(40);

/** @param {string} dir @param {Record<string, string>} files */
function commit(dir, files) {
  writeFiles(dir, files);
  git(['add', '-A'], dir);
  git(['commit', '-qm', 'change'], dir);
  return git(['rev-parse', 'HEAD'], dir);
}

/** @param {string} dir @param {string} path @param {string} script */
function fakeTool(dir, path, script) {
  writeFiles(dir, { [path]: `#!/bin/sh\n${script}\n` });
  chmodSync(join(dir, path), 0o755);
}

/** @param {string} sha */
const featurePush = (sha) => `refs/heads/feature ${sha} refs/heads/feature ${ZERO}\n`;

test('refuses pushes to master', () => {
  const dir = makeRepo();
  const sha = git(['rev-parse', 'HEAD'], dir);
  const problems = checkPush(`refs/heads/master ${sha} refs/heads/master ${ZERO}\n`, dir);
  assert.equal(problems.length, 1);
  assert.match(problems[0] ?? '', /niet toegestaan/);
});

test('accepts a feature push when no linter is installed', () => {
  const dir = makeRepo();
  const sha = commit(dir, { 'frontend/src/x.ts': 'export {}\n', 'backend/app/X.php': '<?php\n' });
  assert.deepEqual(checkPush(featurePush(sha), dir), []);
});

test('refuses when a linter reports findings on changed files', () => {
  const dir = makeRepo({ '.gitignore': 'node_modules\nvendor\n' });
  const sha = commit(dir, { 'frontend/src/x.ts': 'export {}\n', 'backend/app/X.php': '<?php\n' });
  fakeTool(dir, 'frontend/node_modules/.bin/eslint', 'echo "eslint zag: $*"; exit 1');
  fakeTool(dir, 'backend/vendor/bin/pint', 'echo "pint zag: $*"; exit 1');
  const problems = checkPush(featurePush(sha), dir);
  assert.equal(problems.length, 2);
  assert.match(problems[0] ?? '', /eslint zag: .*src\/x\.ts/);
  assert.match(problems[1] ?? '', /pint zag: --test app\/X\.php/);
});

test('runs phpstan on the whole project when app code changed and refuses on findings', () => {
  const dir = makeRepo({ '.gitignore': 'node_modules\nvendor\n' });
  fakeTool(dir, 'backend/vendor/bin/phpstan', 'echo "phpstan zag: $*"; exit 1');
  const sha = commit(dir, { 'backend/app/Y.php': '<?php\n' });
  const problems = checkPush(featurePush(sha), dir);
  assert.equal(problems.length, 1);
  assert.match(problems[0] ?? '', /phpstan zag: analyse --no-progress --memory-limit=2G$/);
});

test('only lints the directories that changed, and passes when the linters pass', () => {
  const dir = makeRepo({ '.gitignore': 'node_modules\nvendor\n' });
  fakeTool(dir, 'frontend/node_modules/.bin/eslint', 'exit 0');
  fakeTool(dir, 'backend/vendor/bin/pint', 'exit 1');
  const sha = commit(dir, { 'frontend/src/x.ts': 'export {}\n', 'docs/x.md': 'x\n' });
  assert.deepEqual(checkPush(featurePush(sha), dir), []);
});

test('a linter that cannot run does not stop the push', () => {
  const dir = makeRepo({ '.gitignore': 'node_modules\nvendor\n' });
  fakeTool(dir, 'backend/vendor/bin/pint', 'exit 255');
  const sha = commit(dir, { 'backend/app/X.php': '<?php\n' });
  assert.deepEqual(checkPush(featurePush(sha), dir), []);
});

test('skips branch deletions', () => {
  const dir = makeRepo();
  assert.deepEqual(checkPush(`(delete) ${ZERO} refs/heads/feature ${ZERO}\n`, dir), []);
});
