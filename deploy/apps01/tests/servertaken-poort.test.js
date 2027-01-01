// Tests of the gate on the Proxmox host (deploy/apps01/poort/servertaken-poort.py, ADR 0197) together with the real fixed starter:
// a fake GitHub answers, and a fake `ssh` runs the command of the starter here. Each limit of the gate has a test that fails without it.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const http = require('node:http');
const os = require('node:os');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');

const ROOT = path.join(__dirname, '..', '..', '..');
const GATE = path.join(ROOT, 'deploy/apps01/poort/servertaken-poort.py');
const STARTER = path.join(ROOT, 'deploy/apps01/pve/aquatech-servertaken.sh');
const sha = (digit) => digit.repeat(40);
const [OLD, GOOD, NEW, ROBOT] = ['a', 'b', 'c', 'd'].map(sha);

/** A servertaken.sh as every project has: tasks are open until they are in the file `done`. */
const TASKS_SCRIPT = `
state="$APP_DIR"
open() { for id in 001-safe 002-removes; do grep -qx "$id" "$state/done" 2>/dev/null || [[ ! -f "$state/$id" ]] || echo "$id"; done; }
case "$1" in
  status) echo "status of $TASKS_REF" ;;
  openstaand-check) [[ -n "$(open)" ]] || exit 0; echo "Openstaande servertaken:"; for id in $(open); do echo "  - $id"; done; exit 10 ;;
  openstaand-run) for id in $(open); do sleep "$(cat "$state/slow" 2>/dev/null || echo 0)"; printf 'ran %s \\033[31mred\\033[0m\\n' "$id"; echo "$id" >>"$state/done"; done; [[ ! -f "$state/fails" ]] || exit 3 ;;
esac
`;

const pull = (number, mergeSha, extra = {}) => ({
  number, merged_at: '2027-01-01T00:00:00Z', merge_commit_sha: mergeSha, head: { sha: `head${number}` },
  base: { ref: 'develop', repo: { full_name: 'danieldh00/Aquatech' } }, ...extra,
});
const check = (name, extra = {}) => ({ id: 1, name, app: { id: 15368 }, status: 'completed', conclusion: 'success', ...extra });

