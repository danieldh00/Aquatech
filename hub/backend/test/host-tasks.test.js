// Servertaken: de lijst in de app (platform/host-tasks.js) en het hostscript (deploy/apps01/pve/servertaken.sh, `openstaand`)
// blijven gelijk, het script legt gedane taken vast, de app vinkt ze af (ook met de hand) en alleen de beheerder van de
// hoofdtenant ziet ze (API en dashboard).

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const crypto = require('crypto');
const path = require('path');
const { spawnSync } = require('child_process');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createHostTasks, sanitizeHostTasks, HOST_TASKS, HOST_COMMAND } = require('../src/platform/host-tasks');
const { createClient, createLogin, listen } = require('./helpers/http-client');

const SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'pve', 'servertaken.sh');
const SETUP_SCRIPT = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'setup-app-update.sh');
const PW = 'Tuin-Plan-2026!';
const REF = 'a'.repeat(40);
const FIRST = HOST_TASKS[0].id;

/**
 * Maakt een tijdelijke map.
 * @returns {string} Het pad.
 */
const tempDir = () => fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-hosttasks-'));

/**
 * Nepinstellingen in het geheugen (get/update zoals de echte).
 * @returns {{ get: Function, update: Function }} De instellingen.
 */
function memorySettings() {
  const values = {};
  return { get: (key) => values[key], update: (patch) => Object.assign(values, patch) };
}

/**
 * Zet een nep-installatie klaar voor het hostscript: APP_DIR, een nepdocker en een "repo" met een nep-setupscript.
 * @param {string} setupBody Inhoud van het nepscript dat taak 001 ophaalt (bijv. `exit 0`).
 * @returns {{ appDir: string, run: Function }} De map en een functie die het script draait.
 */
