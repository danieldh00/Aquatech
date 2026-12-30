#!/usr/bin/env node
/**
 * Release gate develop -> master (ADR 0169, Melding: TAK-0348). Lists what is on develop and not on master, checks that
 * every melding in it is approved in the dashboard after its last change, and with --open opens one release pull request
 * from a branch frozen on exactly the checked commit (plus a merge of master), with auto-merge (merge commit). While newer meldingen still wait, it
 * takes the approved oldest part of develop (Melding: TAK-0375). It never merges by itself: the
 * required checks and both Claude reviews decide that. Run by the hourly run; runbook: docs/release-develop-master.md.
 *
 * An approval counts when the test saw the last change: Claude's report names a commit of develop that has it, and for a
 * person the melding was set to testing after it (Melding: TAK-0599). There is no fixed waiting time.
 *
 * Usage: node scripts/release/release-gate.js --approvals <file.json> [--approvals <file.json>] [--open]
 *   --approvals  raw JSON answer of the dashboard tools list-open-requests or get-request (repeatable)
 *   --open       act: open the release PR, or close an open one that lost its approval. Without it nothing is written.
 * Exit code: 0 = nothing to do or released/ready, 3 = blocked (the reasons are printed), 1 = error.
 */
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const REPO_ROOT = path.resolve(__dirname, '..', '..');
const REPOSITORY = 'danieldh00/aquatech';
const BRANCH_PREFIX = 'release/';
const WORKFLOWS = '.github/workflows/';
/** The review action refuses to run when this file differs from master, so a release with it can never turn green. */
const REVIEW_WORKFLOW = '.github/workflows/claude-review.yml';
const MIGRATIONS = 'backend/database/migrations/';
const NO_NOTES_LABEL = 'geen-releasenotes';
const FRAGMENT = /^changes\/(?!README\.md$)[^/]+\.md$/i;
/** Labels the dashboard shows for a status, mapped to the status keys its tools accept. */
const STATUS_KEYS = {
  akkoord: 'accepted', 'vraag open': 'question', 'in bouw': 'building', 'pr open': 'pr_open', 'te testen': 'testing', klaar: 'done', afgewezen: 'rejected',
};

/**
 * All melding codes in a text, without duplicates.
 * @param {string} text Any text.
 * @returns {string[]} Codes such as TAK-0348.
 */
function codesIn(text) {
  return [...new Set(String(text || '').match(/\bTAK-\d{4,}\b/g) || [])];
}

/**
 * The meldingen a change belongs to: every code in the title and on a line that starts with "Melding:". A code mentioned
 * elsewhere in the text is only a reference.
 * @param {string} title First line of the commit or title of the pull request.
 * @param {string} body The rest of the text.
 * @returns {string[]} Codes.
 */
function meldingCodes(title, body) {
  const lines = String(body || '').split(/\r?\n/).filter((line) => /^[\s*_>-]*melding(?:en)?\b[\s*_]*:/i.test(line));
  return codesIn([title, ...lines].join('\n'));
}

/**
 * What was tested, read from the conversation of a melding. Only get-request has it; the list gives a number of comments.
 * @param {object} request A melding from an answer.
 * @returns {?{testedCommit: ?string, offeredAt: ?string}} The commit in the report of the approval and the last time the
 *   melding was set to testing; null when the answer has no conversation.
 */
function readTest(request) {
  if (!Array.isArray(request.comments)) return null;
  const report = request.comments.find((comment) => comment.id && comment.id === (request.approval || {}).test_report_comment_id);
  // The dashboard puts the commit at the end, below the text of the report.
  const commits = [...String((report || {}).body || '').matchAll(/^Geteste commit: `([0-9a-f]{7,40})`/gim)];
  const offers = request.comments.filter((comment) => comment.kind === 'status' && /→ te testen\.$/i.test(comment.body)).map((comment) => comment.created_at);
  return {
    testedCommit: commits.length ? commits.at(-1)[1] : null,
    offeredAt: offers.sort((a, b) => new Date(a) - new Date(b)).at(-1) || null,
  };
}

/**
 * Reads the answers of the dashboard tools into one record per melding.
 * @param {object[]} answers Parsed answers of list-open-requests ({requests: []}) and get-request ({request: {}}).
 * @returns {Map<string, {code: string, title: string, status: string, updatedAt: string, state: ?string, approvedBy: ?string, approvedAt: ?string, approvedVia: ?string, test: ?object}>} Per code.
 */