/** Starts a fake GitHub and a fake host; `t` cleans both up. */
async function setUp(t, { open = ['001-safe'], undoable = '001-safe|reason\n' } = {}) {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'poort-'));
  const inside = (name) => path.join(directory, name);
  const github = {
    undoable,
    commits: [ROBOT, NEW, GOOD, OLD],
    pulls: { [OLD]: [pull(1, OLD)], [GOOD]: [pull(2, GOOD)], [NEW]: [pull(3, NEW)], [ROBOT]: [] },
    checks: (_head, name) => [check(name)],
    down: false,
    wait: async (_url) => {},
  };
  const server = http.createServer(async (request, response) => {
    const url = new URL(request.url, 'http://github');
    await github.wait(url);
    const send = (value, status = 200) => { response.writeHead(status); response.end(typeof value === 'string' ? value : JSON.stringify(value)); };
    if (github.down) return send('limit', 403);
    const parts = url.pathname.split('/');
    if (url.pathname.startsWith('/raw/')) {
      if (url.pathname.endsWith('.sh')) return send(TASKS_SCRIPT);
      return github.undoable === null ? send('', 404) : send(github.undoable);
    }
    if (url.pathname.endsWith('/commits')) return send(github.commits.map((commit) => ({ sha: commit })));
    if (url.pathname.endsWith('/pulls')) return github.pulls[parts[5]] ? send(github.pulls[parts[5]]) : send({}, 404);
    if (url.pathname.endsWith('/check-runs')) return send({ check_runs: github.checks(parts[5], url.searchParams.get('check_name')) });
    if (url.pathname.includes('/compare/')) {
      const [from, to] = parts[5].split('...').map((commit) => github.commits.indexOf(commit));
      return send({ status: to < from ? 'ahead' : 'behind' });
    }
    return send({}, 404);
  });
  await new Promise((resolve) => { server.listen(0, '127.0.0.1', resolve); });
  for (const folder of ['bin', 'server', 'etc/servertaken-poort', 'usr/local/sbin']) fs.mkdirSync(inside(folder), { recursive: true });
  const program = (name, body) => fs.writeFileSync(inside(name), `#!/usr/bin/env bash\n${body}\n`, { mode: 0o755 });
  const api = `http://127.0.0.1:${server.address().port}`;
  program('usr/local/sbin/aquatech-servertaken', `export AQUATECH_API_BASE=${api} AQUATECH_RAW_BASE=${api}/raw; exec bash ${STARTER} "$@"`);
  program('bin/ssh', 'exec bash -c "${@: -1}"');
  program('bin/sudo', '[[ "$1" == -n ]] && shift; exec "$@"');
  for (const task of open) fs.writeFileSync(inside(`server/${task}`), '');
  const projects = JSON.parse(fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/projecten.json'), 'utf8'));
  projects.aquatech.dir = inside('server');
  fs.writeFileSync(inside('etc/servertaken-poort/projecten.json'), JSON.stringify(projects));
  const environment = { ...process.env, PATH: `${inside('bin')}:${process.env.PATH}`, POORT_TEST_ROOT: directory, POORT_TEST_API: api };

  /** Runs the gate with arguments and something on stdin. */
  const gate = (args, input = '') => new Promise((resolve) => {
    const child = spawn('python3', ['-I', GATE, ...args], { env: environment });
    let output = '';
    child.stdout.on('data', (chunk) => { output += chunk; });
    child.on('close', () => resolve(output));
    child.stdin.end(input);
  });
  const ask = async (request) => JSON.parse(await gate(['verzoek'], typeof request === 'string' ? request : JSON.stringify(request)));
  /** Waits until a run has ended. */
  const ended = async (run) => {
    for (let attempt = 0; attempt < 100; attempt += 1) {
      const answer = await ask({ action: 'run', run });
      if (answer.state !== 'running') return answer;
      await new Promise((resolve) => { setTimeout(resolve, 100); });
    }
    throw new Error('the run does not end');
  };
  t.after(() => { server.close(); server.closeAllConnections(); fs.rmSync(directory, { recursive: true, force: true }); });
  return { github, inside, gate, ask, ended, ran: () => (fs.existsSync(inside('server/done')) ? fs.readFileSync(inside('server/done'), 'utf8').trim().split('\n') : []) };
}
const start = { action: 'start', project: 'aquatech', reason: 'test', who: 'owner@example.test' };

test('starts undoable tasks at the newest reviewed commit, and the run and the log tell it', async (t) => {
  const { ask, ended, ran, inside } = await setUp(t);
  const open = await ask({ action: 'open', project: 'aquatech' });
  assert.deepStrictEqual(open, { ok: true, commit: NEW, open_tasks: ['001-safe'], need_owner_approval: [] });
  const started = await ask(start);
  assert.strictEqual(started.ok, true, started.error);
  const run = await ended(started.run);
  assert.strictEqual(run.state, 'done');
  assert.match(run.output, /ran 001-safe red/, 'without escape codes');
  assert.deepStrictEqual(ran(), ['001-safe']);
  assert.strictEqual((await ask(start)).note, 'nothing is open; nothing was started');
  const log = fs.readFileSync(inside('var/log/servertaken-poort/log.jsonl'), 'utf8').trim().split('\n').map((line) => JSON.parse(line));
  assert.ok(log.some((line) => line.action === 'start' && line.who === 'owner@example.test' && line.answer === started.run));
  assert.ok(log.some((line) => line.action === 'end' && line.outcome === 'done'));
});

