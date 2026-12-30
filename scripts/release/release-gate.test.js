// Tests of scripts/release/release-gate.js on a real temporary git repository with a fake GitHub API.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const tool = require('./release-gate');

const NOW = new Date('2026-12-22T12:00:00Z'); // a Tuesday

/**
 * A repository with branches master and develop, and a fake GitHub that knows the merged pull requests.
 * @returns {object} Helpers to commit, merge and run the gate.
 */
function makeWorld() {
  const cwd = fs.mkdtempSync(path.join(os.tmpdir(), 'release-gate-'));
  let clock = new Date('2026-12-22T08:00:00Z').getTime();
  const git = (...args) => {
    const date = new Date(clock).toISOString();
    return execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@example.test', '-c', 'commit.gpgsign=false', ...args], { cwd, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'], env: { ...process.env, GIT_AUTHOR_DATE: date, GIT_COMMITTER_DATE: date } }).trim();
  };
  const world = { cwd, git, pulls: [], open: [], closed: [], issues: [], writes: [] };
  world.commit = (branch, files, message, body) => {
    clock += 60_000;
    if (git('symbolic-ref', '--short', 'HEAD') !== branch) git('checkout', '-q', branch);
    for (const [name, text] of Object.entries(files)) {
      const file = path.join(cwd, name);
      if (text === null) fs.unlinkSync(file);
      else { fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, text); }
    }
    git('add', '-A');
    git('commit', '-q', '-m', message);
    const sha = git('rev-parse', 'HEAD');
    if (body !== undefined) world.pulls.push({ number: 100 + world.pulls.length, title: message.split('\n')[0], body, merge_commit_sha: sha });
    return sha;
  };
  /** The commit on the release branch that was pushed to the remote, '' without one. */
  world.pushed = () => git('ls-remote', 'origin', 'refs/heads/release/*').split('\t')[0];
  /** The commit of develop below it; the release branch itself always has a commit of its own, a merge of master. */
  world.released = () => {
    const [head, master] = git('show', '-s', '--format=%P', world.pushed()).split(' ');
    assert.strictEqual(master, git('rev-parse', 'master'));
    return head;
  };
  world.wait = (minutes) => { clock += minutes * 60_000; };
  world.merge = (into, from, message) => { clock += 60_000; git('checkout', '-q', into); git('merge', '-q', '--no-ff', '-m', message, from); return git('rev-parse', 'HEAD'); };
  world.api = (endpoint, options = {}) => {
    if (options.method) {
      world.writes.push([options.method, endpoint.replace('repos/danieldh00/aquatech/', ''), options.body]);
      if (endpoint.endsWith('auto_merge') && world.refuse) throw new Error(world.refuse);
      return { number: 900, html_url: 'https://github.test/900' };
    }
    if (/commits\/\w+\/pulls$/.test(endpoint)) return world.pulls;
    if (endpoint.includes('pulls?state=open')) return world.open;
    if (endpoint.includes('pulls?state=closed')) return world.closed;
    if (endpoint.includes('issues?labels=rooktest')) return world.issues;
    throw new Error(`unexpected call: ${endpoint}`);
  };
  world.run = (requests, act = false) => {
    const printed = [];
    const gate = tool.createGate({ cwd, api: world.api, now: NOW, base: 'master', develop: 'develop' });
    const code = tool.run({ gate, api: world.api, approvals: tool.readApprovals([{ requests }]), head: git('rev-parse', 'develop'), act, print: (line) => printed.push(line), base: 'master' });
    return { code, text: printed.join('\n') };
  };
  git('init', '-q', '-b', 'master');
  const remote = path.join(cwd, '.git', 'remote.git');
  git('init', '-q', '--bare', remote);
  git('remote', 'add', 'origin', remote);
  world.commit('master', { VERSION: '1.0.0\n', 'a.txt': 'a\n', 'b.txt': '1\n2\n3\n4\n5\n6\n7\n8\n9\n' }, 'start');
  git('branch', 'develop');
  return world;
}

/**
 * A request as get-request returns it, approved by a person right after it was set to testing.
 * @param {string} code Code.
 * @param {string} status Label of the status.
 * @param {string} [approvedAt] Moment of the approval.
 * @param {object} [extra] Other fields.
 * @returns {object} The request.
 */
