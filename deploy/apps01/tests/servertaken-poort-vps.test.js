// Tests of the gate on the VPS (deploy/apps01/poort/servertaken-poort.py with projecten-vps.json, ADR 0199): what differs from the gate for
// apps01. A fake `aquatech-servertaken` stands for the real one of deploy/vps/servertaken.sh and writes down how it was called.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');

const ROOT = path.join(__dirname, '..', '..', '..');
const GATE = path.join(ROOT, 'deploy/apps01/poort/servertaken-poort.py');
const PROJECTS = path.join(ROOT, 'deploy/apps01/poort/projecten-vps.json');
const TASK_LIST = fs.readFileSync(path.join(ROOT, 'backend/resources/servertaken/vps.txt'), 'utf8');
const [MASTER_OLD, MASTER, DEVELOP_OLD, DEVELOP] = ['a', 'b', 'c', 'd'].map((digit) => digit.repeat(40));
const BRANCH = { [MASTER_OLD]: 'master', [MASTER]: 'master', [DEVELOP_OLD]: 'develop', [DEVELOP]: 'develop' };
const NEWEST_FIRST = { master: [MASTER, MASTER_OLD], develop: [DEVELOP, DEVELOP_OLD] };
const OPEN = { '016-dhl-volgen-toestaan': 'Volgen van DHL-pakketten toestaan en stack herstarten', '017-pushmeldingen-toestaan': 'Meldingen op de telefoon toestaan en stack herstarten' };

/** Starts a fake GitHub and a fake VPS; `t` cleans both up. */
async function setUp(t) {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'poort-vps-'));
  const inside = (name) => path.join(directory, name);
  const server = http.createServer((request, response) => {
    const url = new URL(request.url, 'http://github');
    const last = url.pathname.split('/');
    const send = (value) => response.end(typeof value === 'string' ? value : JSON.stringify(value));
    if (url.pathname.startsWith('/raw/')) return url.pathname.endsWith('/backend/resources/servertaken/vps.txt') ? send(TASK_LIST) : response.writeHead(404).end();
    if (url.pathname.endsWith('/commits')) return send(NEWEST_FIRST[url.searchParams.get('sha')].map((sha) => ({ sha })));
    if (url.pathname.endsWith('/pulls')) {
      return send([{ number: 1, merged_at: '2027-01-01T00:00:00Z', merge_commit_sha: last[5], head: { sha: 'head' }, base: { ref: BRANCH[last[5]], repo: { full_name: 'danieldh00/Aquatech' } } }]);
    }
    if (url.pathname.endsWith('/check-runs')) return send({ check_runs: [{ id: 1, name: url.searchParams.get('check_name'), app: { id: 15368 }, status: 'completed', conclusion: 'success' }] });
    const [from, to] = last[5].split('...');
    const list = NEWEST_FIRST[BRANCH[from]];
    return send({ status: list.indexOf(to) < list.indexOf(from) ? 'ahead' : 'behind' });
  });
  await new Promise((resolve) => { server.listen(0, '127.0.0.1', resolve); });
  for (const folder of ['etc/servertaken-poort', 'usr/local/sbin']) fs.mkdirSync(inside(folder), { recursive: true });
  fs.copyFileSync(PROJECTS, inside('etc/servertaken-poort/projecten.json'));
  fs.writeFileSync(inside('open'), Object.values(OPEN).map((title) => `  [ ] ${title}\n`).join(''));
  fs.writeFileSync(inside('usr/local/sbin/aquatech-servertaken'), `#!/usr/bin/env bash
echo "$STACK $TASKS_REF $*" >>"$POORT_TEST_ROOT/calls"
mkdir -p "$POORT_TEST_ROOT/made"; : >"$POORT_TEST_ROOT/made/$1"
case "$1" in
  status) echo "Servertaken voor $STACK (commit x)"; echo "  [x] Server voorbereiden (2027-01-01)"; cat "$POORT_TEST_ROOT/open" ;;
  controle) echo "rood: back-up"; exit 1 ;;
  *) echo "ran $*" ;;
esac
`, { mode: 0o755 });
  const environment = { ...process.env, POORT_TEST_ROOT: directory, POORT_TEST_API: `http://127.0.0.1:${server.address().port}` };
  const ask = (request) => new Promise((resolve) => {
    const child = spawn('python3', ['-I', GATE, 'verzoek'], { env: environment });
    let output = '';
    child.stdout.on('data', (chunk) => { output += chunk; });
    child.on('close', () => resolve(JSON.parse(output)));
    child.stdin.end(JSON.stringify(request));
  });
  const ended = async (run) => {
    for (let attempt = 0; attempt < 100; attempt += 1) {
      const answer = await ask({ action: 'run', run });
      if (answer.state !== 'running') return answer;
      await new Promise((resolve) => { setTimeout(resolve, 100); });
    }
    throw new Error('the run does not end');
  };
  t.after(() => { server.close(); server.closeAllConnections(); fs.rmSync(directory, { recursive: true, force: true }); });
  /** The calls that could change something. */
  const changes = () => fs.readFileSync(inside('calls'), 'utf8').trim().split('\n').filter((line) => !/ (status|controle)$/.test(line));
  return { ask, ended, changes, inside };
}
const start = { action: 'start', reason: 'test', who: 'owner@example.test' };
const yes = { owner_said: 'ja, doe maar' };