test('a task that is not marked as undoable waits for a yes to exactly that list', async (t) => {
  const { ask, ended, ran } = await setUp(t, { open: ['001-safe', '002-removes'] });
  const refused = await ask(start);
  assert.match(refused.error, /owner's yes for exactly this list: 002-removes/);
  for (const approved of [['001-safe'], ['001-safe', '002-removes'], ['003-other']]) {
    assert.strictEqual((await ask({ ...start, approved_tasks: approved, owner_said: 'yes' })).ok, false, approved.join());
  }
  assert.match((await ask({ ...start, approved_tasks: ['002-removes'] })).error, /owner_said/);
  assert.deepStrictEqual(ran(), []);
  const started = await ask({ ...start, approved_tasks: ['002-removes'], owner_said: 'ja, doe maar' });
  assert.strictEqual((await ended(started.run)).state, 'done');
  assert.deepStrictEqual(ran(), ['001-safe', '002-removes']);
});

test('a project without a list of undoable tasks needs a yes for every task', async (t) => {
  const { ask } = await setUp(t, { undoable: null });
  assert.deepStrictEqual((await ask({ action: 'open', project: 'aquatech' })).need_owner_approval, ['001-safe']);
});

test('refuses a commit that is not merged into the branch or did not pass both reviews', async (t) => {
  const { ask, github, ran } = await setUp(t);
  const refuses = async (what) => {
    const answer = await ask({ ...start, commit: GOOD });
    assert.strictEqual(answer.ok, false, what);
  };
  for (const [what, pulls] of Object.entries({
    'not merged': [pull(2, GOOD, { merged_at: null })],
    'a commit in the pull request, not its merge': [pull(2, NEW)],
    'other branch': [pull(2, GOOD, { base: { ref: 'feature', repo: { full_name: 'danieldh00/Aquatech' } } })],
    'merged in a fork': [pull(2, GOOD, { base: { ref: 'develop', repo: { full_name: 'someone/Aquatech' } } })],
    'no pull request': [],
  })) {
    github.pulls[GOOD] = pulls;
    await refuses(what);
  }
  github.pulls[GOOD] = [pull(2, GOOD)];
  for (const [what, extra] of Object.entries({
    failed: { conclusion: 'failure' }, skipped: { conclusion: 'skipped' }, 'still going': { status: 'in_progress', conclusion: null }, 'from another app': { app: { id: 1 } },
  })) {
    github.checks = (_head, name) => [name === 'Claude security review' ? check(name, extra) : check(name)];
    await refuses(what);
  }
  github.checks = (_head, name) => (name === 'Claude code review' ? [] : [check(name)]);
  await refuses('review missing');
  github.checks = (_head, name) => [check(name, { id: 5, conclusion: 'failure' }), check(name, { id: 4 })];
  await refuses('the last run of the review failed');
  github.checks = (_head, name) => [check(name)];
  github.down = true;
  await refuses('GitHub does not answer');
  assert.deepStrictEqual(ran(), []);
});

test('never goes back to an older commit', async (t) => {
  const { ask, ended } = await setUp(t);
  await ended((await ask({ ...start, commit: GOOD })).run);
  assert.match((await ask({ action: 'status', project: 'aquatech', commit: OLD })).error, /older than the last commit/);
  assert.match((await ask({ action: 'status', project: 'aquatech', commit: NEW })).output, new RegExp(`status of ${NEW}`));
});

/** Holds the question to GitHub about the pull requests of one commit: `asked` resolves when it comes in, `answer()` lets it go on. */
function holdGitHub(github, commit) {
  let answer;
  const released = new Promise((resolve) => { answer = resolve; });
  const asked = new Promise((resolve) => {
    github.wait = async (url) => { if (url.pathname.endsWith(`/commits/${commit}/pulls`)) { resolve(); await released; } };
  });
  return { asked, answer };
}

test('a slow question at the same time does not forget the last commit that ran', async (t) => {
  const { ask, ended, github } = await setUp(t);
  const { asked, answer } = holdGitHub(github, GOOD);
  const slow = ask({ action: 'status', project: 'aquatech', commit: GOOD });
  await asked;
  await ended((await ask({ ...start, commit: NEW })).run);
  answer();
  await slow;
  assert.match((await ask({ action: 'status', project: 'aquatech', commit: GOOD })).error, /older than the last commit/);
});

test('checks the commit of a start while no other start can come in between', async (t) => {
  const { ask, ended, github, ran } = await setUp(t);
  const { asked, answer } = holdGitHub(github, GOOD);
  const first = ask({ ...start, commit: GOOD });
  await asked;
  assert.match((await ask({ ...start, commit: NEW })).error, /still going/);
  answer();
  assert.strictEqual((await ended((await first).run)).state, 'done');
  assert.deepStrictEqual(ran(), ['001-safe']);
});

test('goes to the address of apps01 that was given at the installation', async (t) => {
  const { ask, inside } = await setUp(t);
  const server = async () => /Server: (\S+),/.exec((await ask({ action: 'status', project: 'aquatech' })).output)[1];
  assert.strictEqual(await server(), 'daniel@apps01');
  fs.writeFileSync(inside('etc/servertaken-poort/apps01'), 'beheer@192.0.2.10\n');
  assert.strictEqual(await server(), 'beheer@192.0.2.10');
});

test('refuses requests outside the fixed actions, without starting anything', async (t) => {
  const { ask, ran } = await setUp(t);
  const requests = [
    'no json', '[]', '{}', 'x'.repeat(9000), '['.repeat(8000), { action: 'shell', command: 'id' }, { action: 'uitvoeren' }, { action: ['start'] },
    { ...start, project: 'other' }, { ...start, project: '../../etc' }, { ...start, project: ['aquatech'] }, { ...start, commit: 'develop' },
    { ...start, commit: `${GOOD}\n` }, { ...start, commit: `${GOOD};id` }, { ...start, reason: '' }, { ...start, approved_tasks: '001-safe' },
    { ...start, approved_tasks: ['$(id)'], owner_said: 'yes' }, { action: 'run', run: '../../../etc/passwd' }, { action: 'run', run: '20270101-000000-00000000' },
  ];
  for (const request of requests) {
    const answer = await ask(request);
    assert.strictEqual(answer.ok, false, JSON.stringify(request).slice(0, 80));
    assert.doesNotMatch(answer.error, /internal error/, JSON.stringify(request).slice(0, 80));
  }
  assert.deepStrictEqual(ran(), []);
});

test('one run at a time, and a failed run says so', async (t) => {
  const { ask, ended, inside } = await setUp(t);
  fs.writeFileSync(inside('server/slow'), '2');
  fs.writeFileSync(inside('server/fails'), '');
  const first = await ask(start);
  await new Promise((resolve) => { setTimeout(resolve, 700); });
  assert.match((await ask(start)).error, /still going/);
  assert.strictEqual((await ask({ action: 'runs' })).runs[0].state, 'running');
  const run = await ended(first.run);
  assert.deepStrictEqual([run.state, run.exit_code], ['failed', 3]);
});

test('a run that is prepared but not going yet keeps others out; half a preparation does not', async (t) => {
  const { ask, ended, inside } = await setUp(t);
  const runs = inside('var/log/servertaken-poort/runs');
  const prepared = path.join(runs, '20270101-000000-00000000');
  fs.mkdirSync(prepared, { recursive: true });
  const write = (age) => fs.writeFileSync(path.join(prepared, 'run.json'), JSON.stringify({ run: '20270101-000000-00000000', epoch: Date.now() / 1000 - age }));
  write(0);
  assert.match((await ask(start)).error, /still going/);
  // A finished run with a later name, as in the hour after the clock went back, does not hide it.
  const finished = path.join(runs, '20270101-005900-00000000');
  fs.mkdirSync(finished);
  fs.writeFileSync(path.join(finished, 'run.json'), JSON.stringify({ run: '20270101-005900-00000000', epoch: Date.now() / 1000 - 60 }));
  fs.writeFileSync(path.join(finished, 'result.json'), JSON.stringify({ state: 'done' }));
  assert.match((await ask(start)).error, /still going/);
  write(60); // its process never came
  fs.mkdirSync(path.join(runs, '20990101-000000-00000000'));
  const started = await ask(start);
  assert.strictEqual(started.ok, true, started.error);
  assert.strictEqual((await ended(started.run)).state, 'done');
});

test('two starts at the same moment give one run', async (t) => {
  const { ask, ended, inside } = await setUp(t);
  for (let attempt = 0; attempt < 5; attempt += 1) {
    fs.rmSync(inside('server/done'), { force: true });
    const runs = (await Promise.all([ask(start), ask(start), ask(start)])).filter((answer) => answer.run);
    assert.strictEqual(runs.length, 1);
    assert.strictEqual((await ended(runs[0].run)).state, 'done');
  }
});

test('the owner can close the gate on the host', async (t) => {
  const { ask, gate } = await setUp(t);
  await gate(['uit']);
  assert.match((await ask({ action: 'projects' })).error, /closed the gate/);
  await gate(['aan']);
  assert.deepStrictEqual(Object.keys((await ask({ action: 'projects' })).projects), ['aquatech', 'avanta', 'basisproject', 'hardlooptool']);
});

test('the installer recognises the sign-in of Access', () => {
  const script = fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/installeren.sh'), 'utf8');
  const pattern = new RegExp(/grep -qiE '([^']+)' <<<"\$HEADERS"/.exec(script)[1], 'i');
  // What Cloudflare really answers with Managed OAuth on, and with it off.
  assert.match('www-authenticate: Bearer realm="OAuth", error="invalid_token", resource_metadata="https://host.example/.well-known/cloudflare-access-protected-resource/mcp"', pattern);
  assert.match('location: https://team.cloudflareaccess.com/cdn-cgi/access/login/host.example', pattern);
  for (const other of ['HTTP/2 530', 'location: https://host.example/login', 'www-authenticate: Basic realm="x"']) assert.doesNotMatch(other, pattern);
});