function install(setupBody) {
  const root = tempDir();
  const appDir = path.join(root, 'app');
  const bin = path.join(root, 'bin');
  const repo = path.join(root, 'repo', REF, 'deploy', 'apps01');
  fs.mkdirSync(path.join(appDir, 'update', 'status'), { recursive: true });
  fs.mkdirSync(bin);
  fs.mkdirSync(repo, { recursive: true });
  // De nepdocker kent het netwerk van de app (taak 008 leest daar het subnet uit).
  fs.writeFileSync(path.join(bin, 'docker'), '#!/usr/bin/env bash\ncase "$1 $2" in\n  "inspect aquatech") echo "aquatech_default ";;\n  "inspect -f") echo "aquatech_default ";;\n  "network inspect") echo "172.18.0.0/16 ";;\nesac\nexit 0\n', { mode: 0o755 });
  fs.writeFileSync(path.join(bin, 'systemctl'), '#!/usr/bin/env bash\necho "$*" >> "$FAKE_SYSTEMCTL_LOG"\n[[ "$1" == "is-active" ]] && echo active\nexit 0\n', { mode: 0o755 });
  const systemdDir = path.join(root, 'systemd');
  fs.mkdirSync(systemdDir);
  fs.mkdirSync(path.join(repo, 'systemd'), { recursive: true });
  fs.mkdirSync(path.join(repo, 'localdb'), { recursive: true });
  fs.writeFileSync(path.join(repo, 'localdb', 'pg-backup.sh'), '#!/usr/bin/env bash\necho "back-up gemaakt" > "$APP_DIR/backup-gedraaid"\n', { mode: 0o755 });
  for (const script of ['restore-test.sh', 'restore-app-check.sh', 'restore-test-drive.sh']) fs.writeFileSync(path.join(repo, script), '#!/usr/bin/env bash\necho hersteltest\n', { mode: 0o755 });
  for (const unit of ['aquatech-restore-test.service', 'aquatech-restore-test.timer', 'aquatech-restore-test.path', 'aquatech-restore-test-drive.service', 'aquatech-restore-test-drive.path']) fs.writeFileSync(path.join(repo, 'systemd', unit), `[Unit]\nDescription=${unit}\n`);
  fs.mkdirSync(path.join(appDir, 'update', 'request'), { recursive: true });
  // Taak 016 haalt remove-staging.sh op de vaste commit op en draait hem zonder invoer.
  fs.writeFileSync(path.join(repo, 'remove-staging.sh'), `#!/usr/bin/env bash
echo "staging verwijderd" > "${path.join(root, 'staging-gedaan')}"
`, { mode: 0o755 });
  // Taak 021 haalt runtime-role.sh en compose.runtime-role.yml op de vaste commit op (het script zelf: runtime-role-script.test.js).
  fs.writeFileSync(path.join(repo, 'runtime-role.sh'), `#!/usr/bin/env bash\ncp "$OVERRIDE_SOURCE" "${path.join(root, 'runtimerol-gedaan')}"\n`, { mode: 0o755 });
  fs.writeFileSync(path.join(repo, 'compose.runtime-role.yml'), 'services: {}\n');
  // Taak 024 haalt de scripts, units en compose.wal.yml uit wal/ en deploy/apps01 op en draait wal-setup.sh met SOURCE_DIR (het script zelf: wal-setup-script.test.js).
  fs.mkdirSync(path.join(repo, 'wal'), { recursive: true });
  fs.writeFileSync(path.join(repo, 'wal', 'wal-setup.sh'), `#!/usr/bin/env bash\ncp "$SOURCE_DIR/compose.wal.yml" "${path.join(root, 'wal-gedaan')}"\n`, { mode: 0o755 });
  for (const script of ['wal-backup.sh', 'pitr-restore.sh']) fs.writeFileSync(path.join(repo, 'wal', script), '#!/usr/bin/env bash\ntrue\n', { mode: 0o755 });
  for (const unit of ['aquatech-wal-base', 'aquatech-wal-status', 'aquatech-wal-pitr-test']) for (const kind of ['service', 'timer']) fs.writeFileSync(path.join(repo, 'wal', `${unit}.${kind}`), '[Unit]\n');
  fs.writeFileSync(path.join(repo, 'compose.wal.yml'), 'services: {}\n');
  // Taak 025 haalt lib.sh en 0001 uit ops/servertaken op de vaste commit; de nep-0001 zet een nep-0003 in de stackmap (de echte: ops/servertaken/tests).
  const opsTasks = path.join(root, 'repo', REF, 'ops', 'servertaken');
  fs.mkdirSync(opsTasks, { recursive: true });
  fs.writeFileSync(path.join(opsTasks, 'lib.sh'), '# nep\n');
  fs.writeFileSync(path.join(opsTasks, '0001-stack-aanmaken.sh'), `#!/usr/bin/env bash
mkdir -p "$HUB_ROOT/$1/repo/ops/servertaken"
printf '%s\\n' "$1 $2 \${DB_MODE:-} \${OLD_APP_NETWORK:-} \${APP_DOMAIN:-} \${DB_HOST:-} \${DB_NETWORK:-} \${IMAGE_CHANNEL:-}" >> "${path.join(root, 'proef-0001')}"
touch "$HUB_ROOT/$1/.env"
printf '#!/usr/bin/env bash\\necho "$*" > "%s"\\n' "${path.join(root, 'proef-0003')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0003-proef-verversen.sh"
printf '#!/usr/bin/env bash\\necho "$*" >> "%s"\\n' "${path.join(root, 'proef-0002')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0002-stack-bijwerken.sh"
printf '#!/usr/bin/env bash\\necho "$* $OLD_APP_DIR" > "%s"\\n' "${path.join(root, 'prod-0004')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0004-overstap.sh"
printf '#!/usr/bin/env bash\\necho "$* $OLD_APP_DIR" > "%s"\\n' "${path.join(root, 'prod-0005')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0005-back-ups-zichtbaar.sh"
printf '#!/usr/bin/env bash\\necho "$*" >> "%s"\\n' "${path.join(root, 'proef-0006')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0006-updaten-vanuit-de-app.sh"
printf '#!/usr/bin/env bash\\necho "$* $OLD_APP_DIR" >> "%s"\\n' "${path.join(root, 'prod-0008')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0008-schijfgebruik.sh"
printf '#!/usr/bin/env bash\\necho "$*" >> "%s"\\n' "${path.join(root, 'prod-0007')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0007-hersteltest-back-up.sh"
printf '#!/usr/bin/env bash\\necho "$*" >> "%s"\\n' "${path.join(root, 'prod-0009')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0009-back-ups-beheren.sh"
printf '#!/usr/bin/env bash\\necho "$* $OLD_APP_DIR" >> "%s"\\n' "${path.join(root, 'prod-0010')}" > "$HUB_ROOT/$1/repo/ops/servertaken/0010-schijfruimte-vrijmaken.sh"
`, { mode: 0o755 });
  fs.writeFileSync(path.join(repo, 'grow-disk.sh'), `#!/usr/bin/env bash\necho "schijf vergroot" > "${path.join(root, 'schijf-gedaan')}"\n`, { mode: 0o755 });
  fs.writeFileSync(path.join(repo, 'setup-app-update.sh'), `#!/usr/bin/env bash\necho "setup met \$SETUP_REF"\n${setupBody}\n`, { mode: 0o755 });
  // Een nep-cosign: de installatietaak haalt hem van een bestand en controleert de SHA-256 zoals bij het echte bestand.
  const cosignSource = path.join(root, 'cosign-download');
  fs.writeFileSync(cosignSource, '#!/usr/bin/env bash\necho cosign nep\n');
  const cosignEnv = { COSIGN_URL: `file://${cosignSource}`, COSIGN_SHA256: crypto.createHash('sha256').update(fs.readFileSync(cosignSource)).digest('hex'), COSIGN_BIN: path.join(root, 'cosign-geinstalleerd') };
  /**
   * Draait een opdracht van het script op de "server".
   * @param {string} command Bijv. openstaand-check.
   * @param {object} [extraEnv] Extra omgevingsvariabelen.
   * @returns {{ status: number, stdout: string, stderr: string }} De uitkomst.
   */
  const run = (command, extraEnv = {}) => {
    const out = spawnSync('bash', [SCRIPT, command], {
      encoding: 'utf8',
      env: { PATH: `${bin}:${process.env.PATH}`, SERVERTAKEN_REMOTE: '1', APP_DIR: appDir, HUB_ROOT: path.join(root, 'hub'), TASKS_BASE: `file://${path.join(root, 'repo')}`, SYSTEMD_DIR: systemdDir, FAKE_SYSTEMCTL_LOG: path.join(root, 'systemctl.log'), ...cosignEnv, ...extraEnv },
    });
    return { status: out.status, stdout: out.stdout, stderr: out.stderr };
  };
  return { appDir, systemdDir, root, run, cosignEnv };
}