const request = (code, status, approvedAt, extra = {}) => ({
  code, status, title: code, updated_at: '2026-12-22T09:00:00+00:00', approval: approvedAt ? { state: 'approved', approved_by: 'Tester', approved_at: approvedAt, approved_via: 'dashboard' } : (status === 'te testen' ? { state: 'waiting' } : null),
  comments: approvedAt ? [{ kind: 'status', body: 'Status: PR open → te testen.', created_at: approvedAt }] : [], ...extra,
});
const LATER = '2026-12-22T11:00:00+00:00';

test('codes come from the title and the Melding line, not from other mentions', () => {
  assert.deepStrictEqual(tool.meldingCodes('Iets (TAK-0001)', '**Melding:** TAK-0002, TAK-0003\nZie ook TAK-0004'), ['TAK-0001', 'TAK-0002', 'TAK-0003']);
  assert.deepStrictEqual(tool.meldingCodes('Iets', 'Zie TAK-0004'), []);
});

test('an unapproved oldest melding stops the release, also with --open', () => {
  const world = makeWorld();
  world.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const result = world.run([request('TAK-0001', 'te testen', LATER), request('TAK-0002', 'te testen')], true);
  assert.strictEqual(result.code, 3);
  assert.match(result.text, /WAITS TAK-0002: waits for the tester/);
  assert.deepStrictEqual(world.writes, []);
});

test('the approved oldest part is released while newer meldingen wait', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const technical = world.commit('develop', { 'e.txt': 'e' }, 'Techniek', '');
  world.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  world.commit('develop', { 'f.txt': 'f' }, 'Drie', 'Melding: TAK-0003');
  const requests = [request('TAK-0001', 'te testen', LATER), request('TAK-0002', 'te testen'), request('TAK-0003', 'te testen', LATER)];
  const dry = world.run(requests);
  assert.strictEqual(dry.code, 0);
  assert.match(dry.text, /WAITS TAK-0002[\s\S]*PARTIAL: 2 of 4[\s\S]*READY: 2 change/);
  assert.strictEqual(world.run(requests, true).code, 0);
  const [pull] = world.writes;
  assert.strictEqual(world.released(), technical);
  assert.match(pull[2].body, /release-codes: TAK-0001 -->/);
  assert.doesNotMatch(pull[2].body, /TAK-0002|TAK-0003/);

  // The next run leaves that pull request open, although develop is not approved.
  world.open.push({ number: 5, html_url: 'https://github.test/5', labels: [{ name: 'geen-releasenotes' }], auto_merge: {}, head: { ref: 'release/x', sha: technical, repo: { full_name: 'danieldh00/aquatech' } } });
  const next = world.run(requests, true);
  assert.strictEqual(next.code, 0);
  assert.match(next.text, /WAITS TAK-0002[\s\S]*RELEASE PR OPEN/);
});

test('a reverted melding that lands again holds back only what comes after it', () => {
  const world = makeWorld();
  const wrong = world.commit('develop', { 'c.txt': 'wrong' }, 'Fout', 'Melding: TAK-0001');
  world.commit('develop', { 'd.txt': 'd' }, 'Goed', 'Melding: TAK-0002');
  const back = world.commit('develop', { 'c.txt': null }, `Terug\n\nThis reverts commit ${wrong}.`, '');
  world.commit('develop', { 'c.txt': 'c' }, 'Opnieuw', 'Melding: TAK-0001');
  const result = world.run([request('TAK-0001', 'te testen'), request('TAK-0002', 'te testen', LATER)], true);
  assert.match(result.text, /PARTIAL: 1 of 2[\s\S]*RELEASE PR OPENED/);
  assert.strictEqual(world.released(), back);
});

test('a test round is not done while a change it covers still waits on develop', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const merged = world.merge('master', 'develop', 'Release');
  world.closed.push({ merged_at: '2026-12-22T11:30:00Z', merge_commit_sha: merged, body: '<!-- release-codes: TAK-0001, TAK-0009 -->', head: { ref: 'release/x' } });
  const round = request('TAK-0009', 'te testen', LATER, { title: 'Ronde (covers TAK-0001, TAK-0003)' });
  assert.match(world.run([round]).text, /SET DONE TAK-0009/);
  world.commit('develop', { 'd.txt': 'd' }, 'Drie', 'Melding: TAK-0003');
  assert.doesNotMatch(world.run([round]).text, /SET DONE TAK-0009/);
  // Also when that change has its own answer: approved itself, or no longer approved through the round.
  assert.doesNotMatch(world.run([round, request('TAK-0003', 'te testen', LATER)]).text, /SET DONE TAK-0009/);
  world.wait(240);
  world.commit('develop', { 'd.txt': 'd2' }, 'Herstel', 'Melding: TAK-0003');
  assert.doesNotMatch(world.run([round, request('TAK-0003', 'te testen')]).text, /SET DONE TAK-0009/);
});

