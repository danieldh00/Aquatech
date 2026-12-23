// Test of the host task list in deploy/apps01/pve/servertaken.sh (the fixed command on the Proxmox host): every id in
// HOST_TASK_IDS has its function, ids are unique (in run order; 013 ran before 012 historically), and the script parses. Took over the list checks of the
// old app's host-tasks test when hub/ was removed (Melding: TAK-0201).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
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

test('task 035 drops the old schema via servertaak 0014 after fresh WAL scripts, then proves PITR', () => {
  assert.ok(taskIds().includes('035-oud-schema-verwijderen'));
  const body = /^hosttask_035_oud_schema_verwijderen\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  const order = ['0001-stack-aanmaken.sh" hub-prod', 'hosttask_024_wal_archivering_inrichten', '0014-oud-schema-verwijderen.sh" hub-prod', 'pitr-restore.sh" test'].map((needle) => body.indexOf(needle));
  assert.ok(order.every((position) => position >= 0), `a step is missing: ${order}`);
  assert.deepStrictEqual([...order].sort((left, right) => left - right), order, 'order: 0001, WAL scripts, drop, PITR proof');
});

test('nothing in the script targets the removed old app (Melding: TAK-0204)', () => {
  for (const pattern of [/update\.sh/, /:3300/, /docker (inspect|exec|logs)[^\n]* aquatech( |$)/m, /node (src|-e)/, /aquatech\.schema_version/, /backup\.js/, /compose (restart|up -d) aquatech/]) {
    assert.doesNotMatch(source.replace(/^#.*$/gm, ''), pattern, `old app reference: ${pattern}`);
  }
});

test('every deploy/apps01 file the script fetches exists in the repository', () => {
  const root = path.join(__dirname, '..', '..', '..');
  for (const [, file] of source.matchAll(/fetch_task_file "[^"]+" "?(deploy\/apps01\/[\w./$-]+?)"?(?:\s|$)/g)) {
    if (file.includes('$')) continue;
    assert.ok(fs.existsSync(path.join(root, file)), `${file} missing`);
  }
  for (const name of ['wal-setup.sh', 'wal-backup.sh', 'pitr-restore.sh', 'grow-disk.sh', 'remove-staging.sh']) {
    assert.ok(source.includes(name), `${name} not used any more?`);
  }
});

/**
 * Runs the server part of servertaken.sh with fake docker and systemctl on PATH.
 * @param {string} action Remote action (status, migraties-check, ...).
 * @param {{ pending?: number, health?: string }} [options] Pending migrations and the health of the containers.
 * @returns {{ status: number, output: string }} Exit code and output.
 */
function runRemote(action, { pending = 0, health = 'healthy' } = {}) {
  const os = require('node:os');
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-servertaken-'));
  const appDir = path.join(root, 'app');
  const hubRoot = path.join(root, 'hub');
  const bin = path.join(root, 'bin');
  for (const dir of [bin, path.join(appDir, 'backups', 'postgres'), path.join(appDir, 'backups', 'basebackup'), path.join(appDir, 'update', 'status'), path.join(hubRoot, 'hub-prod', 'update', 'status'), path.join(hubRoot, 'hub-prod', 'repo', 'ops', 'servertaken')]) fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(appDir, 'backups', 'postgres', 'hub-20261219-023000.dump.enc'), 'x');
  fs.writeFileSync(path.join(appDir, 'backups', 'basebackup', 'base-20261219-031500.tar.gz.enc'), 'x');
  fs.writeFileSync(path.join(appDir, 'update', 'status', 'pitr-test.json'), '{"state":"geslaagd","finishedAt":"2026-12-19T03:30:00Z"}\n');
  fs.writeFileSync(path.join(hubRoot, 'hub-prod', '.env'), 'DB_MODE=bestaand\n');
  fs.writeFileSync(path.join(hubRoot, 'hub-prod', 'repo', 'ops', 'servertaken', '0002-stack-bijwerken.sh'), '#!/usr/bin/env bash\nexit 0\n');
  fs.writeFileSync(path.join(hubRoot, 'hub-prod', 'update', 'status', 'status.json'), '{"current":"abc1234","available":"abc1234","checkedAt":"2026-12-19T07:00:00Z"}\n');
  const ran = Array.from({ length: 3 }, (_, index) => `  0${index}_migration ......... [1] Ran`).join('\n');
  const waiting = Array.from({ length: pending }, (_, index) => `  9${index}_migration ......... Pending`).join('\n');
  fs.writeFileSync(path.join(root, 'migrate-status.txt'), `${ran}\n${waiting}\n`);
  fs.writeFileSync(path.join(bin, 'docker'), `#!/usr/bin/env bash
case "$1" in
  ps) for s in web hub-edge app queue scheduler ssr; do [[ "$*" == *"service=$s"* ]] && echo "cid-$s"; done; exit 0 ;;
  inspect) if [[ "$*" == *Health* ]]; then echo ${health}; elif [[ "$*" == *RestartCount* ]]; then echo 0; else echo running; fi; exit 0 ;;
  exec)
    [[ "$*" == *wget* ]] && { echo '{"status":"ok"}'; exit 0; }
    [[ "$*" == *health:version* ]] && { echo '1.98.4'; exit 0; }
    [[ "$*" == *migrate:status* ]] && { cat "${path.join(root, 'migrate-status.txt')}"; exit 0; }
    exit 0 ;;
esac
exit 0
`, { mode: 0o755 });
  fs.writeFileSync(path.join(bin, 'systemctl'), '#!/usr/bin/env bash\nexit 0\n', { mode: 0o755 });
  const result = spawnSync('bash', [SCRIPT, action], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, SERVERTAKEN_REMOTE: '1', APP_DIR: appDir, HUB_ROOT: hubRoot }, encoding: 'utf8', timeout: 60000 });
  return { status: result.status, output: `${result.stdout}${result.stderr}` };
}