test('every open task of a stack waits for a yes, and then runs for that stack only', async (t) => {
  const { ask, ended, changes, inside } = await setUp(t);
  const open = await ask({ action: 'open', project: 'hub-prod' });
  assert.deepStrictEqual([open.commit, open.open_tasks, open.need_owner_approval], [MASTER, Object.keys(OPEN), Object.keys(OPEN)]);
  assert.match((await ask({ ...start, project: 'hub-prod' })).error, /need the owner's yes/);
  assert.strictEqual((await ask({ ...start, ...yes, project: 'hub-prod', approved_tasks: ['017-pushmeldingen-toestaan'] })).ok, false);
  assert.deepStrictEqual(changes(), []);
  const started = await ask({ ...start, ...yes, project: 'hub-prod', approved_tasks: open.need_owner_approval });
  assert.strictEqual((await ended(started.run)).state, 'done');
  assert.deepStrictEqual(changes(), [`hub-prod ${MASTER} openstaand --yes`]);
  // Containers that are not root read what a task checks out; only the files of the gate itself are closed.
  for (const made of ['made/status', 'made/openstaand']) assert.strictEqual(fs.statSync(inside(made)).mode & 0o777, 0o644, made);
});

test('a job runs alone, with the fixed arguments of the list, and only after a yes', async (t) => {
  const { ask, ended, changes } = await setUp(t);
  const { jobs } = await ask({ action: 'open', project: 'hub-prod' });
  assert.ok(jobs['website-overnemen']);
  const job = { ...start, project: 'hub-prod', approved_tasks: ['website-overnemen'] };
  assert.match((await ask(job)).error, /owner_said/);
  for (const wrong of [['website-overnemen', '017-pushmeldingen-toestaan'], ['shop-bijwerken'], ['toString'], ['website-overnemen --x'], ['taak']]) {
    assert.strictEqual((await ask({ ...job, ...yes, approved_tasks: wrong })).ok, false, wrong.join());
  }
  assert.deepStrictEqual(changes(), []);
  const started = await ask({ ...job, ...yes });
  assert.deepStrictEqual(started.tasks, ['website-overnemen']);
  assert.strictEqual((await ended(started.run)).state, 'done');
  assert.deepStrictEqual(changes(), [`hub-prod ${MASTER} taak 0031 --overnemen --yes`]);
});

test('both Hubs only take commits of master, the shop only newer commits of develop', async (t) => {
  const { ask, ended, changes } = await setUp(t);
  for (const project of ['hub-test', 'hub-prod']) {
    for (const action of ['open', 'status']) assert.match((await ask({ action, project, commit: DEVELOP })).error, /into master/);
    assert.match((await ask({ ...start, ...yes, project, commit: DEVELOP, approved_tasks: ['serverbestanden-bijwerken'] })).error, /into master/);
  }
  const shop = { ...start, ...yes, project: 'wpshop', approved_tasks: ['shop-bijwerken'] };
  assert.match((await ask({ ...shop, commit: MASTER })).error, /into develop/);
  await ended((await ask(shop)).run);
  assert.match((await ask({ ...shop, commit: DEVELOP_OLD })).error, /older than the last commit/);
  assert.deepStrictEqual(changes(), [`hub-test ${DEVELOP} taak 0024 --installeren --yes`]);
});

test('the shop never touches the open tasks of the stack it borrows', async (t) => {
  const { ask, changes } = await setUp(t);
  const open = await ask({ action: 'open', project: 'wpshop' });
  assert.deepStrictEqual([open.open_tasks, open.need_owner_approval], [[], []]);
  assert.strictEqual((await ask({ ...start, project: 'wpshop' })).note, 'nothing is open; nothing was started');
  assert.strictEqual((await ask({ ...start, ...yes, project: 'wpshop', approved_tasks: Object.keys(OPEN) })).run, undefined);
  assert.match((await ask({ action: 'status', project: 'wpshop' })).error, /host_status/);
  assert.throws(changes, /ENOENT/, 'the server was not asked anything');
});

test('the state of a stack is the go-live check', async (t) => {
  const { ask } = await setUp(t);
  const status = await ask({ action: 'status', project: 'hub-prod' });
  assert.deepStrictEqual([status.ok, status.exit_code, status.output.trim()], [true, 1, 'rood: back-up']);
});

test('a list of tasks that cannot be trusted starts nothing', async (t) => {
  const { ask, changes, inside } = await setUp(t);
  fs.appendFileSync(inside('open'), '  [ ] Iets anders\n');
  assert.match((await ask({ action: 'open', project: 'hub-prod' })).error, /not in the task list: Iets anders/);
  const starter = inside('usr/local/sbin/aquatech-servertaken');
  fs.writeFileSync(starter, fs.readFileSync(starter, 'utf8').replace('Servertaken voor $STACK', 'FOUT'));
  assert.match((await ask({ action: 'open', project: 'hub-prod' })).error, /could not be read/);
  assert.deepStrictEqual(changes(), []);
});

test('the fixed jobs exist on the VPS and none of them deletes for good or asks for a secret', () => {
  const script = fs.readFileSync(path.join(ROOT, 'deploy/vps/servertaken.sh'), 'utf8');
  const allowed = new Set(['bijwerken', 'taak 0031 --overnemen', 'taak 0024 --installeren', 'taak 0028 --status', 'taak 0028 --proef', 'taak 0028 --groot', 'taak 0028 --terug']);
  for (const [name, project] of Object.entries(JSON.parse(fs.readFileSync(PROJECTS, 'utf8')))) {
    assert.strictEqual(project.branch, name === 'wpshop' ? 'develop' : 'master');
    for (const [job, { arguments: words, what }] of Object.entries(project.jobs)) {
      assert.ok(allowed.has(words.join(' ')), `${job}: first check that it can be undone, then add it here`);
      assert.ok(what.length > 20);
      if (words[0] !== 'taak') continue;
      if (project.stack === 'hub-test') assert.match(what, /moves the server files of hub-test/, `${job}: the yes of the owner rests on this text`);
      if (words[1] === '0028' && words[2] !== '--status') assert.match(what, /cut off.* first undone/, `${job}: 0028 first undoes a cut-off update on the live shop`);
      assert.match(script, new RegExp(`^TAAK_WITH(OUT)?_STACK=.* ${words[1]} `, 'm'));
      const task = fs.readdirSync(path.join(ROOT, 'ops/servertaken')).find((file) => file.startsWith(`${words[1]}-`));
      assert.ok(fs.readFileSync(path.join(ROOT, 'ops/servertaken', task), 'utf8').includes(words[2]), `${job}: ${task} does not know ${words[2]}`);
    }
  }
});

test('taking the VPS away goes on when apps01 fails, and says which side is left', (t) => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'poort-vps-weg-'));
  t.after(() => fs.rmSync(directory, { recursive: true, force: true }));
  const inside = (name) => path.join(directory, name);
  const raw = `raw/danieldh00/Aquatech/${'a'.repeat(40)}/deploy/apps01/poort`;
  for (const name of ['bin', 'etc', raw]) fs.mkdirSync(inside(name), { recursive: true });
  fs.copyFileSync(path.join(ROOT, 'deploy/apps01/poort/neerzetten.sh'), inside(`${raw}/neerzetten.sh`));
  const ssh = `case "$*" in
  *daniel@apps01*) cat >/dev/null; exit "$APPS01_EXIT" ;;
  *SSH_CONNECTION*) echo "192.0.2.1 50000 192.0.2.2 22" ;;
  *mktemp*) cat >/dev/null; echo /tmp/x ;;
  *neerzetten.sh*) echo "$*" >>"${inside('vps')}"; exit "$VPS_EXIT" ;;
esac`;
  for (const [name, body] of [['id', 'echo 0'], ['pveversion', ''], ['ssh', ssh]]) fs.writeFileSync(inside(`bin/${name}`), `#!/usr/bin/env bash\n${body}\n`, { mode: 0o755 });
  const script = fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/installeren.sh'), 'utf8').replace('CONFIG_DIR=/etc/servertaken-poort', `CONFIG_DIR=${inside('etc')}`);
  fs.writeFileSync(inside('installeren.sh'), script);
  const remove = (apps01, vps) => {
    fs.writeFileSync(inside('etc/apps01'), 'daniel@apps01');
    fs.writeFileSync(inside('etc/vps'), 'beheer@vps.example');
    fs.rmSync(inside('vps'), { force: true });
    const result = spawnSync('bash', [inside('installeren.sh'), 'a'.repeat(40), '--vps', '--verwijderen'], {
      encoding: 'utf8',
      env: { ...process.env, PATH: `${inside('bin')}:${process.env.PATH}`, AQUATECH_RAW_BASE: `file://${inside('raw')}`, APPS01_SSH: 'daniel@apps01', VPS_SSH: 'beheer@vps.example', APPS01_EXIT: apps01, VPS_EXIT: vps },
    });
    assert.match(fs.readFileSync(inside('vps'), 'utf8'), /neerzetten\.sh --weg/, result.stderr);
    return { ...result, kept: fs.existsSync(inside('etc/vps')) };
  };
  const good = remove('0', '0');
  assert.deepStrictEqual([good.status, good.kept], [0, false], good.stderr);
  const half = remove('1', '0');
  assert.deepStrictEqual([half.status, half.kept], [1, true]);
  assert.match(half.stderr, /op de VPS is weg, maar de MCP-server op apps01/);
  const both = remove('1', '1');
  assert.deepStrictEqual([both.status, both.kept], [1, true]);
  assert.match(both.stdout, /LET OP: de MCP-server op apps01/);
  assert.match(both.stderr, /niet helemaal weg van de VPS/);
});