test('a round split over two releases gets the version of the last one', () => {
  const world = makeWorld();
  for (const [code, version, hour] of [['TAK-0001', '1.0.1', 11], ['TAK-0003', '1.0.2', 12]]) {
    world.commit('develop', { [`${code}.txt`]: code }, code, `Melding: ${code}`);
    world.merge('master', 'develop', 'Release');
    const merged = world.commit('master', { VERSION: `${version}\n` }, `Release ${version} [skip ci]`);
    world.merge('develop', 'master', `Merge master ${version} into develop`);
    // GitHub lists the last updated first: here the older release got a comment.
    world.closed.push({ merged_at: `2026-12-22T${hour}:30:00Z`, merge_commit_sha: merged, body: `<!-- release-codes: ${code}${code === 'TAK-0001' ? ', TAK-0009' : ''} -->`, head: { ref: 'release/x' } });
  }
  assert.match(world.run([request('TAK-0009', 'te testen', LATER, { title: 'Ronde (covers TAK-0001, TAK-0003)' })]).text, /SET DONE TAK-0009 version 1\.0\.2/);
});

test('no partial release of a melding that changed again or was reverted later, nor of technical work alone', () => {
  const again = makeWorld();
  again.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  again.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  again.commit('develop', { 'c.txt': 'fixed' }, 'Herstel', 'Melding: TAK-0001');
  assert.match(again.run([request('TAK-0001', 'te testen', LATER), request('TAK-0002', 'te testen')], true).text, /BLOCKED/);
  assert.deepStrictEqual(again.writes, []);

  const back = makeWorld();
  const first = back.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  back.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  back.commit('develop', { 'c.txt': null }, `Terug\n\nThis reverts commit ${first}.`, '');
  assert.match(back.run([request('TAK-0001', 'te testen', LATER), request('TAK-0002', 'te testen')], true).text, /BLOCKED/);
  assert.deepStrictEqual(back.writes, []);

  const technical = makeWorld();
  technical.commit('develop', { 'e.txt': 'e' }, 'Techniek', '');
  technical.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  assert.match(technical.run([request('TAK-0002', 'te testen')], true).text, /BLOCKED/);
  assert.deepStrictEqual(technical.writes, []);
});

test('everything approved: one PR on the frozen commit, merge commit, technical work listed', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c', 'changes/c.md': 'x' }, 'Een', 'Melding: TAK-0001');
  const head = world.commit('develop', { 'd.txt': 'd' }, 'Techniek', 'Vervolg op TAK-0009');
  const requests = [request('TAK-0001', 'te testen', LATER)];
  assert.match(world.run(requests).text, /READY/);
  assert.deepStrictEqual(world.writes, []);
  assert.strictEqual(world.run(requests, true).code, 0);
  const [pull, merge] = world.writes;
  assert.strictEqual(world.released(), head);
  assert.match(pull[2].head, /^release\/2026-12-22-/);
  assert.match(pull[2].body, /release-codes: TAK-0001 -->[\s\S]*TAK-0001: akkoord\n[\s\S]*Techniek \(#101\) \(noemt TAK-0009\)/);
  assert.doesNotMatch(pull[2].body, /Tester/); // public repository: no names
  assert.deepStrictEqual(merge, ['PUT', 'pulls/900/ccr/auto_merge', { merge_method: 'merge' }]);
});

test('the release branch never sits on a commit of develop, whose green checks would count for the pull request', () => {
  for (const mergedBack of [false, true]) {
    const world = makeWorld();
    if (mergedBack) { // the normal state after a release: develop has master already
      world.commit('master', { VERSION: '1.0.1\n' }, 'Release 1.0.1 [skip ci]');
      world.merge('develop', 'master', 'Merge master 1.0.1 into develop');
    }
    const head = world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
    const requests = [request('TAK-0001', 'te testen', LATER)];
    assert.match(world.run(requests, true).text, /RELEASE PR OPENED/);
    const release = world.pushed();
    assert.throws(() => world.git('merge-base', '--is-ancestor', release, 'develop'));
    assert.strictEqual(world.released(), head);
    assert.strictEqual(world.git('diff', '--name-only', head, release), '');
    // The next run recognises it and sees no extra change in it.
    world.open.push({ number: 5, html_url: 'https://github.test/5', labels: [{ name: 'geen-releasenotes' }], auto_merge: {}, head: { ref: 'release/x', sha: release, repo: { full_name: 'danieldh00/aquatech' } } });
    const next = world.run(requests, true);
    assert.strictEqual(next.code, 0);
    assert.match(next.text, /RELEASE PR OPEN: /);
    assert.doesNotMatch(next.text, /NO MELDING/);
  }
});

test('an approval from before the last change does not count', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const result = world.run([request('TAK-0001', 'te testen', '2026-12-22T08:01:00+00:00')]);
  assert.strictEqual(result.code, 3);
  assert.match(result.text, /changed on develop/);
});