test('status reads the new stack: containers by compose label, version via web, migrations via app', () => {
  const healthy = runRemote('status');
  assert.match(healthy.output, /hub-prod\/web draait \(healthy\)/);
  assert.match(healthy.output, /app antwoordt \(versie 1\.98\.4\)/);
  assert.match(healthy.output, /geen openstaande migraties/);
  assert.match(healthy.output, /laatste PITR-proef geslaagd/);
  assert.doesNotMatch(healthy.output, /\[FOUT\]/, healthy.output);
  const sick = runRemote('status', { health: 'unhealthy' });
  assert.strictEqual(sick.status, 1);
  assert.match(sick.output, /AANDACHT NODIG/);
});

test('migraties-check: 0 when nothing is pending, 10 with pending migrations', () => {
  assert.strictEqual(runRemote('migraties-check').status, 0);
  const pending = runRemote('migraties-check', { pending: 2 });
  assert.strictEqual(pending.status, 10, pending.output);
  assert.match(pending.output, /2 migratie\(s\) open/);
});

test('task 037 only puts the servertaken on the fixed commit (new disk bound) and restarts nothing', () => {
  assert.ok(taskIds().includes('037-schijfgrens-8gb'));
  const body = /^hosttask_037_schijfgrens_8gb\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /0001-stack-aanmaken\.sh" hub-prod "\$TASKS_REF"/);
  assert.doesNotMatch(body, /0002-stack-bijwerken/);
});

test('task 038 puts the servertaken on the fixed commit and runs the restore test once (Melding: TAK-0315)', () => {
  assert.ok(taskIds().includes('038-hersteltest-zonder-oude-app'));
  const body = /^hosttask_038_hersteltest_zonder_oude_app\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /0001-stack-aanmaken\.sh" hub-prod "\$TASKS_REF"/);
  assert.match(body, /0007-hersteltest-back-up\.sh" hub-prod --installeren/);
  assert.doesNotMatch(body, /0002-stack-bijwerken/);
});

test('task 039 only puts the servertaken on the fixed commit (Melding: TAK-0329, TAK-0330)', () => {
  assert.ok(taskIds().includes('039-servertaken-audit-herstel'));
  const body = /^hosttask_039_servertaken_audit_herstel\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /0001-stack-aanmaken\.sh" hub-prod "\$TASKS_REF"/);
  assert.doesNotMatch(body, /0002-stack-bijwerken/);
});

test('task 040 only puts the servertaken on the fixed commit; switching to develop is its own action (ADR 0167)', () => {
  assert.ok(taskIds().includes('040-servertaken-ontwikkelomgeving'));
  const body = /^hosttask_040_servertaken_ontwikkelomgeving\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /hosttask_039_servertaken_audit_herstel/);
  assert.doesNotMatch(body, /0023-ontwikkelomgeving|0002-stack-bijwerken/);
  assert.match(source, /ontwikkelomgeving\) *\n *case "\$\{ARGS\[1\]:-\}" in/);
  assert.match(source, /two_step ontwikkelomgeving "\$question" "\$\{ARGS\[1\]\}"/);
});

test('task 041 only puts the servertaken on the fixed commit (Melding: TAK-0336)', () => {
  assert.ok(taskIds().includes('041-servertaken-zelfde-commit'));
  const body = /^hosttask_041_servertaken_zelfde_commit\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /^\s*hosttask_039_servertaken_audit_herstel\s*$/);
});

