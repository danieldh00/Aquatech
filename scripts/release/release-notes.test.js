// Tests of scripts/release/release-notes.js: files in changes/ become version, changelog and news.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const tool = require('./release-notes');

const FRAGMENT = `---
titel: Dozen en pallets
---

## Nieuws
- [voorraad] Een doos kan in de wagen.
- Iedereen ziet dit 'punt'.

## Changelog
Technisch **verhaal**.
`;

/**
 * Makes a temporary folder with VERSION, changelog, releases.js and changes/.
 * @param {Object<string,string>} fragments File name -> content.
 * @returns {object} Paths for applyFragments.
 */
function makeWorkspace(fragments) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'release-notes-'));
  fs.mkdirSync(path.join(root, 'changes'));
  for (const [name, text] of Object.entries(fragments)) fs.writeFileSync(path.join(root, 'changes', name), text);
  fs.writeFileSync(path.join(root, 'VERSION'), '1.2.8\n');
  fs.writeFileSync(path.join(root, 'CHANGELOG.md'), '# Changelog\n\n## 1.2.8\n\nOud.\n');
  fs.writeFileSync(path.join(root, 'releases.js'), 'const RELEASES = [\n  {\n    version: \'1.2.8\',\n  },\n];\n');
  return {
    root,
    options: {
      date: '2026-11-12',
      directory: path.join(root, 'changes'),
      versionFile: path.join(root, 'VERSION'),
      changelogFile: path.join(root, 'CHANGELOG.md'),
      releasesFile: path.join(root, 'releases.js'),
    },
  };
}

test('nextVersion: patch, after .9 the next minor, bump minor', () => {
  assert.strictEqual(tool.nextVersion('1.11.5'), '1.11.6');
  assert.strictEqual(tool.nextVersion('1.11.9'), '1.12.0');
  assert.strictEqual(tool.nextVersion('1.11.2', 'minor'), '1.12.0');
  assert.throws(() => tool.nextVersion('abc'));
});

test('parseFragment reads title, items with rights and changelog', () => {
  const fragment = tool.parseFragment(FRAGMENT);
  assert.strictEqual(fragment.title, 'Dozen en pallets');
  assert.deepStrictEqual(fragment.items, [{ text: 'Een doos kan in de wagen.', rights: ['voorraad'] }, { text: "Iedereen ziet dit 'punt'.", rights: [] }]);
  assert.strictEqual(fragment.changelog, 'Technisch **verhaal**.');
  assert.throws(() => tool.parseFragment('geen kop'), /---/);
  assert.throws(() => tool.parseFragment('---\ntitel: x\n---\n## Nieuws\n- a\n'), /Changelog/);
  assert.throws(() => tool.parseFragment('---\ntitel: x\nbump: major\n---\n## Changelog\nx\n'), /major/);
  assert.deepStrictEqual(tool.parseFragment('---\ntitel: x\n---\n## Changelog\nx\n').items, []);
});

test('applyFragments gives every change its own version and cleans up', () => {
  const { root, options } = makeWorkspace({ 'a.md': FRAGMENT, 'b.md': FRAGMENT.replace('Dozen en pallets', 'Tweede') });
  const versions = tool.applyFragments(options);
  assert.strictEqual(versions.length, 2);
  assert.deepStrictEqual(versions.map((version) => version.split('.').slice(0, 2).join('.')), ['1.2', '1.3']);
  assert.strictEqual(fs.readFileSync(options.versionFile, 'utf8'), `${versions[1]}\n`);
  const changelog = fs.readFileSync(options.changelogFile, 'utf8');
  assert.ok(changelog.indexOf(`## ${versions[1]}`) < changelog.indexOf(`## ${versions[0]}`));
  assert.ok(changelog.indexOf(`## ${versions[0]}`) < changelog.indexOf('## 1.2.8'));
  const releases = fs.readFileSync(options.releasesFile, 'utf8');
  assert.match(releases, /for: \['voorraad'\]/);
  assert.ok(releases.includes("Iedereen ziet dit \\'punt\\'."));
  assert.ok(releases.indexOf(versions[1]) < releases.indexOf(versions[0]));
  const loaded = new Function(`${releases}; return RELEASES;`)();
  assert.strictEqual(loaded[0].version, versions[1]);
  assert.deepStrictEqual(fs.readdirSync(options.directory), []);
  assert.deepStrictEqual(tool.applyFragments(options), [], 'nothing to do the second time');
  fs.rmSync(root, { recursive: true });
});

test('applyFragments leaves everything alone on a broken file', () => {
  const { root, options } = makeWorkspace({ 'goed.md': FRAGMENT, 'kapot.md': 'niets' });
  assert.throws(() => tool.applyFragments(options), /kapot\.md/);
  assert.strictEqual(fs.readFileSync(options.versionFile, 'utf8'), '1.2.8\n');
  assert.strictEqual(fs.readdirSync(options.directory).length, 2);
  fs.rmSync(root, { recursive: true });
});

test('evaluatePullRequest: a moved file without content change is no forbidden change', () => {
  const moved = [
    { status: 'R', similarity: 100, name: 'CHANGELOG.md' },
    { status: 'R', similarity: 100, name: 'backend/resources/releases/releases.js' },
    { status: 'A', name: 'changes/hernoemen.md' },
  ];
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: moved, versionLineChanged: false, labels: [] }), []);
  const edited = [{ status: 'R', similarity: 98, name: 'CHANGELOG.md' }, { status: 'A', name: 'changes/hernoemen.md' }];
  assert.strictEqual(tool.evaluatePullRequest({ files: edited, versionLineChanged: false, labels: [] }).length, 1);
});