test('label akkoord is no approval; done without approval and unknown block; a test round covers them', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een (TAK-0001, TAK-0002, TAK-0003)', '');
  const result = world.run([request('TAK-0001', 'akkoord'), request('TAK-0002', 'klaar')]);
  assert.match(result.text, /TAK-0001: status accepted: not offered/);
  assert.match(result.text, /TAK-0002: done without an approval/);
  assert.match(result.text, /TAK-0003: status unknown/);
  const title = 'Test round (covers TAK-0001, TAK-0002, TAK-0003)';
  const covered = [request('TAK-0001', 'te testen'), request('TAK-0002', 'klaar'), request('TAK-0003', 'klaar')];
  assert.strictEqual(world.run([...covered, request('TAK-0009', 'te testen', undefined, { title })]).code, 3);
  assert.match(world.run([...covered, request('TAK-0009', 'te testen', LATER, { title })]).text, /APPROVED TAK-0002 by Tester via TAK-0009[\s\S]*READY/);
});

test('an approved test round does not release a melding that is rejected, in build, asked about, sent back or unknown', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const round = request('TAK-0009', 'te testen', LATER, { title: 'Test round (covers TAK-0001)' });
  for (const [status, reason] of [['afgewezen', /REVERT TAK-0001: rejected/], ['in bouw', /status building/], ['vraag open', /status question/], ['akkoord', /status accepted/]]) {
    const result = world.run([round, request('TAK-0001', status)], true);
    assert.strictEqual(result.code, 3, status);
    assert.match(result.text, reason);
  }
  // Rejected meldingen are not in the list of open requests: without its own answer nobody knows.
  assert.match(world.run([round], true).text, /TAK-0001: status unknown/);
  assert.deepStrictEqual(world.writes, []);
  assert.strictEqual(world.run([round, request('TAK-0001', 'te testen')]).code, 0);
});

/**
 * A fragment that was edited on develop after its release was frozen. Master released the first text and came back into
 * develop later, without the file; the commit in between (`older`) conflicts with master on it.
 * @param {object} [back] Files of develop at the merge back, other than those of master.
 * @returns {object} The world, with `older` = that commit.
 */