function readApprovals(answers) {
  const records = new Map();
  for (const answer of answers) {
    const requests = answer.requests || (answer.request && [answer.request]);
    if (!Array.isArray(requests)) throw new Error('an approvals file is no answer of list-open-requests or get-request');
    if (answer.truncated) throw new Error('the list of requests is truncated; read it with a filter (status testing)');
    for (const request of requests) {
      const label = String(request.status || '').toLowerCase();
      const approval = request.approval || {};
      const earlier = records.get(request.code);
      // The list may come after the answer with the conversation; that conversation still belongs to the same approval.
      const known = earlier && earlier.approvedAt === (approval.approved_at || null) ? earlier.test : null;
      records.set(request.code, {
        code: request.code,
        title: request.title || '',
        status: STATUS_KEYS[label] || label,
        updatedAt: request.updated_at,
        state: approval.state || null,
        approvedBy: approval.approved_by || null,
        approvedAt: approval.approved_at || null,
        approvedVia: approval.approved_via || null,
        test: readTest(request) || known,
      });
    }
  }
  return records;
}

/**
 * The moment one working day (Monday to Friday) after a given moment.
 * @param {Date} from Start.
 * @returns {Date} The same time on the next working day.
 */
function addWorkingDay(from) {
  const result = new Date(from);
  do result.setUTCDate(result.getUTCDate() + 1); while ([0, 6].includes(result.getUTCDay()));
  return result;
}

/**
 * The changes a test-round melding stands for, named in its title: "... (covers TAK-0001, TAK-0002)".
 * @param {{title: string}} record The melding.
 * @returns {string[]} Their codes, empty for an ordinary melding.
 */
function coveredBy(record) {
  return codesIn((/\bcovers\b(.*)$/i.exec(record.title) || [])[1]);
}

/**
 * Why an approval does not count for the last change of a melding.
 * @param {object} record An approved melding or test round.
 * @param {{sha: string, date: Date}} change The last change on develop.
 * @param {function(string, string): boolean} contains Whether a tested commit (first) has a commit of develop (second).
 * @returns {?{reason: string, unknown?: boolean}} The reason, null when the approval counts.
 */
function testProblem(record, change, contains) {
  if (!(new Date(record.approvedAt || NaN) > change.date)) {
    return { reason: `approved at ${record.approvedAt}, but changed on develop at ${change.date.toISOString()}: set testing again` };
  }
  // Starts like the other missing answer: the release run then adds the get-request answer.
  if (!record.test) return { unknown: true, reason: `status unknown: the list does not say what was tested; add the get-request answer of ${record.code} as an extra --approvals file` };
  if (record.approvedVia === 'dashboard') {
    // A person tests on the development environment; the builder sets testing once that runs the change.
    return new Date(record.test.offeredAt || NaN) > change.date ? null : { reason: `approved by a person, but not set to testing after the change on develop at ${change.date.toISOString()}: set testing again` };
  }
  const { testedCommit } = record.test;
  if (!testedCommit) return { reason: 'the test report names no tested commit: set testing again and approve with tested_commit' };
  return contains(testedCommit, change.sha) ? null : { reason: `tested on ${testedCommit}, which does not have ${change.sha.slice(0, 9)} of develop: test a commit of develop that has it and set testing again` };
}

/**
 * Judges one melding.
 * @param {string} code The melding.
 * @param {{sha: string, date: Date}} change Its last change on develop.
 * @param {Map<string, object>} approvals Result of readApprovals.
 * @param {Date} now The current moment.
 * @param {function(string, string): boolean} contains Whether a tested commit (first) has a commit of develop (second).
 * @returns {{approved: boolean, by?: string, via?: string, reason?: string, unknown?: boolean, revert?: boolean}} The verdict.
 */
function judge(code, change, approvals, now, contains) {
  const own = approvals.get(code);
  // Before the rounds: the list of open requests leaves rejected meldingen out, so unknown can mean rejected.
  if (!own) return { approved: false, unknown: true, reason: 'status unknown: add its get-request answer as an extra --approvals file' };
  // The status too: an approval left on a melding that is rejected or being rebuilt does not count.
  const isApproved = (record) => record.state === 'approved' && ['testing', 'done'].includes(record.status);
  const problem = isApproved(own) ? testProblem(own, change, contains) : null;
  if (isApproved(own) && !problem) return { approved: true, by: own.approvedBy };
  // A round says nothing about a melding that is rejected, being rebuilt or has an open question (Melding: TAK-0396).
  let undecided = null;
  for (const round of ['testing', 'done'].includes(own.status) ? approvals.values() : []) {
    if (!coveredBy(round).includes(code) || !isApproved(round)) continue;
    const doubt = testProblem(round, change, contains);
    if (!doubt) return { approved: true, by: round.approvedBy, via: round.code };
    if (doubt.unknown) undecided = doubt;
  }
  if (undecided || problem) return { approved: false, ...(undecided || problem) };
  if (own.status === 'testing') return { approved: false, reason: 'waits for the tester' };
  if (own.status === 'done') return { approved: false, reason: 'done without an approval: test it through a test-round melding' };
  if (own.status === 'rejected') return { approved: false, revert: true, reason: 'rejected: revert it from develop' };
  const overdue = now > addWorkingDay(new Date(own.updatedAt));
  return { approved: false, revert: overdue, reason: `status ${own.status}${overdue ? ' for more than 1 working day: revert it from develop' : ': not offered for testing or not good yet'}` };
}