test('the installer adds a project to a gate that is already there, and nothing else', (t) => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'poort-projecten-'));
  t.after(() => fs.rmSync(directory, { recursive: true, force: true }));
  const inside = (name) => path.join(directory, name);
  fs.mkdirSync(inside('bin'));
  fs.mkdirSync(inside(`raw/danieldh00/Aquatech/${NEW}/deploy/apps01/poort`), { recursive: true });
  fs.copyFileSync(path.join(ROOT, 'deploy/apps01/poort/projecten.json'), inside(`raw/danieldh00/Aquatech/${NEW}/deploy/apps01/poort/projecten.json`));
  // ssh fails on purpose: this may not touch apps01.
  for (const [name, body] of [['id', 'echo 0'], ['pveversion', ''], ['ssh', 'exit 1'], ['install', 'cp "${@: -2:1}" "${@: -1}"']]) {
    fs.writeFileSync(inside(`bin/${name}`), `#!/usr/bin/env bash\n${body}\n`, { mode: 0o755 });
  }
  const script = fs.readFileSync(path.join(ROOT, 'deploy/apps01/poort/installeren.sh'), 'utf8').replace('CONFIG_DIR=/etc/servertaken-poort', `CONFIG_DIR=${inside('etc')}`);
  fs.writeFileSync(inside('installeren.sh'), script);
  const add = (names) => spawnSync('bash', [inside('installeren.sh'), NEW, '--projecten'], {
    encoding: 'utf8', env: { ...process.env, PATH: `${inside('bin')}:${process.env.PATH}`, AQUATECH_RAW_BASE: `file://${inside('raw')}`, PROJECTEN: names },
  });
  const list = () => JSON.parse(fs.readFileSync(inside('etc/projecten.json'), 'utf8'));

  assert.match(add('hardlooptool').stderr, /installeer hem eerst/);
  fs.mkdirSync(inside('etc'));
  const own = { aquatech: { repo: 'changed/by-the-owner' } };
  fs.writeFileSync(inside('etc/projecten.json'), JSON.stringify(own));
  for (const wrong of ['', 'hardlooptool onbekend']) assert.notStrictEqual(add(wrong).status, 0);
  assert.deepStrictEqual(list(), own, 'a mistake changes nothing');
  const result = add('basisproject hardlooptool aquatech');
  assert.strictEqual(result.status, 0, result.stderr);
  assert.match(result.stdout, /Toegestane projecten: aquatech, basisproject, hardlooptool/);
  assert.deepStrictEqual(list().aquatech, own.aquatech);
  assert.deepStrictEqual(list().hardlooptool.checks, ['review', 'security']);
});

test('every task in zonder-akkoord.txt exists and has a reason', () => {
  const script = fs.readFileSync(path.join(ROOT, 'deploy/apps01/pve/servertaken.sh'), 'utf8');
  const ids = /HOST_TASK_IDS=\(([^)]*)\)/.exec(script)[1].split(/\s+/).filter(Boolean);
  const lines = fs.readFileSync(path.join(ROOT, 'deploy/apps01/pve/zonder-akkoord.txt'), 'utf8').split('\n').filter((line) => line && !line.startsWith('#'));
  for (const line of lines) {
    const [id, reason] = line.split('|');
    assert.ok(ids.includes(id), `${id} is not a task`);
    assert.ok(reason?.length > 10, `${id} has no reason`);
  }
});