function afterRelease(back = {}) {
  const world = makeWorld();
  world.commit('develop', { 'changes/x.md': 'first' }, 'Een', 'Melding: TAK-0001');
  world.merge('master', 'develop', 'Release');
  world.older = world.commit('develop', { 'changes/x.md': 'first and more', 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  world.commit('develop', { 'e.txt': 'e' }, 'Drie', 'Melding: TAK-0003');
  world.commit('master', { VERSION: '1.0.1\n', 'changes/x.md': null }, 'Release 1.0.1 [skip ci]');
  world.git('checkout', '-q', 'develop');
  assert.throws(() => world.git('merge', '-q', '--no-ff', '-m', 'Merge master 1.0.1 into develop', 'master'));
  world.git('rm', '-q', 'changes/x.md');
  world.commit('develop', back, 'Merge master 1.0.1 into develop');
  return world;
}

test('a fragment develop dropped after its release does not stop an older commit: the branch gets a merge of master', () => {
  const world = afterRelease();
  const requests = [request('TAK-0002', 'te testen', LATER), request('TAK-0003', 'te testen')];
  const opened = world.run(requests, true);
  assert.match(opened.text, /PARTIAL: 1 of 2[\s\S]*RELEASE PR OPENED/);
  assert.match(world.writes[0][2].body, /Weggelaten releasenotes[\s\S]*changes\/x\.md/);
  const release = world.pushed();
  assert.deepStrictEqual(world.git('show', '-s', '--format=%P', release).split(' '), [world.older, world.git('rev-parse', 'master')]);
  assert.strictEqual(world.git('diff', '--name-only', 'master', release), 'd.txt');
  // A run that stopped after the push makes the same commit, and the next run accepts the open pull request.
  world.run(requests, true);
  assert.strictEqual(world.git('ls-remote', 'origin', 'refs/heads/release/*').split('\n').length, 1);
  world.open.push({ number: 5, html_url: 'https://github.test/5', labels: [{ name: 'geen-releasenotes' }], auto_merge: {}, head: { ref: 'release/x', sha: release, repo: { full_name: 'danieldh00/aquatech' } } });
  const next = world.run(requests, true);
  assert.strictEqual(next.code, 0);
  assert.match(next.text, /RELEASE PR OPEN: /);
  assert.doesNotMatch(next.text, /NO MELDING/);
});

test('a fragment develop still has, or a conflict on another file, stays a conflict', () => {
  const requests = [request('TAK-0002', 'te testen', LATER), request('TAK-0003', 'te testen')];
  const notes = afterRelease({ 'changes/x.md': 'more' });
  assert.match(notes.run(requests, true).text, /BLOCKED/);
  assert.deepStrictEqual(notes.writes, []);
  const code = afterRelease();
  code.commit('master', { 'd.txt': 'left' }, 'Hotfix');
  assert.match(code.run(requests, true).text, /BLOCKED/);
  assert.deepStrictEqual(code.writes, []);
});

test('rejected, or not good for more than a working day, asks for a revert; a waiting tester does not', () => {
  assert.strictEqual(tool.addWorkingDay(new Date('2026-12-18T10:00:00Z')).toISOString(), '2026-12-21T10:00:00.000Z');
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een (TAK-0001, TAK-0002, TAK-0003)', '');
  const old = { updated_at: '2026-12-18T10:00:00+00:00' };
  const { text } = world.run([request('TAK-0001', 'afgewezen'), request('TAK-0002', 'akkoord', undefined, old), request('TAK-0003', 'te testen', undefined, old)]);
  assert.match(text, /REVERT TAK-0001[\s\S]*REVERT TAK-0002[\s\S]*WAITS TAK-0003/);
});

test('a revert cancels its change; the executed migration stays and is listed', () => {
  const world = makeWorld();
  const migration = 'backend/database/migrations/0700_x.php';
  const bad = world.commit('develop', { 'b.txt': '1\n2\nX\n4\n5\n6\n7\n8\n9\n', [migration]: 'm' }, 'Fout', 'Melding: TAK-0001');
  world.commit('develop', { 'b.txt': '1\n2\nX\n4\n5\n6\n7\n8\nY\n' }, 'Goed', 'Melding: TAK-0002');
  world.commit('develop', { 'b.txt': '1\n2\n3\n4\n5\n6\n7\n8\nY\n' }, `Terug\n\nThis reverts commit ${bad}.`, 'Melding: TAK-0001');
  const result = world.run([request('TAK-0002', 'te testen', LATER)], true);
  assert.strictEqual(result.code, 0);
  assert.doesNotMatch(result.text, /TAK-0001/);
  assert.match(world.writes[0][2].body, /Achtergebleven migraties[\s\S]*0700_x\.php/);
});

test('a revert that brings its own migration still needs approval; one that removes the migration cancels', () => {
  const dir = 'backend/database/migrations/';
  for (const [extra, code] of [[{ [`${dir}0701_drop.php`]: 'd' }, 3], [{ [`${dir}0700_x.php`]: 'edited' }, 3], [{ [`${dir}0700_x.php`]: null }, 0]]) {
    const world = makeWorld();
    const bad = world.commit('develop', { 'c.txt': 'c', [`${dir}0700_x.php`]: 'm' }, 'Fout', 'Melding: TAK-0001');
    world.commit('develop', { 'c.txt': null, ...extra }, `Terug\n\nThis reverts commit ${bad}.`, 'Melding: TAK-0001');
    assert.strictEqual(world.run([request('TAK-0001', 'akkoord')]).code, code);
  }
});

test('a follow-up that only puts a file back to master also outdates the approval', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c', 'd.txt': 'd' }, 'Een', 'Melding: TAK-0001'); // 08:02
  world.wait(40);
  world.commit('develop', { 'c.txt': null }, 'Herstel', 'Melding: TAK-0001'); // 08:43
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', '2026-12-22T08:40:00+00:00')]).code, 3);
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', LATER)]).code, 0);
});

test('an approval right after the change counts, one left on a melding that is not in testing does not', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001'); // 08:02
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', '2026-12-22T08:03:00+00:00')]).code, 0);
  for (const status of ['afgewezen', 'in bouw', 'vraag open']) assert.strictEqual(world.run([request('TAK-0001', status, LATER)]).code, 3);
});

