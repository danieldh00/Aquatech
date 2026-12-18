// Test of the host task list in deploy/apps01/pve/servertaken.sh (the fixed command on the Proxmox host): every id in
// HOST_TASK_IDS has its function, ids are unique (in run order; 013 ran before 012 historically), and the script parses. Took over the list checks of the
// old app's host-tasks test when hub/ was removed (Melding: TAK-0201).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'pve', 'servertaken.sh');
const source = fs.readFileSync(SCRIPT, 'utf8');

/**
 * Reads the ids from the HOST_TASK_IDS array of the script.
 * @returns {string[]} task ids in script order
 */
function taskIds() {
  const block = /HOST_TASK_IDS=\(([^)]*)\)/.exec(source);
  assert.ok(block, 'HOST_TASK_IDS missing in servertaken.sh');
  return block[1].split(/\s+/).filter(Boolean);
}

test('every task id has the fixed form and a unique number', () => {
  const ids = taskIds();
  assert.ok(ids.length > 0);
  for (const id of ids) assert.match(id, /^\d{3}-[a-z0-9-]+$/);
  const numbers = ids.map((id) => Number(id.slice(0, 3)));
  assert.strictEqual(new Set(numbers).size, numbers.length);
});

test('every task id has its function hosttask_<id with underscores>', () => {
  for (const id of taskIds()) {
    const name = `hosttask_${id.replace(/-/g, '_')}`;
    assert.match(source, new RegExp(`^${name}\\(\\)`, 'm'), `${name} missing`);
  }
});

test('the task that removes the old app runs servertaak 0013 for hub-prod', () => {
  assert.ok(taskIds().includes('034-oude-app-verwijderen'));
  assert.match(source, /0013-oude-app-verwijderen\.sh" hub-prod/);
});

test('the script parses', { skip: spawnSync('bash', ['-c', 'true']).status !== 0 }, () => {
  const result = spawnSync('bash', ['-n', SCRIPT], { encoding: 'utf8' });
  assert.strictEqual(result.status, 0, result.stderr);
});