/**
 * Makes the gate on a git repository and the GitHub API.
 * @param {{cwd: string, api: function(string, object=): any, now?: Date, base?: string, develop?: string}} options Folder, API call (path, {method, body}), clock, refs of both branches.
 * @returns {object} The functions of the gate.
 */
function createGate({ cwd, api, now = new Date(), base = 'origin/master', develop = 'origin/develop' }) {
  const git = (args, input, env) => execFileSync('git', args, { cwd, encoding: 'utf8', input, maxBuffer: 1 << 28, stdio: ['pipe', 'pipe', 'pipe'], env: { ...process.env, ...env } });
  const pulls = new Map();
  /** The merged pull requests of a commit; asked once per run, because several commits of develop may be evaluated. */
  const pullsOf = (sha) => { if (!pulls.has(sha)) pulls.set(sha, api(`repos/${REPOSITORY}/commits/${sha}/pulls`)); return pulls.get(sha); };
  const lines = (...args) => git(args).split('\n').filter(Boolean);
  const isAncestor = (older, newer) => { try { git(['merge-base', '--is-ancestor', older, newer]); return true; } catch (error) { if (error.status === 1) return false; throw error; } };

  /** Whether the commit of a test report has a commit of develop. A commit git does not know, such as one of a removed branch, has not. */
  const contains = (tested, sha) => {
    let commit;
    try { commit = git(['rev-parse', '--verify', '--quiet', `${tested}^{commit}`]).trim(); } catch (error) { if (error.status !== 1 && error.status !== 128) throw error; return false; }
    return isAncestor(sha, commit);
  };

  /**
   * Whether a changes/ fragment is finished: master released and removed it, and develop dropped it too when master came back.
   * @param {string} file Path of the fragment.
   * @returns {boolean} True when an older commit of develop may lose it as well.
   */
  function isFinishedFragment(file) {
    return FRAGMENT.test(file) && !lines('ls-tree', base, '--', file).length && !lines('ls-tree', develop, '--', file).length
      && lines('log', '-1', '--first-parent', '--diff-filter=D', '--format=%H', base, '--', file).length > 0;
  }

  /**
   * Merges two commits without touching the working tree. A commit from before the last merge of master into develop can
   * conflict on a fragment that was edited after its release; only that conflict is solved, the way develop did: without it.
   * @param {string} ours First parent.
   * @param {string} theirs Second parent.
   * @returns {?{tree: string, dropped: string[]}} The tree of the merge and the fragments that had to go, null on a conflict.
   */
  function mergeTree(ours, theirs) {
    let output;
    try { return { tree: git(['merge-tree', '--write-tree', ours, theirs]).trim(), dropped: [] }; } catch (error) { if (error.status !== 1) throw error; output = error.stdout; }
    const [info] = output.split('\n\n');
    const [tree, ...entries] = info.split('\n').filter(Boolean);
    const files = [...new Set(entries.map((entry) => entry.slice(entry.indexOf('\t') + 1)))];
    if (!files.length || !files.every(isFinishedFragment)) return null;
    const kept = git(['ls-tree', '-r', '-z', '--full-tree', tree]).split('\0').filter((entry) => entry && !files.includes(entry.slice(entry.indexOf('\t') + 1)));
    const folder = fs.mkdtempSync(path.join(os.tmpdir(), 'release-gate-index-'));
    try {
      const env = { GIT_INDEX_FILE: path.join(folder, 'index') };
      git(['update-index', '-z', '--index-info'], `${kept.join('\0')}\0`, env);
      return { tree: git(['write-tree'], undefined, env).trim(), dropped: files };
    } finally {
      fs.rmSync(folder, { recursive: true });
    }
  }

  /**
   * Fingerprint of the change between two commits, migrations excluded (an executed migration stays after a revert).
   * @param {string} from Old side.
   * @param {string} to New side.
   * @returns {string} The patch-id, empty without a difference.
   */
  function patchId(from, to) {
    const patch = git(['diff', '-U0', '--no-renames', '--binary', '--full-index', from, to, '--', '.', `:(exclude)${MIGRATIONS}`]);
    return patch ? git(['patch-id', '--stable'], patch).split(' ')[0] : '';
  }

  /**
   * Whether a revert leaves the migrations alone or puts them back as they were; a new or edited one needs its own approval.
   * @param {object} revert The reverting commit.
   * @param {object} original The commit it reverts.
   * @returns {boolean} True when every migration it touches equals the state before the original.
   */
  function restoresMigrations(revert, original) {
    const content = (ref, file) => git(['ls-tree', ref, '--', file]);
    return revert.files.filter((file) => file.startsWith(MIGRATIONS)).every((file) => original.files.includes(file) && content(revert.sha, file) === content(original.parent, file));
  }

  /**
   * What a commit brings to master, read from develop's own line of merges.
   * @param {string} head Commit to release.
   * @returns {{all: object[], changes: object[], leftovers: string[]}} Every commit, those that still change master (oldest first), and migrations that stay behind after a revert.
   */
  function readChanges(head) {
    const commits = lines('rev-list', '--first-parent', '--reverse', `${base}..${head}`).map((sha) => {
      const [parents, date, ...message] = git(['show', '-s', '--format=%P%n%cI%n%B', sha]).split('\n');
      const [parent, second] = parents.split(' ');
      return { sha, parent, second, date: new Date(date), title: message[0], body: message.slice(1).join('\n'), files: lines('diff', '--name-only', '--no-renames', parent, sha) };
    });
    const differs = new Set(lines('diff', '--name-only', '--no-renames', base, head));
    // master merged back into develop by release.yml: only skipped when it is exactly the automatic merge. The same for the merge
    // commit that open() puts on a release branch.
    const isMergeBack = (commit) => commit.second && isAncestor(commit.second, base) && (mergeTree(commit.parent, commit.second) || {}).tree === git(['rev-parse', `${commit.sha}^{tree}`]).trim();
    const own = commits.filter((commit) => !isMergeBack(commit));
    // Without a file that differs, master already has it (a hotfix brought to both).
    let live = own.filter((commit) => commit.files.some((file) => differs.has(file)));
    const leftovers = [];
    const targets = (commit) => [...commit.body.matchAll(/This reverts commit ([0-9a-f]{40})/g)].map((match) => match[1]);
    for (const revert of live.filter((commit) => targets(commit).length === 1)) {
      const original = live.find((commit) => commit.sha === targets(revert)[0] && !targets(commit).length);
      if (!original || !restoresMigrations(revert, original) || patchId(original.sha, original.parent) !== patchId(revert.parent, revert.sha)) continue;
      leftovers.push(...original.files.filter((file) => file.startsWith(MIGRATIONS) && differs.has(file)));
      live = live.filter((commit) => commit !== original && commit !== revert);
    }
    const all = own.map((commit) => {
      // Throws when GitHub does not answer: a change whose pull request is unknown must not pass as work without a melding.
      const pull = pullsOf(commit.sha).find((candidate) => candidate.merge_commit_sha === commit.sha);
      const codes = [...new Set([...meldingCodes(commit.title, commit.body), ...(pull ? meldingCodes(pull.title, pull.body) : [])])];
      return { sha: commit.sha, date: commit.date, title: commit.title, pull: pull ? pull.number : null, reverts: targets(commit), codes, mentions: codes.length ? [] : codesIn(`${commit.body}\n${pull ? pull.body : ''}`) };
    });
    const liveShas = new Set(live.map((commit) => commit.sha));
    return { all, changes: all.filter((change) => liveShas.has(change.sha)), leftovers };
  }

  /**
   * Decides whether a commit may go to master.
   * @param {string} head Commit to release.
   * @param {Map<string, object>} approvals Result of readApprovals.
   * @returns {object} The changes, the verdict per melding and the reasons that block (empty = may go).
   */
  function evaluate(head, approvals) {
    const { all, changes, leftovers } = readChanges(head);
    // Which meldingen are released follows from the live changes; when they last changed from every commit, also one that only put a file back.
    const released = new Set(changes.flatMap((change) => change.codes));
    const lastChange = new Map();
    for (const change of all) for (const code of change.codes.filter((entry) => released.has(entry))) {
      if (!lastChange.has(code) || change.date >= lastChange.get(code).date) lastChange.set(code, change);
    }
    const verdicts = [...lastChange].map(([code, change]) => ({ code, ...judge(code, change, approvals, now, contains) }));
    const blockers = verdicts.filter((verdict) => !verdict.approved).map((verdict) => `${verdict.code}: ${verdict.reason}`);
    const merge = mergeTree(base, head);
    const tree = merge && merge.tree;
    const files = tree ? lines('diff', '--name-only', '--no-renames', base, tree) : [];
    if (!tree) blockers.push('develop conflicts with master: merge master into develop first');
    if (files.includes(REVIEW_WORKFLOW)) blockers.push(`${REVIEW_WORKFLOW} differs from master, so the Claude reviews cannot run: the owner first merges that file to master in its own pull request`);
    return {
      head, all, changes, leftovers, verdicts, blockers,
      dropped: merge ? merge.dropped : [],
      mergedTree: tree, // open() puts it on the release branch as a commit of its own
      workflows: files.filter((file) => file.startsWith(WORKFLOWS)),
      hasNotes: tree ? lines('ls-tree', '--name-only', tree, 'changes/').some((file) => FRAGMENT.test(file)) : false,
    };
  }

  /**
   * Why an older commit of develop may not be released, looking at what came after it on develop.
   * @param {object} result Result of evaluate for the older commit.
   * @param {object} latest Result of evaluate for develop itself.
   * @returns {string[]} Reasons, empty when nothing later touches it.
   */
  function outdated(result, latest) {
    const codes = new Set(result.verdicts.map((verdict) => verdict.code));
    const later = latest.all.filter((change) => !isAncestor(change.sha, result.head));
    // An approval given for a later fix on develop says nothing about this older commit.
    const reasons = [...new Set(later.flatMap((change) => change.codes))].filter((code) => codes.has(code)).map((code) => `${code}: changed on develop after this release PR`);
    // An inexact revert keeps the original in the list, so its reference counts as well.
    const kept = new Set(latest.changes.map((change) => change.sha));
    const reverted = new Set(later.flatMap((change) => change.reverts));
    for (const change of result.changes) if (isAncestor(change.sha, latest.head) && (!kept.has(change.sha) || reverted.has(change.sha))) reasons.push(`${change.title}: reverted on develop after this release PR`);
    return reasons;
  }

  /**
   * The newest older commit of develop that may go to master while newer changes still wait.
   * @param {object} latest Result of evaluate for develop itself.
   * @param {Map<string, object>} approvals Result of readApprovals.
   * @returns {?object} Result of evaluate for that commit, null when there is none.
   */
  function approvedPart(latest, approvals) {
    const waiting = new Set(latest.verdicts.filter((verdict) => !verdict.approved).map((verdict) => verdict.code));
    const first = latest.changes.find((change) => change.codes.some((code) => waiting.has(code)));
    // Nothing waits: another blocker (a conflict, the review workflow) needs a person, not a smaller release.
    if (!first) return null;
    for (const sha of lines('rev-list', '--first-parent', `${base}..${first.sha}^1`)) {
      const result = evaluate(sha, approvals);
      // Without a melding nobody tested anything: technical work alone starts no partial release.
      if (!result.verdicts.length) return null;
      if (!result.blockers.length && !outdated(result, latest).length) return result;
    }
    return null;
  }

  /**
   * Text of the release pull request (Dutch: the owner reads it).
   * @param {object} result Result of evaluate.
   * @returns {{title: string, body: string}} Title and body.
   */
  function describe(result) {
    const line = (change) => `- ${change.title}${change.pull && !change.title.includes(`#${change.pull}`) ? ` (#${change.pull})` : ''}`;
    // Public repository: never the approver's name here, that stays in the dashboard.
    const approved = result.verdicts.map((verdict) => `- ${verdict.code}: akkoord${verdict.via ? ` via ${verdict.via}` : ''}`);
    const technical = result.changes.filter((change) => !change.codes.length).map((change) => `${line(change)}${change.mentions.length ? ` (noemt ${change.mentions.join(', ')})` : ''}`);
    const codes = [...new Set(result.verdicts.flatMap((verdict) => [verdict.code, verdict.via]).filter(Boolean))];
    const block = (heading, items) => (items.length ? `\n## ${heading}\n${items.join('\n')}\n` : '');
    const shown = result.verdicts.map((verdict) => verdict.code);
    return {
      title: `Release develop naar master${shown.length ? ` (${shown.slice(0, 6).join(', ')}${shown.length > 6 ? ' en meer' : ''})` : ''}`,
      body: `<!-- release-codes: ${codes.join(', ')} -->\nVastgezet op develop-commit ${result.head}. Mergen met een merge-commit, nooit squash (ADR 0169).\n`
        + block('Goedgekeurd in de test', approved)
        + block('Wijzigingen', result.changes.filter((change) => change.codes.length).map(line))
        + block('Zonder melding (technisch, niet apart getest)', technical)
        + block('Achtergebleven migraties van teruggedraaide wijzigingen', result.leftovers.map((file) => `- \`${file}\``))
        + block('Weggelaten releasenotes (al uitgebracht, op develop ook weg)', result.dropped.map((file) => `- \`${file}\``))
        + block('Workflow-bestanden', result.workflows.map((file) => `- \`${file}\``))
        + '\n---\n_Generated by [Claude Code](https://claude.ai/code)_\n',
    };
  }

  /**
   * The release pull request that is still open.
   * @returns {?object} The pull request.
   */
  function openRelease() {
    const pulls = api(`repos/${REPOSITORY}/pulls?state=open&base=master&per_page=100`);
    return pulls.find((pull) => pull.head.ref.startsWith(BRANCH_PREFIX) && pull.head.repo && pull.head.repo.full_name.toLowerCase() === REPOSITORY) || null;
  }

  /**
   * What an open release pull request still misses, for example because an earlier run stopped halfway.
   * @param {object} pull The pull request.
   * @param {object} result Result of evaluate.
   * @returns {string[]} Of 'label' and 'auto-merge'.
   */
  function missing(pull, result) {
    const steps = [];
    if (!result.hasNotes && !(pull.labels || []).some((label) => label.name === NO_NOTES_LABEL)) steps.push('label');
    if (!pull.auto_merge) steps.push('auto-merge');
    return steps;
  }

  /**
   * Adds the missing label and turns on auto-merge, or merges when every check is already green.
   * @param {object} pull The pull request.
   * @param {object} result Result of evaluate.
   * @returns {boolean} True when the pull request was merged at once.
   */
  function settle(pull, result) {
    const steps = missing(pull, result);
    if (steps.includes('label')) api(`repos/${REPOSITORY}/issues/${pull.number}/labels`, { method: 'POST', body: { labels: [NO_NOTES_LABEL] } });
    // REST has no public auto-merge call: this path exists only behind the GitHub proxy of the cloud sessions, where the hourly run runs.
    if (!steps.includes('auto-merge')) return false;
    try {
      api(`repos/${REPOSITORY}/pulls/${pull.number}/ccr/auto_merge`, { method: 'PUT', body: { merge_method: 'merge' } });
    } catch (error) {
      // GitHub refuses auto-merge when nothing is left to wait for ("clean status": every required check and review is green), for
      // example after a hold. Only then merge at once, and only this exact commit. Any other refusal stays an error.
      if (!/is in clean status/.test(`${error.message}`)) throw error;
      api(`repos/${REPOSITORY}/pulls/${pull.number}/merge`, { method: 'PUT', body: { merge_method: 'merge', sha: pull.head.sha } });
      return true;
    }
    return false;
  }

  /**
   * The commit to put on the release branch: always a merge of master on top of the checked commit, also when develop has
   * master already. GitHub counts checks per commit, so on the commit of develop itself the green checks of its push run would
   * let the pull request merge before its own runs are done (Melding: TAK-0452). It also leaves out what GitHub cannot merge by
   * itself. Name and date are fixed, so a run that stopped halfway makes the same commit again.
   * @param {object} result Result of evaluate without blockers.
   * @returns {string} The commit.
   */
  function releaseCommit(result) {
    const person = { NAME: 'github-actions[bot]', EMAIL: '41898282+github-actions[bot]@users.noreply.github.com', DATE: git(['show', '-s', '--format=%cI', base]).trim() };
    const env = Object.fromEntries(['AUTHOR', 'COMMITTER'].flatMap((role) => Object.entries(person).map(([key, value]) => [`GIT_${role}_${key}`, value])));
    return git(['commit-tree', result.mergedTree, '-p', result.head, '-p', base, '-m', 'Merge master into the release'], undefined, env).trim();
  }

  /**
   * Opens the release pull request on a branch that stays on the checked commit, so later merges into develop wait.
   * @param {object} result Result of evaluate without blockers.
   * @returns {{number: number, url: string, merged: boolean}} The pull request; merged when every check was already green.
   */
  function open(result) {
    const commit = releaseCommit(result);
    const branch = `${BRANCH_PREFIX}${now.toISOString().slice(0, 10)}-${commit.slice(0, 9)}`;
    // A plain push: the GitHub proxy of the cloud sessions refuses the REST call that makes a branch. Pushing again after a
    // run that stopped halfway changes nothing, because the name holds the commit.
    git(['push', '--quiet', 'origin', `${commit}:refs/heads/${branch}`]);
    const pull = api(`repos/${REPOSITORY}/pulls`, { method: 'POST', body: { ...describe(result), head: branch, base: 'master' } });
    const merged = settle(pull, result);
    return { number: pull.number, url: pull.html_url, merged };
  }

  /**
   * Meldingen of merged releases that the dashboard does not show as done yet.
   * @param {Map<string, object>} approvals Result of readApprovals.
   * @param {Set<string>} pending Codes with changes that are not on master yet.
   * @returns {{code: string, version: ?string}[]} Codes with their version; null while release.yml still has to set it.
   */
  function released(approvals, pending) {
    const found = new Map();
    const pulls = api(`repos/${REPOSITORY}/pulls?state=closed&base=master&sort=updated&direction=desc&per_page=50`);
    // Newest merge first: a later comment or label on an older release PR must not put that one in front.
    const releases = pulls.filter((candidate) => candidate.merged_at && candidate.head.ref.startsWith(BRANCH_PREFIX))
      .sort((a, b) => new Date(b.merged_at) - new Date(a.merged_at));
    for (const pull of releases) {
      const codes = codesIn((/<!-- release-codes: (.*?) -->/.exec(pull.body || '') || [])[1]);
      // A test round gets the version of the newest release with a change it covers, also when that one had its own approval.
      const rounds = [...approvals.values()].filter((record) => coveredBy(record).some((code) => codes.includes(code))).map((record) => record.code);
      for (const code of new Set([...codes, ...rounds])) {
        const record = approvals.get(code);
        if (!record || record.status !== 'testing' || pending.has(code) || found.has(code)) continue;
        if (!(new Date(record.approvedAt || NaN) < new Date(pull.merged_at))) continue; // offered again after this release
        const waits = lines('ls-tree', '--name-only', pull.merge_commit_sha, 'changes/').some((file) => FRAGMENT.test(file));
        const bump = waits ? lines('log', '--first-parent', '--reverse', '--format=%H %s', `${pull.merge_commit_sha}..${base}`).find((entry) => /^\S+ Release \d+\.\d+\.\d+ /.test(entry)) : pull.merge_commit_sha;
        found.set(code, bump ? git(['show', `${bump.split(' ')[0]}:VERSION`]).trim() : null);
      }
    }
    return [...found].map(([code, version]) => ({ code, version }));
  }

  return { evaluate, outdated, approvedPart, describe, openRelease, missing, settle, open, released, isAncestor };
}