test('a person approved a round from before the change: set testing again', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001'); // 08:02
  const offered = (...moments) => ({ comments: moments.map((moment) => ({ kind: 'status', body: 'Status: PR open → te testen.', created_at: moment })) });
  const early = '2026-12-22T08:00:00+00:00';
  assert.match(world.run([request('TAK-0001', 'te testen', LATER, offered(early))]).text, /BLOCKED: TAK-0001: approved by a person, but not set to testing after/);
  assert.match(world.run([request('TAK-0001', 'te testen', LATER, offered())]).text, /BLOCKED/);
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', LATER, offered('2026-12-22T10:00:00+00:00', early))]).code, 0);
  // A comment that only says so is not the status change.
  const talk = { comments: [{ kind: 'comment', body: 'Status: PR open → te testen.', created_at: LATER }] };
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', LATER, talk)]).code, 3);
});

test('an approval by Claude counts only for a tested commit that has the last change', () => {
  const world = makeWorld();
  const first = world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const last = world.commit('develop', { 'c.txt': 'c2' }, 'Herstel', 'Melding: TAK-0001');
  const newer = world.commit('develop', { 'd.txt': 'd' }, 'Techniek', '');
  world.git('checkout', '-q', '-b', 'side', first);
  const branch = world.commit('side', { 'c.txt': 'c2' }, 'Herstel op de eigen branch');
  const approved = (body, extra = {}) => request('TAK-0001', 'te testen', LATER, {
    approval: { state: 'approved', approved_by: 'Tester', approved_at: LATER, approved_via: 'mcp', test_report_comment_id: 'r1' },
    comments: [{ id: 'r0', kind: 'comment', body: `Geteste commit: \`${newer}\`` }, { id: 'r1', kind: 'comment', body }], ...extra,
  });
  const report = (sha) => `Getest.\n\nGeteste commit: \`${sha}\``;
  for (const sha of [last, newer, last.slice(0, 8)]) assert.strictEqual(world.run([approved(report(sha))]).code, 0, sha);
  for (const sha of [first, branch, 'f'.repeat(40)]) assert.match(world.run([approved(report(sha))]).text, /BLOCKED: TAK-0001: tested on \w+, which does not have/, sha);
  assert.match(world.run([approved('Getest.')]).text, /names no tested commit/);
  // The last one counts: the dashboard adds it below the text of the report.
  assert.strictEqual(world.run([approved(`${report(last)}\n\n${report(first)}`)]).code, 3);
});

test('the list alone does not say what was tested: the gate asks for the get-request answer and closes nothing', () => {
  const world = makeWorld();
  const head = world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const listed = request('TAK-0001', 'te testen', LATER, { comments: 2 });
  assert.match(world.run([listed], true).text, /BLOCKED: TAK-0001: status unknown: .*get-request answer of TAK-0001/);
  // In either order the conversation is kept, as long as it belongs to the same approval.
  const full = request('TAK-0001', 'te testen', LATER);
  assert.strictEqual(world.run([listed, full]).code, 0);
  assert.strictEqual(world.run([full, listed]).code, 0);
  assert.strictEqual(world.run([request('TAK-0001', 'te testen', '2026-12-22T10:00:00+00:00'), listed]).code, 3);
  world.open.push({ number: 5, html_url: 'https://github.test/5', labels: [], auto_merge: {}, head: { ref: 'release/x', sha: head, repo: { full_name: 'danieldh00/aquatech' } } });
  assert.match(world.run([listed], true).text, /UNDECIDED RELEASE PR/);
  assert.deepStrictEqual(world.writes, []);
  // The same for a test round.
  const round = request('TAK-0009', 'te testen', LATER, { title: 'Test round (covers TAK-0001)', comments: 1 });
  assert.match(world.run([round, request('TAK-0001', 'te testen')]).text, /get-request answer of TAK-0009/);
});