test('evaluatePullRequest: fragment required, version and releases.js forbidden, label as exception', () => {
  // A tag after the text (`[voorraad]`) may be turned into an audience once, and only that.
  const tagged = "items: [\n  { text: 'Een punt. [voorraad, beheer]' },\n]";
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", "', for: ['voorraad', 'beheer'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", "', for: ['voorraad'] }")), false);
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", " anders', for: ['voorraad', 'beheer'] }")), false);
  // A tag that is no right becomes its right in that conversion.
  const alias = "items: [\n  { text: 'Een punt. [updates]' },\n]";
  assert.strictEqual(tool.audienceOnlyChange(alias, alias.replace(" [updates]' }", "', for: ['beheer'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(alias, alias.replace(" [updates]' }", "', for: ['updates'] }")), false);
  const existing = "items: [\n  { text: 'Een punt.', for: ['updates'] },\n]";
  assert.strictEqual(tool.audienceOnlyChange(existing, existing.replace("'updates'", "'beheer'")), true);
  assert.strictEqual(tool.audienceOnlyChange(existing, existing.replace("'updates'", "'planning'")), false);
  const app = { status: 'M', name: 'backend/app/Domains/News/NewsItem.php' };
  const fragment = { status: 'A', name: 'changes/iets.md' };
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app, fragment], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app], versionLineChanged: false, labels: [] }).length, 1);
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app], versionLineChanged: false, labels: ['geen-releasenotes'] }), []);
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [{ status: 'M', name: 'README.md' }], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment, { status: 'M', name: 'backend/resources/releases/releases.js' }], versionLineChanged: false, labels: [] }).length, 1);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment], versionLineChanged: true, labels: ['geen-releasenotes'] }).length, 1);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, { status: 'D', name: 'changes/oud.md' }], versionLineChanged: false, labels: [] }).length, 1);
  // A fragment that is on the base branch may be released before this change: an addition gets its own file.
  assert.match(tool.evaluatePullRequest({ files: [app, fragment, { status: 'M', name: 'changes/oud.md' }], versionLineChanged: false, labels: [] }).join(), /changes\/oud\.md staat al op de basisbranch/);
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app, fragment, { status: 'M', name: 'changes/README.md' }], versionLineChanged: false, labels: [] }), []);
});

test('the files in changes/ of the repository are valid', () => {
  assert.deepStrictEqual(tool.checkFragments(), []);
});

test('checkFragments: a news item about Uitbesteden or Beheer without audience is refused', () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'fragmenten-'));
  /**
   * Writes a file with one news item in the temporary folder.
   * @param {string} name File name.
   * @param {string} point The news item as a line with a dash.
   */
  const write = (name, point) => { fs.writeFileSync(path.join(directory, name), `---\ntitel: Test\n---\n\n## Nieuws\n${point}\n\n## Changelog\nTechnisch.\n`); };
  write('goed.md', '- [beheer] De tabbladbalk van Uitbesteden past op een telefoon.');
  assert.deepStrictEqual(tool.checkFragments(directory), []);
  write('fout.md', '- De tabbladbalk van Uitbesteden past op een telefoon.');
  write('planner.md', '- De openbare tekenplanner toont nu de schaal.');
  write('beheer.md', '- Onder Beheer > Rollen staat een nieuwe knop.');
  const problems = tool.checkFragments(directory);
  assert.strictEqual(problems.length, 2);
  assert.ok(problems.some((problem) => /fout\.md.*doelgroep/.test(problem)));
  assert.ok(problems.some((problem) => /beheer\.md.*doelgroep/.test(problem)));
});

test('releases.js in a PR: only adding an audience (for:) to an item without one is allowed', () => {
  const base = "items: [\n  { text: 'Een punt over Uitbesteden.' },\n  { text: 'Nog een punt.', for: ['beheer'] },\n]";
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace("'Een punt over Uitbesteden.' }", "'Een punt over Uitbesteden.', for: ['beheer', 'uitbesteden'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace(", for: ['beheer']", ", for: ['planning']")), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace(", for: ['beheer']", '')), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace('Nog een punt.', 'Een ander punt.')), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace('items: [', "items: [\n  { text: 'Nieuw.', for: ['beheer'] },")), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace("  { text: 'Nog een punt.', for: ['beheer'] },\n", '')), false);
  const app = { status: 'M', name: 'backend/app/Domains/News/NewsItem.php' };
  const fragment = { status: 'A', name: 'changes/iets.md' };
  const releases = { status: 'M', name: 'backend/resources/releases/releases.js' };
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app, fragment, { ...releases, audienceOnly: true }], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment, { ...releases, audienceOnly: false }], versionLineChanged: false, labels: [] }).length, 1);
});

test('a fragment with an audience tag after the text is refused', () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'changes-'));
  fs.writeFileSync(path.join(directory, 'fout.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- Iets nieuws. [voorraad]\n\n## Changelog\nTest\n');
  fs.writeFileSync(path.join(directory, 'goed.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- [voorraad] Iets nieuws.\n\n## Changelog\nTest\n');
  const problems = tool.checkFragments(directory);
  assert.strictEqual(problems.length, 1);
  assert.match(problems[0], /fout\.md.*doelgroep vooraan/);
  fs.writeFileSync(path.join(directory, 'onbekend.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- [bestaatniet] Iets nieuws.\n\n## Changelog\nTest\n');
  assert.ok(tool.checkFragments(directory).some((problem) => /onbekend\.md.*onbekend recht \[bestaatniet\]/.test(problem)));
});

test('rightKeys reads the catalogue of the backend', () => {
  const keys = tool.rightKeys();
  for (const right of ['beheer', 'voorraad.inzien', 'verkooporders.terugbetalen', 'gegevens.marges', 'mobiel.werkorders', 'voorraad', 'portaal']) assert.ok(keys.has(right), right);
});