/**
 * Calls the GitHub REST API with the signed-in gh.
 * @param {string} endpoint Path.
 * @param {{method?: string, body?: object}} [options] Method and JSON body.
 * @returns {any} The parsed answer, null when empty.
 */
function ghApi(endpoint, { method = 'GET', body } = {}) {
  const args = ['api', endpoint, '-X', method, ...(body ? ['--input', '-'] : [])];
  const answer = execFileSync('gh', args, { encoding: 'utf8', input: body ? JSON.stringify(body) : undefined, maxBuffer: 1 << 28 });
  return answer.trim() ? JSON.parse(answer) : null;
}

/**
 * One run of the gate.
 * @param {{gate: object, api: function(string, object=): any, approvals: Map<string, object>, head: string, act: boolean, print: function(string): void, base?: string}} options What to run with.
 * @returns {number} Exit code.
 */
function run({ gate, api, approvals, head, act, print, base = 'origin/master' }) {
  const current = gate.openRelease();
  const latest = gate.evaluate(head, approvals);
  const result = current ? gate.evaluate(current.head.sha, approvals) : latest;
  const verdicts = [...new Map([...latest.verdicts, ...result.verdicts].map((verdict) => [verdict.code, verdict])).values()];
  // A test round stays pending while a change it covers still waits on develop, approved through it or not.
  const waiting = new Set(verdicts.map((verdict) => verdict.code));
  const rounds = [...approvals.values()].filter((record) => coveredBy(record).some((code) => waiting.has(code)));
  const pending = new Set([...waiting, ...rounds.map((round) => round.code)]);
  for (const { code, version } of gate.released(approvals, pending)) print(version ? `SET DONE ${code} version ${version}` : `RELEASED ${code}, waits for its version number`);
  for (const issue of api(`repos/${REPOSITORY}/issues?labels=rooktest&state=open&per_page=20`)) print(`SMOKE TEST FAILED: ${issue.html_url}`);
  if (!gate.isAncestor(base, head)) print('NOTE master is not merged back into develop yet (release.yml does that after a release)');
  for (const verdict of verdicts) {
    print(verdict.approved ? `APPROVED ${verdict.code} by ${verdict.by}${verdict.via ? ` via ${verdict.via}` : ''}` : `${verdict.revert ? 'REVERT' : 'WAITS'} ${verdict.code}: ${verdict.reason}`);
  }
  for (const change of result.changes.filter((entry) => !entry.codes.length)) print(`NO MELDING ${change.title}${change.mentions.length ? ` (mentions ${change.mentions.join(', ')})` : ''}`);

  if (current) {
    result.blockers.push(...gate.outdated(result, latest));
    // A draft cannot merge. It stays open also with blockers: closing it would let a later run open a new one and lose the hold.
    if (current.draft) {
      print(`RELEASE PR ON HOLD (draft): ${current.html_url}${result.blockers.length ? `; blocked: ${result.blockers.join('; ')}` : ''}`);
      return result.blockers.length ? 3 : 0;
    }
    if (!result.blockers.length) {
      const steps = gate.missing(current, result);
      if (steps.length && !act) {
        print(`RELEASE PR INCOMPLETE: ${current.html_url} misses ${steps.join(' and ')}; run again with --open`);
        return 3;
      }
      if (gate.settle(current, result)) {
        print(`RELEASE PR MERGED: ${current.html_url}`);
        return 0;
      }
      print(`RELEASE PR OPEN: ${current.html_url} (auto-merge)`);
      return 0;
    }
    // Missing input is no withdrawn approval: never close a release over it.
    if (result.verdicts.some((verdict) => verdict.unknown)) {
      print(`UNDECIDED RELEASE PR ${current.html_url}: ${result.blockers.join('; ')}`);
      return 3;
    }
    if (act) api(`repos/${REPOSITORY}/pulls/${current.number}`, { method: 'PATCH', body: { state: 'closed' } });
    print(`${act ? 'CLOSED' : 'MUST CLOSE'} RELEASE PR ${current.html_url}: ${result.blockers.join('; ')}`);
    return 3;
  }
  if (!result.changes.length) {
    print('NOTHING TO RELEASE');
    return 0;
  }
  const part = result.blockers.length ? gate.approvedPart(latest, approvals) : result;
  if (!part) {
    print(`BLOCKED: ${result.blockers.join('; ')}`);
    return 3;
  }
  if (part !== result) print(`PARTIAL: ${part.changes.length} of ${result.changes.length} change(s); the newer ones wait on develop`);
  if (!act) {
    print(`READY: ${part.changes.length} change(s) on ${part.head}; run again with --open`);
    return 0;
  }
  const pull = gate.open(part);
  print(`RELEASE PR OPENED: ${pull.url} (${pull.merged ? 'merged at once: every check was green' : 'auto-merge on'})`);
  return 0;
}

