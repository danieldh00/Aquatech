import assert from 'node:assert/strict';
import { join } from 'node:path';
import { test } from 'node:test';
import { check } from '../rules/applied-migrations.mjs';
import { bash, edit, makeRepo } from './helpers.mjs';

const ON_MASTER = 'backend/database/migrations/0001_create_users_table.php';
const NEW = 'backend/database/migrations/0002_create_news_table.php';

test('blocks editing a migration that is on master', () => {
  const dir = makeRepo({ [ON_MASTER]: '<?php\n' });
  for (const tool of ['Edit', 'Write', 'MultiEdit']) {
    assert.notEqual(check(edit(tool, { file_path: join(dir, ON_MASTER) }, dir)), null, tool);
  }
});

test('blocks shell changes to a migration that is on master', () => {
  const dir = makeRepo({ [ON_MASTER]: '<?php\n' });
  for (const cmd of [`rm ${ON_MASTER}`, `git mv ${ON_MASTER} x.php`, `sed -i s/a/b/ ${ON_MASTER}`, `echo x >> ${ON_MASTER}`, `cp /tmp/x.php ${ON_MASTER}`]) {
    assert.notEqual(check(bash(cmd, dir)), null, cmd);
  }
  // relative to a subdirectory
  assert.notEqual(check(bash('rm database/migrations/0001_create_users_table.php', join(dir, 'backend'))), null);
});

test('allows new migrations and reading old ones', () => {
  const dir = makeRepo({ [ON_MASTER]: '<?php\n' });
  assert.equal(check(edit('Write', { file_path: join(dir, NEW) }, dir)), null);
  assert.equal(check(edit('Edit', { file_path: join(dir, NEW) }, dir)), null);
  for (const cmd of [`cat ${ON_MASTER}`, `sed -n 1,20p ${ON_MASTER}`, `cp ${ON_MASTER} /tmp/copy.php`, `echo x > ${NEW}`]) {
    assert.equal(check(bash(cmd, dir)), null, cmd);
  }
});

test('ignores migrations outside backend/database/migrations', () => {
  const other = 'hub/database/migrations/0001_x.php';
  const dir = makeRepo({ [other]: '<?php\n' });
  assert.equal(check(edit('Edit', { file_path: join(dir, other) }, dir)), null);
});
