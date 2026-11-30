// Tests voor tools/release-notes.js: bestanden in changes/ worden versie, changelog en nieuws.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const tool = require('../tools/release-notes');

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
 * Maakt een tijdelijke map met package.json, changelog, releases.js en changes/.
 * @param {Object<string,string>} fragments Bestandsnaam -> inhoud.
 * @returns {object} Paden voor applyFragments.
 */
function makeWorkspace(fragments) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'release-notes-'));
  fs.mkdirSync(path.join(root, 'changes'));
  for (const [name, text] of Object.entries(fragments)) fs.writeFileSync(path.join(root, 'changes', name), text);
  fs.writeFileSync(path.join(root, 'package.json'), '{\n  "name": "x",\n  "version": "1.2.8"\n}\n');
  fs.writeFileSync(path.join(root, 'CHANGELOG.md'), '# Changelog\n\n## 1.2.8\n\nOud.\n');
  fs.writeFileSync(path.join(root, 'releases.js'), 'const RELEASES = [\n  {\n    version: \'1.2.8\',\n  },\n];\n');
  return {
    root,
    options: {
      date: '2026-11-12',
      directory: path.join(root, 'changes'),
      packageFile: path.join(root, 'package.json'),
      changelogFile: path.join(root, 'CHANGELOG.md'),
      releasesFile: path.join(root, 'releases.js'),
    },
  };
}

test('nextVersion: patch, na .9 de volgende minor, bump minor', () => {
  assert.strictEqual(tool.nextVersion('1.11.5'), '1.11.6');
  assert.strictEqual(tool.nextVersion('1.11.9'), '1.12.0');
  assert.strictEqual(tool.nextVersion('1.11.2', 'minor'), '1.12.0');
  assert.throws(() => tool.nextVersion('abc'));
});

test('parseFragment leest titel, punten met rechten en changelog', () => {
  const fragment = tool.parseFragment(FRAGMENT);
  assert.strictEqual(fragment.title, 'Dozen en pallets');
  assert.deepStrictEqual(fragment.items, [{ text: 'Een doos kan in de wagen.', rights: ['voorraad'] }, { text: "Iedereen ziet dit 'punt'.", rights: [] }]);
  assert.strictEqual(fragment.changelog, 'Technisch **verhaal**.');
  assert.throws(() => tool.parseFragment('geen kop'), /---/);
  assert.throws(() => tool.parseFragment('---\ntitel: x\n---\n## Nieuws\n- a\n'), /Changelog/);
  assert.throws(() => tool.parseFragment('---\ntitel: x\nbump: major\n---\n## Changelog\nx\n'), /major/);
  assert.deepStrictEqual(tool.parseFragment('---\ntitel: x\n---\n## Changelog\nx\n').items, []);
});

test('applyFragments geeft elke wijziging een eigen versie en ruimt op', () => {
  const { root, options } = makeWorkspace({ 'a.md': FRAGMENT, 'b.md': FRAGMENT.replace('Dozen en pallets', 'Tweede') });
  const versions = tool.applyFragments(options);
  assert.strictEqual(versions.length, 2);
  assert.deepStrictEqual(versions.map((version) => version.split('.').slice(0, 2).join('.')), ['1.2', '1.3']);
  assert.strictEqual(JSON.parse(fs.readFileSync(options.packageFile, 'utf8')).version, versions[1]);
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
  assert.deepStrictEqual(tool.applyFragments(options), [], 'tweede keer is er niets te doen');
  fs.rmSync(root, { recursive: true });
});

test('applyFragments laat alles ongemoeid bij een kapot bestand', () => {
  const { root, options } = makeWorkspace({ 'goed.md': FRAGMENT, 'kapot.md': 'niets' });
  assert.throws(() => tool.applyFragments(options), /kapot\.md/);
  assert.strictEqual(JSON.parse(fs.readFileSync(options.packageFile, 'utf8')).version, '1.2.8');
  assert.strictEqual(fs.readdirSync(options.directory).length, 2);
  fs.rmSync(root, { recursive: true });
});

test('evaluatePullRequest: een verplaatste map zonder inhoudswijziging telt niet als verboden wijziging', () => {
  const moved = [
    { status: 'R', similarity: 100, name: 'hub/CHANGELOG.md' },
    { status: 'R', similarity: 100, name: 'hub/frontend/nieuws/releases.js' },
    { status: 'A', name: 'changes/hernoemen.md' },
  ];
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: moved, versionLineChanged: false, labels: [] }), []);
  const edited = [{ status: 'R', similarity: 98, name: 'hub/CHANGELOG.md' }, { status: 'A', name: 'changes/hernoemen.md' }];
  assert.strictEqual(tool.evaluatePullRequest({ files: edited, versionLineChanged: false, labels: [] }).length, 1);
});