test('ontwikkelomgeving-check works on a stack .env without IMAGE_CHANNEL and TESTDATA', () => {
  const os = require('node:os');
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'servertaken-'));
  const tasks = path.join(root, 'hub', 'hub-prod', 'repo', 'ops', 'servertaken');
  fs.mkdirSync(tasks, { recursive: true });
  fs.writeFileSync(path.join(root, 'hub', 'hub-prod', '.env'), 'DB_MODE=bestaand\n');
  for (const name of ['0002-stack-bijwerken.sh', '0023-ontwikkelomgeving.sh']) fs.writeFileSync(path.join(tasks, name), '');
  const bin = path.join(root, 'bin');
  fs.mkdirSync(bin);
  fs.writeFileSync(path.join(bin, 'docker'), '#!/bin/sh\nexit 0\n', { mode: 0o755 });
  const run = spawnSync('bash', [SCRIPT, 'ontwikkelomgeving-check', 'aan'], {
    encoding: 'utf8',
    env: { ...process.env, SERVERTAKEN_REMOTE: '1', APP_DIR: root, HUB_ROOT: path.join(root, 'hub'), PATH: `${bin}:${process.env.PATH}` },
  });
  fs.rmSync(root, { recursive: true, force: true });
  assert.strictEqual(run.status, 10, run.stderr);
  assert.match(run.stdout, /Nu: kanaal master, testdata uit\./);
});

test('ontwikkelomgeving-run passes only options that servertaak 0023 accepts', () => {
  const os = require('node:os');
  const task = fs.readFileSync(path.join(__dirname, '..', '..', '..', 'ops', 'servertaken', '0023-ontwikkelomgeving.sh'), 'utf8');
  const accepted = /"\$MODE" =~ \^\(([^)]*)\)\$/.exec(task);
  assert.ok(accepted, 'option check missing in 0023');
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'servertaken-'));
  const tasks = path.join(root, 'hub', 'hub-prod', 'repo', 'ops', 'servertaken');
  fs.mkdirSync(tasks, { recursive: true });
  fs.writeFileSync(path.join(root, 'hub', 'hub-prod', '.env'), 'DB_MODE=bestaand\n');
  fs.writeFileSync(path.join(tasks, '0002-stack-bijwerken.sh'), '');
  fs.writeFileSync(path.join(tasks, '0023-ontwikkelomgeving.sh'), 'echo "args: $*"\n');
  const bin = path.join(root, 'bin');
  fs.mkdirSync(bin);
  fs.writeFileSync(path.join(bin, 'docker'), '#!/bin/sh\nexit 0\n', { mode: 0o755 });
  const expected = { aan: '--aanzetten', uit: '--uitzetten', 'testdata-opnieuw': '--testdata-opnieuw', 'testdata-weg': '--testdata-weg' };
  try {
    for (const [word, option] of Object.entries(expected)) {
      const run = spawnSync('bash', [SCRIPT, 'ontwikkelomgeving-run', word], {
        encoding: 'utf8',
        env: { ...process.env, SERVERTAKEN_REMOTE: '1', APP_DIR: root, HUB_ROOT: path.join(root, 'hub'), PATH: `${bin}:${process.env.PATH}` },
      });
      assert.strictEqual(run.status, 0, run.stderr);
      assert.strictEqual(run.stdout.trim(), `args: hub-prod ${option}`);
      assert.ok(accepted[1].split('|').includes(option), `0023 does not accept ${option}`);
    }
  } finally {
    fs.rmSync(root, { recursive: true, force: true });
  }
});

test('task 042 restarts the stack with the new checkout, for the new allowed host (Melding: TAK-0364)', () => {
  assert.ok(taskIds().includes('042-kaartdienst-toestaan'));
  const body = /^hosttask_042_kaartdienst_toestaan\(\) \{([\s\S]*?)^\}/m.exec(source)[1];
  assert.match(body, /hosttask_036_queue_meer_geheugen/);
});

test('WAL_GAP=toestaan reaches the server through the fixed command, and only when it is set', () => {
  const bin = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-wal-gap-'));
  fs.writeFileSync(path.join(bin, 'id'), '#!/usr/bin/env bash\necho 0\n', { mode: 0o755 });
  fs.writeFileSync(path.join(bin, 'ssh'), '#!/usr/bin/env bash\ncat >/dev/null\necho "SSH: $*"\n', { mode: 0o755 });
  /**
   * Runs the fixed command with a fake ssh that prints what it would run.
   * @param {object} env Extra environment variables.
   * @returns {string} The output.
   */
  const run = (env) => spawnSync('bash', [SCRIPT, 'pitr-test'], { env: { ...process.env, PATH: `${bin}:${process.env.PATH}`, APPS01_SSH: 'beheer@server', ...env }, encoding: 'utf8', timeout: 60000 }).stdout;
  assert.match(run({ WAL_GAP: 'toestaan' }), /SSH: .*sudo -n env .*WAL_GAP=toestaan.* pitr-test/);
  assert.doesNotMatch(run({}), /WAL_GAP/);
});