test('a commit that only claims to be a revert still needs approval', () => {
  const world = makeWorld();
  const bad = world.commit('develop', { 'c.txt': 'c' }, 'Fout', 'Melding: TAK-0001');
  world.commit('develop', { 'c.txt': 'half' }, `Terug\n\nThis reverts commit ${bad}.`, 'Melding: TAK-0001');
  assert.strictEqual(world.run([request('TAK-0001', 'akkoord')]).code, 3);
});

test('a hotfix on both branches and the merge back of master are no changes; a tampered merge back is', () => {
  const world = makeWorld();
  world.commit('master', { 'a.txt': 'fix\n', 'changes/h.md': 'x' }, 'Hotfix', 'Melding: TAK-0001');
  world.commit('develop', { 'a.txt': 'fix\n' }, 'Hotfix develop', 'Melding: TAK-0001');
  assert.match(world.run([]).text, /NOTHING TO RELEASE/);
  world.merge('develop', 'master', 'Merge master back');
  assert.match(world.run([]).text, /NOTHING TO RELEASE/);
  world.commit('master', { 'a.txt': 'fix 2\n' }, 'Hotfix 2');
  world.merge('develop', 'master', 'Merge master back');
  fs.writeFileSync(path.join(world.cwd, 'smuggled.txt'), 'x');
  world.git('add', '-A');
  world.git('commit', '-q', '--amend', '--no-edit');
  assert.match(world.run([]).text, /NO MELDING Merge master back/);
});

test('workflow files: auto-merge too, listed in the PR; claude-review.yml or a conflict blocks', () => {
  const world = makeWorld();
  world.commit('develop', { '.github/workflows/x.yml': 'x' }, 'CI', '');
  assert.match(world.run([], true).text, /RELEASE PR OPENED.*auto-merge on/);
  assert.match(world.writes[0][2].body, /Workflow-bestanden[\s\S]*x\.yml/);
  assert.match(world.writes.at(-1)[1], /auto_merge$/);
  world.commit('develop', { '.github/workflows/claude-review.yml': 'x' }, 'Review', '');
  assert.match(world.run([]).text, /BLOCKED: .*reviews cannot run/);
  world.commit('master', { '.github/workflows/claude-review.yml': 'x' }, 'Review');
  assert.strictEqual(world.run([]).code, 0);
  world.commit('master', { 'a.txt': 'left\n' }, 'x');
  world.commit('develop', { 'a.txt': 'right\n' }, 'y', '');
  assert.match(world.run([]).text, /conflicts with master/);
});

test('an open release PR is checked on its own commit and closed when it loses its approval', () => {
  const world = makeWorld();
  const head = world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  world.commit('develop', { 'd.txt': 'd' }, 'Twee', 'Melding: TAK-0002');
  world.open.push({ number: 5, auto_merge: {}, labels: [{ name: 'geen-releasenotes' }], html_url: 'https://github.test/5', head: { ref: 'release/x', sha: head, repo: { full_name: 'danieldh00/Aquatech' } } });
  assert.match(world.run([request('TAK-0001', 'te testen', LATER)], true).text, /RELEASE PR OPEN/);
  assert.deepStrictEqual(world.writes, []);
  assert.match(world.run([], true).text, /UNDECIDED/);
  assert.deepStrictEqual(world.writes, []);
  assert.strictEqual(world.run([request('TAK-0001', 'akkoord')], true).code, 3);
  assert.deepStrictEqual(world.writes, [['PATCH', 'pulls/5', { state: 'closed' }]]);
});