test('evaluatePullRequest: fragment verplicht, versie en releases.js verboden, label als uitzondering', () => {
  // Een tag achter de tekst (`[voorraad]`) mag eenmalig worden omgezet naar een doelgroep, en alleen dat.
  const tagged = "items: [\n  { text: 'Een punt. [voorraad, beheer]' },\n]";
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", "', for: ['voorraad', 'beheer'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", "', for: ['voorraad'] }")), false);
  assert.strictEqual(tool.audienceOnlyChange(tagged, tagged.replace(" [voorraad, beheer]' }", " anders', for: ['voorraad', 'beheer'] }")), false);
  // Een tag die geen recht is, wordt bij de omzetting het bijbehorende recht.
  const alias = "items: [\n  { text: 'Een punt. [updates]' },\n]";
  assert.strictEqual(tool.audienceOnlyChange(alias, alias.replace(" [updates]' }", "', for: ['beheer'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(alias, alias.replace(" [updates]' }", "', for: ['updates'] }")), false);
  const existing = "items: [\n  { text: 'Een punt.', for: ['updates'] },\n]";
  assert.strictEqual(tool.audienceOnlyChange(existing, existing.replace("'updates'", "'beheer'")), true);
  assert.strictEqual(tool.audienceOnlyChange(existing, existing.replace("'updates'", "'planning'")), false);
  const app = { status: 'M', name: 'hub/backend/src/server.js' };
  const fragment = { status: 'A', name: 'changes/iets.md' };
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app, fragment], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app], versionLineChanged: false, labels: [] }).length, 1);
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app], versionLineChanged: false, labels: ['geen-releasenotes'] }), []);
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [{ status: 'M', name: 'README.md' }], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment, { status: 'M', name: 'hub/frontend/nieuws/releases.js' }], versionLineChanged: false, labels: [] }).length, 1);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment], versionLineChanged: true, labels: ['geen-releasenotes'] }).length, 1);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, { status: 'D', name: 'changes/oud.md' }], versionLineChanged: false, labels: [] }).length, 1);
});

test('de bestanden in changes/ van de repository kloppen', () => {
  assert.deepStrictEqual(tool.checkFragments(), []);
});

test('checkFragments: een nieuwspunt over uitbesteden of beheer zonder doelgroep wordt geweigerd', () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'fragmenten-'));
  /**
   * Schrijft een bestand met één nieuwspunt in de tijdelijke map.
   * @param {string} name Bestandsnaam.
   * @param {string} point Het nieuwspunt als regel met streepje.
   */
  const write = (name, point) => { fs.writeFileSync(path.join(directory, name), `---\ntitel: Test\n---\n\n## Nieuws\n${point}\n\n## Changelog\nTechnisch.\n`); };
  write('goed.md', '- [beheer, uitbesteden] De tabbladbalk van Uitbesteden past op een telefoon.');
  assert.deepStrictEqual(tool.checkFragments(directory), []);
  write('fout.md', '- De tabbladbalk van Uitbesteden past op een telefoon.');
  write('planner.md', '- De openbare tekenplanner toont nu de schaal.');
  write('beheer.md', '- Onder Beheer > Rollen staat een nieuwe knop.');
  const problems = tool.checkFragments(directory);
  assert.strictEqual(problems.length, 2);
  assert.ok(problems.some((problem) => /fout\.md.*doelgroep/.test(problem)));
  assert.ok(problems.some((problem) => /beheer\.md.*doelgroep/.test(problem)));
});

test('releases.js in een PR: alleen een doelgroep (for:) toevoegen aan een punt zonder is toegestaan', () => {
  const base = "items: [\n  { text: 'Een punt over Uitbesteden.' },\n  { text: 'Nog een punt.', for: ['beheer'] },\n]";
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace("'Een punt over Uitbesteden.' }", "'Een punt over Uitbesteden.', for: ['beheer', 'uitbesteden'] }")), true);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace(", for: ['beheer']", ", for: ['planning']")), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace(", for: ['beheer']", '')), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace('Nog een punt.', 'Een ander punt.')), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace('items: [', "items: [\n  { text: 'Nieuw.', for: ['beheer'] },")), false);
  assert.strictEqual(tool.audienceOnlyChange(base, base.replace("  { text: 'Nog een punt.', for: ['beheer'] },\n", '')), false);
  const app = { status: 'M', name: 'hub/backend/src/server.js' };
  const fragment = { status: 'A', name: 'changes/iets.md' };
  const releases = { status: 'M', name: 'hub/frontend/nieuws/releases.js' };
  assert.deepStrictEqual(tool.evaluatePullRequest({ files: [app, fragment, { ...releases, audienceOnly: true }], versionLineChanged: false, labels: [] }), []);
  assert.strictEqual(tool.evaluatePullRequest({ files: [app, fragment, { ...releases, audienceOnly: false }], versionLineChanged: false, labels: [] }).length, 1);
});

test('een fragment met een doelgroeptag achter de tekst wordt geweigerd', () => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'changes-'));
  fs.writeFileSync(path.join(directory, 'fout.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- Iets nieuws. [voorraad]\n\n## Changelog\nTest\n');
  fs.writeFileSync(path.join(directory, 'goed.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- [voorraad] Iets nieuws.\n\n## Changelog\nTest\n');
  const problems = tool.checkFragments(directory);
  assert.strictEqual(problems.length, 1);
  assert.match(problems[0], /fout\.md.*doelgroep vooraan/);
  fs.writeFileSync(path.join(directory, 'onbekend.md'), '---\ntitel: Test\n---\n\n## Nieuws\n- [bestaatniet] Iets nieuws.\n\n## Changelog\nTest\n');
  assert.ok(tool.checkFragments(directory).some((problem) => /onbekend\.md.*onbekend recht \[bestaatniet\]/.test(problem)));
});