test('de lijst in de app en in het hostscript zijn gelijk, met unieke id\'s in het vaste formaat', () => {
  const script = fs.readFileSync(SCRIPT, 'utf8');
  const block = /HOST_TASK_IDS=\(([^)]*)\)/.exec(script);
  assert.ok(block, 'HOST_TASK_IDS ontbreekt in servertaken.sh');
  const scriptIds = block[1].split(/\s+/).filter(Boolean);
  assert.deepStrictEqual(scriptIds, HOST_TASKS.map((task) => task.id));
  assert.strictEqual(new Set(scriptIds).size, scriptIds.length);
  for (const task of HOST_TASKS) {
    assert.match(task.id, /^[0-9]{3}-[a-z0-9-]+$/);
    assert.ok(task.title && task.description && /^\d{4}-\d{2}-\d{2}$/.test(task.addedAt), `taak ${task.id} is onvolledig`);
    assert.ok(script.includes(`hosttask_${task.id.replace(/-/g, '_')}() {`), `functie voor ${task.id} ontbreekt`);
  }
  assert.match(HOST_COMMAND, /^if \[ -x \/usr\/local\/sbin\/aquatech-servertaken \]; then \/usr\/local\/sbin\/aquatech-servertaken;/, 'eerst de vaste starter');
  assert.match(HOST_COMMAND, /\/deploy\/apps01\/pve\/aquatech-servertaken\.sh"/, 'alleen de starter wordt (eenmalig) gedownload');
  assert.doesNotMatch(HOST_COMMAND, /bash "\$T"/, 'nooit een gedownload bestand op de Proxmox-host uitvoeren');
  assert.match(HOST_COMMAND, /\$REF\/deploy/, 'download op een vaste commit, nooit op een branch');
  assert.match(HOST_COMMAND, /T=\$\(mktemp\)/, 'een eigen tijdelijk bestand, geen voorspelbaar pad in /tmp');
  assert.doesNotMatch(HOST_COMMAND, /\/tmp\//);
  assert.ok(fs.readFileSync(SETUP_SCRIPT, 'utf8').includes('SETUP_REF'));
});

test('hostscript: openstaand voert de taak uit, legt hem vast en doet daarna niets meer', () => {
  const { appDir, systemdDir, root, run } = install('exit 0');
  assert.strictEqual(run('openstaand-check').status, 2, 'zonder TASKS_REF weigert het script');
  const check = run('openstaand-check', { TASKS_REF: REF });
  assert.strictEqual(check.status, 10, check.stderr);
  assert.ok(check.stdout.includes(FIRST));
  const done = run('openstaand-run', { TASKS_REF: REF });
  assert.strictEqual(done.status, 0, done.stderr + done.stdout);
  assert.ok(done.stdout.includes(`setup met ${REF}`), 'het script draait op de vaste commit');
  const ledger = JSON.parse(fs.readFileSync(path.join(appDir, 'update', 'status', 'host-tasks.json'), 'utf8'));
  for (const task of HOST_TASKS) assert.ok(Date.parse(ledger.done[task.id]) > 0, `${task.id} is vastgelegd`);
  assert.ok(fs.existsSync(path.join(appDir, 'restore-test.sh')), 'taak 002 installeert restore-test.sh');
  assert.ok(fs.existsSync(path.join(appDir, 'restore-test-drive.sh')) && fs.existsSync(path.join(appDir, 'restore-app-check.sh')), 'taak 007 installeert de Drive-app-controle');
  assert.ok(fs.readFileSync(path.join(appDir, '.env'), 'utf8').split('\n').includes('TRUSTED_PROXIES=172.18.0.0/16'), 'taak 008 zet het subnet van het compose-netwerk in .env');
  assert.ok(fs.readFileSync(path.join(appDir, '.env'), 'utf8').split('\n').includes('IMAGE_SIGNATURE=required'), 'taak 019 maakt de handtekeningcontrole verplicht');
  assert.strictEqual(fs.statSync(path.join(appDir, '.env')).mode & 0o777, 0o600, 'taak 019: .env alleen voor de eigenaar');
  assert.ok(fs.existsSync(path.join(appDir, 'pg-backup.sh')), 'taak 004 installeert pg-backup.sh');
  const proefRuns = fs.readFileSync(path.join(root, 'proef-0001'), 'utf8').trim().split('\n').map((line) => line.trim());
  assert.strictEqual(proefRuns[0], `hub-proef ${REF} proef aquatech_default aquatech-proef.den-hollander.com`, 'taak 025 maakt de proefstack op de vaste commit, in het netwerk van de tunnel');
  assert.strictEqual(fs.readFileSync(path.join(root, 'proef-0003'), 'utf8').trim(), 'hub-proef --installeren', 'taak 025 richt de knop en de timer in en ververst');
  assert.strictEqual(proefRuns[1], `hub-proef ${REF}`, 'taak 026 zet de servertaken van de proef op de vaste commit');
  // Task 026 updates the proef right away; task 031 restarts hub-prod with its new compose file (same images).
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'proef-0002'), 'utf8').trim().split('\n'), ['hub-proef', 'hub-prod --force'], 'tasks 026 and 031 update their stack');
  // Task 027: production stack on the existing database (container name, shared network), master images, then 0004.
  assert.strictEqual(proefRuns[2], `hub-prod ${REF} bestaand aquatech_default aquatech.den-hollander.com aquatech-postgres aquatech_default master`, 'task 027 creates hub-prod next to the old app');
  assert.match(fs.readFileSync(path.join(root, 'prod-0004'), 'utf8').trim(), /^hub-prod \S+$/, 'task 027 runs the cutover for hub-prod with the old app directory');
  assert.match(fs.readFileSync(path.join(root, 'prod-0005'), 'utf8').trim(), /^hub-prod --installeren \S+$/, 'task 027 makes the backups visible in the new app');
  // Tasks 028 and 029 both set up updating from the app for proef and (after 027) hub-prod, then show the diagnosis.
  const updateRuns = ['hub-proef --installeren', 'hub-proef --diagnose', 'hub-prod --installeren', 'hub-prod --diagnose'];
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'proef-0006'), 'utf8').trim().split('\n'), [...updateRuns, ...updateRuns], 'tasks 028 and 029 set up updating from the app');
  // Task 030: servertaken of hub-prod on the fixed commit, mirror as hard links (0005), daily disk measurement and cleanup (0008).
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'prod-0008'), 'utf8').trim().split('\n').map((line) => line.split(' ').slice(0, 2).join(' ')), ['hub-prod --installeren', 'hub-prod --opruimen'], 'task 030 sets up and runs the disk task');
  assert.strictEqual(proefRuns.at(-1), `hub-prod ${REF}`, 'tasks 031 and 032 puts the servertaken of hub-prod on the fixed commit');
  // Task 032: restore test of the whole system (0007) and the backup schedule/restore (0009), then the diagnosis.
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'prod-0007'), 'utf8').trim().split('\n'), ['hub-prod --installeren'], 'task 032 installs the restore test');
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'prod-0009'), 'utf8').trim().split('\n'), ['hub-prod --installeren', 'hub-prod --diagnose', 'hub-prod --diagnose'], 'task 032 installs backup management, task 033 shows it again');
  // Task 033: dry run of the disk cleanup first, then its daily timer (which cleans up right away), with the old app's directory.
  assert.deepStrictEqual(fs.readFileSync(path.join(root, 'prod-0010'), 'utf8').trim().split('\n'), [`hub-prod ${appDir}`, `hub-prod --installeren ${appDir}`], 'task 033 shows, then installs the disk cleanup');
  assert.ok(fs.existsSync(path.join(appDir, 'backup-gedraaid')), 'taak 004 maakt direct een back-up');
  assert.deepStrictEqual(fs.readdirSync(systemdDir).sort(), ['aquatech-restore-test-drive.path', 'aquatech-restore-test-drive.service', 'aquatech-restore-test.path', 'aquatech-restore-test.service', 'aquatech-restore-test.timer']);
  assert.match(fs.readFileSync(path.join(root, 'systemctl.log'), 'utf8'), /enable --now aquatech-restore-test\.timer aquatech-restore-test\.path aquatech-restore-test-drive\.path/);
  assert.ok(fs.existsSync(path.join(root, 'cosign-geinstalleerd')), 'taak 011 installeert cosign');
  assert.ok(fs.existsSync(path.join(root, 'staging-gedaan')), 'taak 016 draait remove-staging.sh van de vaste commit');
  assert.ok(fs.existsSync(path.join(root, 'schijf-gedaan')), 'taak 013 draait grow-disk.sh van de vaste commit');
  assert.ok(fs.existsSync(path.join(root, 'runtimerol-gedaan')), 'taak 021 draait runtime-role.sh met compose.runtime-role.yml van de vaste commit');
  assert.ok(fs.existsSync(path.join(root, 'wal-gedaan')), 'taak 024 draait wal-setup.sh met compose.wal.yml van de vaste commit');
  assert.ok(Date.parse(ledger.checkedAt) > 0);
  const again = run('openstaand-check', { TASKS_REF: REF });
  assert.strictEqual(again.status, 0);
  assert.ok(again.stdout.includes('Niets te doen'));
});

