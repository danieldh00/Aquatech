import assert from 'node:assert/strict';
import { join } from 'node:path';
import { test } from 'node:test';
import { check } from '../rules/version-files-new-stack.mjs';
import { bash, edit, makeRepo } from './helpers.mjs';

const PACKAGE = '{\n  "name": "x",\n  "version": "0.0.0",\n  "dependencies": { "vue": "^3.5.0" }\n}\n';

test('blocks editing VERSION and CHANGELOG.md of the new stack', () => {
  const dir = makeRepo();
  for (const tool of ['Edit', 'Write', 'MultiEdit']) {
    for (const file of ['VERSION', 'CHANGELOG.md', 'backend/VERSION', 'frontend/CHANGELOG.md']) {
      assert.notEqual(check(edit(tool, { file_path: join(dir, file) }, dir)), null, `${tool} ${file}`);
    }
  }
});

test('blocks a manual version bump in the manifests, allows other edits', () => {
  const dir = makeRepo({ 'frontend/package.json': PACKAGE, 'backend/composer.json': PACKAGE });
  for (const file of ['frontend/package.json', 'backend/composer.json']) {
    const path = join(dir, file);
    assert.notEqual(check(edit('Edit', { file_path: path, old_string: '"version": "0.0.0"', new_string: '"version": "0.1.0"' }, dir)), null, file);
    assert.notEqual(check(edit('Write', { file_path: path, content: PACKAGE.replace('0.0.0', '1.0.0') }, dir)), null, file);
    assert.notEqual(check(edit('MultiEdit', { file_path: path, edits: [{ old_string: '"version": "0.0.0"', new_string: '"version": "2.0.0"' }] }, dir)), null, file);
    assert.equal(check(edit('Edit', { file_path: path, old_string: '"vue": "^3.5.0"', new_string: '"vue": "^3.6.0"' }, dir)), null, file);
    assert.equal(check(edit('Write', { file_path: path, content: PACKAGE.replace('3.5.0', '3.6.0') }, dir)), null, file);
  }
  assert.equal(check(edit('Write', { file_path: join(dir, 'frontend/nieuw/package.json'), content: PACKAGE }, dir)), null);
});

test('leaves the version files of hub/ to the existing rules', () => {
  const dir = makeRepo({ 'hub/backend/package.json': PACKAGE });
  assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/CHANGELOG.md') }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/backend/package.json'), old_string: '"version": "0.0.0"', new_string: '"version": "0.1.0"' }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: join(dir, 'docs/CHANGELOG.md') }, dir)), null);
});

test('blocks shell writes to the generated files', () => {
  const dir = makeRepo();
  for (const cmd of ['echo 0.2.0 > VERSION', 'printf x >> backend/CHANGELOG.md', "sed -i 's/0.1/0.2/' VERSION", 'rm CHANGELOG.md', 'git rm frontend/VERSION', 'echo x | tee CHANGELOG.md', 'npm version patch']) {
    assert.notEqual(check(bash(cmd, dir)), null, cmd);
  }
});

test('blocks manual tags and releases', () => {
  const dir = makeRepo();
  for (const cmd of ['git tag v1.2.3', 'git tag -a v1.2.3 -m release', 'git tag -d v1.2.3', 'git push origin v1.2.3', 'git push --tags', 'git push origin refs/tags/v1.0.0', 'gh release create v1.2.3']) {
    assert.notEqual(check(bash(cmd, dir)), null, cmd);
  }
});

test('allows listing, reading and other files', () => {
  const dir = makeRepo();
  for (const cmd of ['git tag', 'git tag -l "v*"', 'git tag --sort=-v:refname', 'gh release list', 'git push -u origin feature', 'cat VERSION', 'git diff CHANGELOG.md', 'echo x > changes/mijn-wijziging.md', 'npm run lint']) {
    assert.equal(check(bash(cmd, dir)), null, cmd);
  }
  assert.equal(check(edit('Write', { file_path: join(dir, 'changes', 'x.md'), content: 'x' }, dir)), null);
  assert.equal(check(edit('Read', { file_path: join(dir, 'VERSION') }, dir)), null);
});