test('the VPS is recognised by its Hub, and apps01 by its database, not by a directory that both can have', (t) => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'poort-welke-server-'));
  t.after(() => fs.rmSync(directory, { recursive: true, force: true }));
  const inside = (name) => path.join(directory, name);
  let script = fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/neerzetten.sh'), 'utf8');
  for (const place of ['/opt/aquatech-hub', '/opt/apps/aquatech', '/usr/local/sbin/aquatech-servertaken']) script = script.replaceAll(place, inside(place));
  fs.writeFileSync(inside('neerzetten.sh'), script);
  for (const name of ['bin', 'opt/aquatech-hub', 'usr/local/sbin']) fs.mkdirSync(inside(name), { recursive: true });
  for (const name of ['bin/id', 'usr/local/sbin/aquatech-servertaken']) fs.writeFileSync(inside(name), '#!/bin/sh\necho 0\n', { mode: 0o755 });
  // The address is wrong on purpose: the next check after "is this the VPS" stops there, so nothing is installed.
  const answer = () => spawnSync('bash', [inside('neerzetten.sh'), '--vps', 'x'], { encoding: 'utf8', env: { ...process.env, PATH: `${inside('bin')}:${process.env.PATH}` } }).stderr;
  const accepted = /geen geldig adres/;
  // A checkout made by the gate that still had umask 077, next to a secret that stays closed.
  for (const name of ['repo/.git', 'repo/ops']) fs.mkdirSync(inside(`opt/aquatech-hub/hub-test/${name}`), { recursive: true });
  const closed = ['.env', 'repo/.git/config', 'repo/ops/egress.test.conf'].map((name) => inside(`opt/aquatech-hub/hub-test/${name}`));
  for (const file of closed) fs.writeFileSync(file, '', { mode: 0o600 });
  fs.chmodSync(inside('opt/aquatech-hub/hub-test/repo/ops'), 0o700);

  assert.match(answer(), accepted);
  assert.deepStrictEqual(closed.map((file) => fs.statSync(file).mode & 0o777), [0o600, 0o600, 0o644]);
  assert.strictEqual(fs.statSync(inside('opt/aquatech-hub/hub-test/repo/ops')).mode & 0o777, 0o755);
  fs.mkdirSync(inside('opt/apps/aquatech/secrets'), { recursive: true }); // what an early server task 0021 left on the real VPS
  assert.match(answer(), accepted);
  fs.mkdirSync(inside('opt/apps/aquatech/pgdata'));
  assert.match(answer(), /dit is apps01/);
  fs.rmdirSync(inside('opt/apps/aquatech/pgdata'));
  fs.writeFileSync(inside('opt/apps/aquatech/compose.yml'), '');
  assert.match(answer(), /dit is apps01/);
  fs.rmSync(inside('opt/apps'), { recursive: true });
  fs.writeFileSync(inside('bin/pveversion'), '#!/bin/sh\n', { mode: 0o755 });
  assert.match(answer(), /Proxmox-host/);
  fs.rmSync(inside('bin/pveversion'));
  fs.rmSync(inside('opt/aquatech-hub'), { recursive: true });
  assert.match(answer(), /geen AquaTech Hub/);
});

test('the sudo rule only uses settings that sudo-rs knows', () => {
  // sudo-rs is the sudo of the VPS (Ubuntu 26.04). It refuses a whole file over one setting it does not know, such as requiretty.
  const settings = /"Defaults:\$GATE_USER ([^"]*)"/.exec(fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/neerzetten.sh'), 'utf8'))[1];
  assert.strictEqual(settings, 'env_reset');
});