test('hostscript: een mislukte taak blijft open en wordt niet vastgelegd', () => {
  const { appDir, run } = install('exit 3');
  const out = run('openstaand-run', { TASKS_REF: REF });
  assert.notStrictEqual(out.status, 0);
  assert.ok(!fs.existsSync(path.join(appDir, 'update', 'status', 'host-tasks.json')), 'niets vastgelegd');
  assert.strictEqual(run('openstaand-check', { TASKS_REF: REF }).status, 10);
});

test('opslag: de host meldt gedaan, met de hand afvinken en weer openzetten, onzin wordt genegeerd', () => {
  const statusDir = tempDir();
  const settings = memorySettings();
  const tasks = createHostTasks({ statusDir, settings });
  assert.strictEqual(tasks.view().pending, HOST_TASKS.length);
  assert.strictEqual(tasks.setChecked('999-bestaat-niet', true, 'Bert'), false);
  assert.strictEqual(tasks.setChecked(FIRST, true, 'Bert'), true);
  let entry = tasks.view().tasks[0];
  assert.deepStrictEqual([entry.done, entry.doneBy, entry.doneByName], [true, 'handmatig', 'Bert']);
  tasks.setChecked(FIRST, false, 'Bert');
  assert.strictEqual(tasks.view().tasks[0].done, false);
  fs.writeFileSync(path.join(statusDir, 'host-tasks.json'), JSON.stringify({ done: { [FIRST]: '2026-11-19T10:00:00Z', '777-onbekend': '2026-11-19T10:00:00Z' }, checkedAt: '2026-11-19T10:05:00Z' }));
  entry = tasks.view().tasks[0];
  assert.deepStrictEqual([entry.done, entry.doneBy], [true, 'server']);
  assert.strictEqual(tasks.view().pending, HOST_TASKS.length - 1);
  fs.writeFileSync(path.join(statusDir, 'host-tasks.json'), '{kapot');
  assert.strictEqual(tasks.view().pending, HOST_TASKS.length, 'een kapot bestand telt als niets gedaan');
  assert.deepStrictEqual(sanitizeHostTasks({ checked: { 'x': { at: 'nu' }, [FIRST]: { at: '2026-11-19T10:00:00Z', byName: 'Bert' } } }), { checked: { [FIRST]: { at: '2026-11-19T10:00:00.000Z', byName: 'Bert' } } });
});