test('a release PR whose auto-merge call failed is reported and repaired by the next run; a draft is left alone', () => {
  const world = makeWorld();
  const head = world.commit('develop', { 'c.txt': 'c' }, 'Techniek', '');
  const pull = { number: 5, html_url: 'https://github.test/5', labels: [], auto_merge: null, head: { ref: 'release/x', sha: head, repo: { full_name: 'danieldh00/aquatech' } } };
  world.open.push(pull);
  const dry = world.run([]);
  assert.strictEqual(dry.code, 3);
  assert.match(dry.text, /INCOMPLETE: .* misses label and auto-merge/);
  assert.deepStrictEqual(world.writes, []);
  pull.draft = true;
  assert.match(world.run([], true).text, /ON HOLD/);
  world.pulls[0].body = 'Melding: TAK-0001';
  assert.match(world.run([request('TAK-0001', 'te testen')], true).text, /ON HOLD.*blocked: TAK-0001/);
  assert.deepStrictEqual(world.writes, []);
  world.pulls[0].body = '';
  pull.draft = false;
  assert.strictEqual(world.run([], true).code, 0);
  assert.deepStrictEqual(world.writes.map(([, endpoint]) => endpoint), ['issues/5/labels', 'pulls/5/ccr/auto_merge']);
  // All checks are already green (after a hold): GitHub refuses auto-merge, so this exact commit is merged. Another refusal is an error.
  world.refuse = 'gh: Pull request Pull request is in clean status (HTTP 422)';
  const merged = world.run([], true);
  assert.strictEqual(merged.code, 0);
  assert.match(merged.text, /RELEASE PR MERGED: https/);
  assert.doesNotMatch(merged.text, /RELEASE PR OPEN/);
  assert.deepStrictEqual(world.writes.at(-1), ['PUT', 'pulls/5/merge', { merge_method: 'merge', sha: head }]);
  world.refuse = 'gh: Pull request is in unstable status (HTTP 422)';
  assert.throws(() => world.run([], true), /unstable/);
  assert.match(world.writes.at(-1)[1], /auto_merge$/);
});

test('a frozen release PR is replaced when develop has a later fix or revert of what is in it', () => {
  const world = makeWorld();
  const head = world.commit('develop', { 'c.txt': 'c' }, 'Een', 'Melding: TAK-0001');
  const pull = { number: 5, html_url: 'https://github.test/5', draft: true, labels: [], auto_merge: null, head: { ref: 'release/x', sha: head, repo: { full_name: 'danieldh00/aquatech' } } };
  world.open.push(pull);
  world.commit('develop', { 'c.txt': 'fixed' }, 'Herstel', 'Melding: TAK-0001');
  const approved = [request('TAK-0001', 'te testen', LATER)];
  assert.match(world.run(approved, true).text, /ON HOLD.*changed on develop after this release PR/);
  pull.draft = false;
  assert.match(world.run(approved, true).text, /CLOSED RELEASE PR/);
  assert.deepStrictEqual(world.writes, [['PATCH', 'pulls/5', { state: 'closed' }]]);
  world.open.length = 0;
  assert.match(world.run(approved, true).text, /RELEASE PR OPENED/);
  assert.strictEqual(world.released(), world.git('rev-parse', 'develop'));

  for (const back of [{ 'c.txt': null, 'd.txt': null }, { 'c.txt': 'inexact' }, { 'c.txt': null }]) { // exact, inexact, partial
    const other = makeWorld();
    const technical = other.commit('develop', { 'c.txt': 'c', 'd.txt': 'd' }, 'Techniek', '');
    other.commit('develop', back, `Terug\n\nThis reverts commit ${technical}.`, '');
    other.open.push({ ...pull, head: { ...pull.head, sha: technical } });
    assert.match(other.run([], true).text, /CLOSED.*Techniek: reverted on develop/);
  }
});

test('after the release the approved meldingen get the version; a failed smoke test is reported', () => {
  const world = makeWorld();
  world.commit('develop', { 'c.txt': 'c', 'changes/c.md': 'x' }, 'Een', 'Melding: TAK-0001');
  const merged = world.merge('master', 'develop', 'Release');
  world.closed.push({ merged_at: '2026-12-22T11:30:00Z', merge_commit_sha: merged, body: '<!-- release-codes: TAK-0001 -->', head: { ref: 'release/x' } });
  world.issues.push({ html_url: 'https://github.test/7' });
  const requests = [request('TAK-0001', 'te testen', LATER)];
  assert.match(world.run(requests).text, /RELEASED TAK-0001, waits for its version/);
  world.commit('master', { VERSION: '1.0.1\n', 'changes/c.md': null }, 'Release 1.0.1 [skip ci]');
  const { text } = world.run(requests);
  assert.match(text, /SET DONE TAK-0001 version 1\.0\.1/);
  assert.match(text, /SMOKE TEST FAILED: https:\/\/github.test\/7/);
  assert.match(text, /NOTE master is not merged back/);
});

test('a truncated or foreign answer is refused', () => {
  assert.throws(() => tool.readApprovals([{ requests: [], truncated: true }]), /truncated/);
  assert.throws(() => tool.readApprovals([{ x: 1 }]), /no answer/);
});
