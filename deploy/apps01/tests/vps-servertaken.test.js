// Runs the test of the VPS's fixed command (deploy/vps/servertaken.sh) for changes under deploy/ as well: the bash tests
// in ops/servertaken/tests only run in CI for changes under ops/ (Melding: TAK-0335).
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const TEST = path.join(__dirname, '..', '..', '..', 'ops', 'servertaken', 'tests', 'vps-servertaken.test.sh');

test('the fixed command of the VPS passes its bash test', () => {
  const result = spawnSync('bash', [TEST], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 120000 });
  assert.strictEqual(result.status, 0, `${result.stdout}${result.stderr}`);
});