/**
 * Testserver met een statusmap: beheerder 'bert' en installateur 'kees' in de hoofdtenant, en een tweede organisatie met 'gerda'.
 * @returns {Promise<object>} server, base, as en statusDir.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'bert', displayName: 'Bert', role: 'beheerder', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW }, { mustChangePassword: false });
  const root = tempDir();
  const statusDir = path.join(root, 'status');
  const requestDir = path.join(root, 'request');
  fs.mkdirSync(statusDir);
  fs.mkdirSync(requestDir);
  const app = createApp({ secret: 'h'.repeat(64), db, env: { UPDATE_STATUS_DIR: statusDir, UPDATE_REQUEST_DIR: requestDir }, loginDelayMs: 0 });
  const { server, base } = await listen(app);
  return { server, base, as: createLogin(base, { password: PW }), statusDir, store, main };
}

test('API en dashboard: alleen de beheerder van de hoofdtenant, afvinken met auditlog, host-melding haalt het blok weg', async () => {
  const { server, base, as, statusDir, store, main } = await setup();
  try {
    const bert = await as('bert');
    const kees = await as('kees');
    assert.strictEqual((await createClient(base).get('/app/api/admin/host-tasks')).status, 401);
    assert.strictEqual((await kees.get('/app/api/admin/host-tasks')).status, 403);
    assert.strictEqual((await kees.put(`/app/api/admin/host-tasks/${FIRST}`, { done: true })).status, 403);

    const list = await bert.get('/app/api/admin/host-tasks');
    assert.strictEqual(list.status, 200);
    assert.strictEqual(list.body.pending, HOST_TASKS.length);
    assert.strictEqual(list.body.command, HOST_COMMAND);

    const dashboard = (await bert.get('/app/api/tasks')).body.tasks.find((task) => task.key === 'servertaken');
    assert.ok(dashboard, 'het dashboard toont de servertaken');
    assert.strictEqual(dashboard.command, HOST_COMMAND);
    assert.strictEqual(dashboard.count, HOST_TASKS.length);
    assert.ok(!(await kees.get('/app/api/tasks')).body.tasks.some((task) => task.key === 'servertaken'), 'een installateur ziet ze niet');

    assert.strictEqual((await bert.put(`/app/api/admin/host-tasks/${FIRST}`, { done: 'ja' })).status, 400);
    assert.strictEqual((await bert.put('/app/api/admin/host-tasks/999-niet', { done: true })).status, 404);
    const ticked = await bert.put(`/app/api/admin/host-tasks/${FIRST}`, { done: true });
    assert.strictEqual(ticked.status, 200);
    assert.strictEqual(ticked.body.pending, HOST_TASKS.length - 1);
    for (const task of HOST_TASKS.slice(1)) await bert.put(`/app/api/admin/host-tasks/${task.id}`, { done: true });
    assert.strictEqual((await bert.get('/app/api/admin/host-tasks')).body.pending, 0);
    assert.ok(!(await bert.get('/app/api/tasks')).body.tasks.some((task) => task.key === 'servertaken'), 'afgevinkt = blok weg');
    await bert.put(`/app/api/admin/host-tasks/${FIRST}`, { done: false });
    assert.strictEqual((await bert.get('/app/api/admin/host-tasks')).body.pending, 1);

    fs.writeFileSync(path.join(statusDir, 'host-tasks.json'), JSON.stringify({ done: { [FIRST]: new Date().toISOString() } }));
    assert.strictEqual((await bert.get('/app/api/admin/host-tasks')).body.tasks[0].doneBy, 'server');
    const actions = store.listAudit(main, { limit: 20 }).items.map((row) => row.action);
    assert.ok(actions.includes('servertaak_afgevinkt') && actions.includes('servertaak_heropend'));
  } finally {
    server.close();
  }
});

test('hostscript: taak 011 installeert cosign niet als de SHA-256 niet klopt', () => {
  const { root, run } = install('exit 0');
  const out = run('openstaand-run', { TASKS_REF: REF, COSIGN_SHA256: '0'.repeat(64) });
  assert.notStrictEqual(out.status, 0);
  assert.match(out.stderr, /SHA-256 van cosign klopt niet/);
  assert.ok(!fs.existsSync(path.join(root, 'cosign-geinstalleerd')), 'niets geïnstalleerd');
});

test('grow-disk.sh: gewone ext4-partitie wordt vergroot, daarna is een herhaling onschadelijk', () => {
  const root = tempDir();
  const bin = path.join(root, 'bin');
  const sys = path.join(root, 'sys', 'sda1');
  fs.mkdirSync(bin);
  fs.mkdirSync(sys, { recursive: true });
  fs.writeFileSync(path.join(sys, 'partition'), '1\n');
  const log = path.join(root, 'calls.log');
  /**
   * Maakt een nepopdracht in de map met nepprogramma's.
   * @param {string} name Naam van de opdracht.
   * @param {string} body Inhoud van het bashscript.
   * @returns {void} Niets.
   */
  const fake = (name, body) => fs.writeFileSync(path.join(bin, name), `#!/usr/bin/env bash\n${body}\n`, { mode: 0o755 });
  fake('id', 'echo 0');
  fake('findmnt', 'case "$*" in *SOURCE*) echo /dev/sda1;; *) echo ext4;; esac');
  fake('lsblk', 'case "$*" in *PKNAME*) echo sda;; *) echo part;; esac');
  fake('readlink', 'echo /dev/sda1');
  fake('df', 'echo "/dev/sda1 30G 10G 20G 33% /"');
  fake('growpart', `echo "growpart $*" >> "${log}"; [[ -e "${root}/gegroeid" ]] && { echo "NOCHANGE: partition 1 is size 1 it cannot be grown"; exit 1; }; touch "${root}/gegroeid"; echo CHANGED`);
  fake('resize2fs', `echo "resize2fs $*" >> "${log}"`);
  /**
   * Draait grow-disk.sh met de nepopdrachten.
   * @returns {{ status: number, stdout: string, stderr: string }} De uitkomst.
   */
  const run = () => spawnSync('bash', [path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'grow-disk.sh')], {
    encoding: 'utf8', env: { PATH: `${bin}:${process.env.PATH}`, SYS_BLOCK: path.join(root, 'sys') },
  });
  const first = run();
  assert.strictEqual(first.status, 0, first.stderr + first.stdout);
  const second = run();
  assert.strictEqual(second.status, 0, second.stderr + second.stdout);
  assert.match(second.stdout, /al zo groot als kan/);
  const calls = fs.readFileSync(log, 'utf8');
  assert.match(calls, /growpart \/dev\/sda 1/);
  assert.match(calls, /resize2fs \/dev\/sda1/);
});