if (require.main === module) {
  try {
    const args = process.argv.slice(2);
    const files = [];
    let act = false;
    while (args.length) {
      const argument = args.shift();
      if (argument === '--open') act = true;
      else if (argument === '--approvals' && args.length) files.push(args.shift());
      else throw new Error(`unknown argument: ${argument}`);
    }
    if (!files.length) throw new Error('--approvals <file.json> is required');
    const git = (...parts) => execFileSync('git', parts, { cwd: REPO_ROOT, encoding: 'utf8' }).trim();
    const shallow = git('rev-parse', '--is-shallow-repository') === 'true';
    git('fetch', '--quiet', ...(shallow ? ['--unshallow'] : []), 'origin', '+refs/heads/master:refs/remotes/origin/master', '+refs/heads/develop:refs/remotes/origin/develop', `+refs/heads/${BRANCH_PREFIX}*:refs/remotes/origin/${BRANCH_PREFIX}*`);
    const approvals = readApprovals(files.map((file) => JSON.parse(fs.readFileSync(file, 'utf8'))));
    const gate = createGate({ cwd: REPO_ROOT, api: ghApi });
    process.exitCode = run({ gate, api: ghApi, approvals, head: git('rev-parse', 'origin/develop'), act, print: console.log });
  } catch (error) {
    console.error(`ERROR: ${error.message}`);
    process.exitCode = 1;
  }
}

module.exports = { codesIn, meldingCodes, readApprovals, addWorkingDay, judge, createGate, run };
