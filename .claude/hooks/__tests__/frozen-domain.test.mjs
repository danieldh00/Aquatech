import assert from 'node:assert/strict';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { check, FROZEN_FILE, frozenDomainOf, loadFrozenDomains } from '../rules/frozen-domain.mjs';
import { bash, edit, writeFiles } from './helpers.mjs';

const FROZEN = {
  domeinen: [{ naam: 'nieuws', paden: ['hub/backend/src/platform/news.js', 'hub/frontend/nieuws/'], sinds: '2026-12-12', reden: 'in omzetting' }],
};

/** @param {unknown} [content] the JSON to write, or undefined for no file */
function project(content) {
  const dir = mkdtempSync(join(tmpdir(), 'frozen-test-'));
  if (content !== undefined) writeFiles(dir, { [FROZEN_FILE]: typeof content === 'string' ? content : JSON.stringify(content) });
  return dir;
}

test('never blocks without a file, with an empty list or with broken JSON', () => {
  for (const dir of [project(), project({ domeinen: [] }), project('{ kapot'), project({ domeinen: 'x' })]) {
    assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/platform/news.js') }, dir)), null);
    assert.equal(check(bash('rm -rf hub/frontend/nieuws', dir)), null);
    assert.deepEqual(loadFrozenDomains(dir), []);
  }
});

test('blocks Edit, Write and MultiEdit on a frozen file or directory', () => {
  const dir = project(FROZEN);
  for (const tool of ['Edit', 'Write', 'MultiEdit']) {
    for (const file of ['hub/backend/src/platform/news.js', 'hub/frontend/nieuws/index.html', 'hub/frontend/nieuws/css/nieuws.css']) {
      const reason = check(edit(tool, { file_path: join(dir, file) }, dir));
      assert.match(reason ?? '', /domein "nieuws"/, `${tool} ${file}`);
      assert.match(reason ?? '', /backend\/ en frontend\//);
      assert.match(reason ?? '', /stem eerst af/);
    }
  }
  // relative path from a subdirectory
  assert.notEqual(check({ ...edit('Edit', { file_path: 'src/platform/news.js' }, join(dir, 'hub/backend')), projectDir: dir }), null);
  assert.notEqual(check({ ...bash('rm src/platform/news.js', join(dir, 'hub/backend')), projectDir: dir }), null);
});

test('allows everything outside the frozen paths', () => {
  const dir = project(FROZEN);
  for (const file of ['hub/backend/src/platform/news-routes.js', 'hub/backend/src/platform/store.js', 'hub/frontend/nieuws.js', 'backend/app/Domains/Nieuws/News.php', 'frontend/src/views/NieuwsView.vue']) {
    assert.equal(check(edit('Edit', { file_path: join(dir, file) }, dir)), null, file);
  }
  assert.equal(check(edit('Read', { file_path: join(dir, 'hub/frontend/nieuws/index.html') }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: '/elders/hub/frontend/nieuws/index.html' }, dir)), null);
});

test('blocks shell writes, allows shell reads', () => {
  const dir = project(FROZEN);
  for (const cmd of [
    'echo x >> hub/backend/src/platform/news.js',
    "sed -i 's/a/b/' hub/frontend/nieuws/nieuws.js",
    'rm hub/frontend/nieuws/index.html',
    'rm -rf hub/frontend/nieuws',
    'git mv hub/backend/src/platform/news.js hub/backend/src/platform/nieuws.js',
    'git checkout origin/master -- hub/frontend/nieuws/index.html',
    'cp /tmp/x.js hub/frontend/nieuws/releases.js',
    'echo x | tee hub/frontend/nieuws/x.js',
  ]) {
    assert.match(check(bash(cmd, dir)) ?? '', /bevroren/, cmd);
  }
  for (const cmd of [
    'cat hub/backend/src/platform/news.js',
    'sed -n 1,40p hub/backend/src/platform/news.js',
    'grep -rn nieuws hub/frontend/nieuws/',
    'cp hub/frontend/nieuws/index.html /tmp/kopie.html',
    'node --test hub/backend/test/news.test.js',
    'echo x > hub/backend/src/platform/store.js',
  ]) {
    assert.equal(check(bash(cmd, dir)), null, cmd);
  }
});

test('ignores frozen paths outside hub/', () => {
  const domains = loadFrozenDomains(project({ domeinen: [{ naam: 'x', paden: ['backend/', 'hub/frontend/x/'] }] }));
  assert.equal(frozenDomainOf('backend/app/X.php', domains), null);
  assert.equal(frozenDomainOf('hub/frontend/x/index.html', domains)?.naam, 'x');
});

test('an exception inside a frozen directory stays editable', () => {
  const dir = project({ domeinen: [{ naam: 'oude app', paden: ['hub/'], behalve: ['hub/backend/src/platform/host-tasks.js', 'hub/docs/'], sinds: '2026-12-14', reden: 'bevroren' }] });
  assert.match(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/server.js') }, dir)) ?? '', /domein "oude app"/);
  assert.match(check(bash('echo x > hub/frontend/app.js', dir)) ?? '', /domein "oude app"/);
  assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/platform/host-tasks.js') }, dir)), null);
  assert.equal(check(edit('Write', { file_path: join(dir, 'hub/docs/a.md') }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: join(dir, 'backend/app/Foo.php') }, dir)), null);
});

test('a trailing * in an exception covers a file name prefix', () => {
  const dir = project({ domeinen: [{ naam: 'oude app', paden: ['hub/'], behalve: ['hub/backend/src/webshop/storefront*'] }] });
  assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/webshop/storefront-pages.js') }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/webshop/storefront.css') }, dir)), null);
  assert.match(check(edit('Edit', { file_path: join(dir, 'hub/backend/src/webshop/mollie.js') }, dir)) ?? '', /domein "oude app"/);
});