test('grow-disk.sh: LVM-indeling vergroot partitie, physical volume, logical volume en bestandssysteem', () => {
  const root = tempDir();
  const bin = path.join(root, 'bin');
  const sys = path.join(root, 'sys', 'sda3');
  fs.mkdirSync(bin);
  fs.mkdirSync(sys, { recursive: true });
  fs.writeFileSync(path.join(sys, 'partition'), '3\n');
  const log = path.join(root, 'calls.log');
  /**
   * Maakt een nepopdracht in de map met nepprogramma's.
   * @param {string} name Naam van de opdracht.
   * @param {string} body Inhoud van het bashscript.
   * @returns {void} Niets.
   */
  const fake = (name, body) => fs.writeFileSync(path.join(bin, name), `#!/usr/bin/env bash\n${body}\n`, { mode: 0o755 });
  fake('id', 'echo 0');
  fake('findmnt', 'case "$*" in *SOURCE*) echo /dev/mapper/ubuntu--vg-root;; *) echo xfs;; esac');
  fake('lsblk', 'case "$*" in *PKNAME*) echo sda;; *TYPE*) echo lvm;; *) echo 85899345920;; esac');
  fake('readlink', 'echo /dev/sda3');
  fake('df', 'echo "/dev/mapper/ubuntu--vg-root 30G 10G 20G 33% /"');
  fake('lvs', 'echo "  ubuntu-vg"');
  fake('pvs', 'echo "  /dev/sda3"');
  fake('vgs', 'echo "  53687091200"');
  for (const name of ['growpart', 'pvresize', 'lvextend', 'xfs_growfs']) fake(name, `echo "${name} $*" >> "${log}"`);
  const result = spawnSync('bash', [path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'grow-disk.sh')], {
    encoding: 'utf8', env: { PATH: `${bin}:${process.env.PATH}`, SYS_BLOCK: path.join(root, 'sys') },
  });
  assert.strictEqual(result.status, 0, result.stderr + result.stdout);
  const calls = fs.readFileSync(log, 'utf8').trim().split('\n');
  assert.deepStrictEqual(calls, ['growpart /dev/sda 3', 'pvresize /dev/sda3', 'lvextend -l +100%FREE /dev/mapper/ubuntu--vg-root', 'xfs_growfs /']);
});

const STARTER = path.join(__dirname, '..', '..', '..', 'deploy', 'apps01', 'pve', 'aquatech-servertaken.sh');

test('vaste starter: servertaken.sh gaat via ssh naar apps01 en draait nooit op de Proxmox-host (AV-04)', () => {
  const root = tempDir();
  const bin = path.join(root, 'bin');
  fs.mkdirSync(bin);
  const marker = path.join(root, 'lokaal-uitgevoerd');
  const sshLog = path.join(root, 'ssh-args');
  const sshInput = path.join(root, 'ssh-stdin');
  // Het "gedownloade" servertaken.sh laat een spoor achter als het op deze host zou draaien.
  const payload = `#!/usr/bin/env bash\ntouch "${marker}"\n`;
  fs.writeFileSync(path.join(bin, 'curl'), `#!/usr/bin/env bash
out=""; url=""
while [[ $# -gt 0 ]]; do case "$1" in -o) out="$2"; shift 2;; -H|-m) shift 2;; -*) shift;; *) url="$1"; shift;; esac; done
if [[ "$url" == */commits/master ]]; then printf '%s' "${REF}"; exit 0; fi
[[ "$url" == */${REF}/deploy/apps01/pve/servertaken.sh ]] || exit 22
printf '%s' '${payload.replace(/'/g, "'\\''")}' > "$out"
`, { mode: 0o755 });
  // Nep-ssh: legt de opdracht en stdin vast; de controle meldt 'niets te doen'.
  fs.writeFileSync(path.join(bin, 'ssh'), `#!/usr/bin/env bash\nprintf '%s\\n' "$*" >> "${sshLog}"\ncat > "${sshInput}"\nexit 0\n`, { mode: 0o755 });
  const out = spawnSync('bash', [STARTER], { encoding: 'utf8', env: { PATH: `${bin}:${process.env.PATH}`, HOME: root } });
  assert.strictEqual(out.status, 0, out.stderr);
  assert.ok(!fs.existsSync(marker), 'het gedownloade script mag niet op de host draaien');
  const args = fs.readFileSync(sshLog, 'utf8');
  assert.match(args, /daniel@apps01/);
  assert.match(args, /sudo -n env SERVERTAKEN_REMOTE=1/);
  assert.match(args, new RegExp(`TASKS_REF=${REF}`));
  assert.match(args, /bash -s -- openstaand-check/);
  assert.strictEqual(fs.readFileSync(sshInput, 'utf8'), payload, 'het script gaat via stdin naar de server');
  const bad = spawnSync('bash', [STARTER, 'iets-anders'], { encoding: 'utf8', env: { PATH: `${bin}:${process.env.PATH}`, HOME: root } });
  assert.notStrictEqual(bad.status, 0);
});
