#!/usr/bin/env node
/**
 * Release notes per change: reads the small files in `changes/`, gives each the next version number and puts the
 * notes in VERSION, CHANGELOG.md and backend/resources/releases/releases.js (the version log of Nieuws, also the
 * version /api/health reports). Run by .github/workflows/release.yml after a merge on master; a PR never touches
 * those three files itself. Moved out of the old app (hub/backend/tools) when it was removed (Melding: TAK-0201).
 *
 * Usage: node scripts/release/release-notes.js                     (applies and removes the files)
 *        node scripts/release/release-notes.js --check             (only checks that every file is valid)
 *        node scripts/release/release-notes.js --pull-request <ref> (checks a pull request against its base)
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { checkMigrationNumbers } = require('./migration-numbers');

const REPO_ROOT = path.resolve(__dirname, '..', '..');
const CHANGES_DIR = path.join(REPO_ROOT, 'changes');
const VERSION_FILE = path.join(REPO_ROOT, 'VERSION');
const CHANGELOG_FILE = path.join(REPO_ROOT, 'CHANGELOG.md');
const RELEASES_FILE = path.join(REPO_ROOT, 'backend', 'resources', 'releases', 'releases.js');
const RIGHTS_FILE = path.join(REPO_ROOT, 'backend', 'app', 'Domains', 'Team', 'Rights.php');
/** Files the release workflow writes; a pull request leaves them alone (paths relative to the repository). */
const GENERATED = { version: 'VERSION', changelog: 'CHANGELOG.md', releases: 'backend/resources/releases/releases.js' };
/** Changes below these folders are the app and need release notes (or the label geen-releasenotes). */
const APP_PATHS = ['backend/', 'frontend/'];

/**
 * The right keys of the app, read from the catalogue in the backend (App\Domains\Team\Rights, the single source).
 * @param {string} [file] Path of Rights.php.
 * @returns {Set<string>} The keys, such as voorraad.inzien and beheer.
 */
function rightKeys(file = RIGHTS_FILE) {
  const text = fs.readFileSync(file, 'utf8');
  const block = (start) => (text.split(`const array ${start} = [`)[1] || '').split(/^ {4}\];/m)[0];
  const keys = new Set();
  let domain = '';
  for (const line of block('DOMAINS').split('\n')) {
    const found = /^ {8}'([a-z]+)' => \['group'.*'mobile' => (true|false)/.exec(line);
    const action = /^ {12}'([a-z]+)' => \[/.exec(line);
    if (found) {
      domain = found[1];
      for (const level of ['inzien', 'bewerken', 'volledig']) keys.add(`${domain}.${level}`);
      if (found[2] === 'true') keys.add(`mobiel.${domain}`);
    } else if (action) keys.add(`${domain}.${action[1]}`);
  }
  for (const [, group] of block('SENSITIVE').matchAll(/^ {8}'([a-z]+)' => \[/gm)) keys.add(`gegevens.${group}`);
  // Keys of before ADR 0168: notes that were written with them stay valid.
  for (const [, former] of block('FORMER').matchAll(/^ {8}'([a-z.]+)' => '/gm)) keys.add(former);
  if (keys.size) for (const key of ['mobiel.app', 'plannen', 'offertes.klant', 'portaal', 'beheer']) keys.add(key);
  if (!keys.size) throw new Error(`no rights found in ${path.relative(REPO_ROOT, file)}`);
  return keys;
}

/**
 * Reads one file from `changes/`: header lines (titel, optional bump), the heading Nieuws
 * (items for the page Nieuws) and the heading Changelog (free markdown).
 * @param {string} text Content of the file.
 * @returns {{title: string, bump: string, items: {text: string, rights: string[]}[], changelog: string}} The change read.
 * @throws {Error} When the file does not follow the format.
 */
function parseFragment(text) {
  const match = /^---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)$/.exec(String(text).replace(/^﻿/, ''));
  if (!match) throw new Error('begint niet met een kop tussen --- regels (titel: ...)');
  const header = {};
  for (const line of match[1].split(/\r?\n/)) {
    const pair = /^(\w+):\s*(.*)$/.exec(line.trim());
    if (pair) header[pair[1]] = pair[2].trim();
  }
  const title = header.titel || '';
  if (!title) throw new Error('de kop mist "titel:"');
  if (title.length > 120) throw new Error('de titel is langer dan 120 tekens');
  const bump = header.bump || 'patch';
  if (!['patch', 'minor'].includes(bump)) throw new Error('bump mag alleen patch of minor zijn (major doet alleen de beheerder)');

  const sections = { nieuws: '', changelog: '' };
  let current = null;
  for (const line of match[2].split(/\r?\n/)) {
    const heading = /^##\s+(.+?)\s*$/.exec(line);
    if (heading && ['nieuws', 'changelog'].includes(heading[1].toLowerCase())) {
      current = heading[1].toLowerCase();
    } else if (current) {
      sections[current] += `${line}\n`;
    }
  }
  const items = [];
  for (const line of sections.nieuws.split('\n')) {
    const point = /^\s*[-*]\s+(?:\[([^\]]*)\]\s+)?(.+?)\s*$/.exec(line);
    if (!point) continue;
    const rights = (point[1] || '').split(',').map((right) => right.trim()).filter(Boolean);
    items.push({ text: point[2], rights });
  }
  const changelog = sections.changelog.trim();
  if (!changelog) throw new Error('het kopje "## Changelog" is leeg of ontbreekt');
  return { title, bump, items, changelog };
}

/**
 * Computes the next version: patch + 1, after x.y.9 comes x.(y+1).0; with bump minor
 * x.(y+1).0. Only the owner raises a major version, by hand.
 * @param {string} version Current version (x.y.z).
 * @param {string} [bump] 'patch' (default) or 'minor'.
 * @returns {string} The new version.
 */
function nextVersion(version, bump = 'patch') {
  const [major, minor, patch] = String(version).split('.').map(Number);
  if ([major, minor, patch].some((part) => !Number.isInteger(part))) throw new Error(`onbekende versie: ${version}`);
  if (bump === 'minor' || patch >= 9) return `${major}.${minor + 1}.0`;
  return `${major}.${minor}.${patch + 1}`;
}

/**
 * Puts text between single quotes for releases.js.
 * @param {string} text The text.
 * @returns {string} The text as a JavaScript string literal.
 */
function quote(text) {
  return `'${String(text).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
}

/**
 * Builds the block for releases.js.
 * @param {string} version Version number.
 * @param {string} date Date (YYYY-MM-DD).
 * @param {{title: string, items: {text: string, rights: string[]}[]}} fragment The change read.
 * @returns {string} The block, with indentation and comma.
 */
function renderRelease(version, date, fragment) {
  const items = fragment.items.map((item) => {
    const rights = item.rights.length ? `, for: [${item.rights.map(quote).join(', ')}]` : '';
    return `        { text: ${quote(item.text)}${rights} },\n`;
  });
  const body = items.length ? `\n${items.join('')}      ` : '';
  return `    {\n      version: ${quote(version)},\n      date: ${quote(date)},\n      title: ${quote(fragment.title)},\n      items: [${body}],\n    },\n`;
}

/**
 * Finds the changes in `changes/` (without README), in the order they were added.
 * @param {string} [directory] Folder with the files.
 * @returns {string[]} File names, oldest first.
 */
function listFragments(directory = CHANGES_DIR) {
  if (!fs.existsSync(directory)) return [];
  const names = fs.readdirSync(directory).filter((name) => name.endsWith('.md') && name.toLowerCase() !== 'readme.md');
  /**
   * When the file was first added (git), 0 when unknown.
   * @param {string} name File name.
   * @returns {number} Unix time in seconds.
   */
  const addedAt = (name) => {
    try {
      const output = execFileSync('git', ['log', '--diff-filter=A', '--format=%ct', '--', path.join(directory, name)], { cwd: REPO_ROOT, encoding: 'utf8' });
      return Math.min(...output.split('\n').filter(Boolean).map(Number), Infinity) || 0;
    } catch (_) {
      return 0;
    }
  };
  const times = new Map(names.map((name) => [name, addedAt(name)]));
  return names.sort((left, right) => times.get(left) - times.get(right) || left.localeCompare(right));
}

/**
 * Applies every change: new version, notes in, files removed.
 * @param {{date?: string, directory?: string, versionFile?: string, changelogFile?: string, releasesFile?: string}} [options] Paths and date (for tests).
 * @returns {string[]} The new versions, oldest first (empty when there was nothing to do).
 */
function applyFragments(options = {}) {
  const directory = options.directory || CHANGES_DIR;
  const versionFile = options.versionFile || VERSION_FILE;
  const changelogFile = options.changelogFile || CHANGELOG_FILE;
  const releasesFile = options.releasesFile || RELEASES_FILE;
  const date = options.date || new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' });
  const names = listFragments(directory);
  if (!names.length) return [];

  const fragments = names.map((name) => {
    try {
      return { name, ...parseFragment(fs.readFileSync(path.join(directory, name), 'utf8')) };
    } catch (error) {
      throw new Error(`${name}: ${error.message}`);
    }
  });

  let changelog = fs.readFileSync(changelogFile, 'utf8');
  let releases = fs.readFileSync(releasesFile, 'utf8');
  let version = fs.readFileSync(versionFile, 'utf8').trim();
  const versions = [];
  for (const fragment of fragments) {
    version = nextVersion(version, fragment.bump);
    versions.push(version);
    changelog = changelog.replace(/^# Changelog\r?\n\r?\n/, (heading) => `${heading}## ${version}\n\n${fragment.changelog}\n\n`);
    releases = releases.replace(/(const RELEASES = \[\r?\n)/, (head) => head + renderRelease(version, date, fragment));
  }
  fs.writeFileSync(versionFile, `${version}\n`);
  fs.writeFileSync(changelogFile, changelog);
  fs.writeFileSync(releasesFile, releases);
  for (const name of names) fs.unlinkSync(path.join(directory, name));
  return versions;
}

/** A fragment with release notes; README.md explains them. */
const FRAGMENT_PATH = /^changes\/(?!README\.md$)[^/]+\.md$/;

/** Terms that surely concern staff only (Beheer → …, Uitbesteden); an item about them without rights is seen by customers too. The planner is deliberately not here: the public drawing planner is for customers too. */
const STAFF_TERMS = /Beheer\s*(?:→|>)\s*\w+|Uitbesteden/i;

/** Tags of old fragments that are no right, and the right that belongs to them (otherwise only a main admin saw the item). */
const TAG_ALIASES = { updates: 'beheer', webshop: 'beheer', offline: 'werkorders' };

/** An audience tag at the end of the text (`... [voorraad]`): that would show literally in the news. */
const TRAILING_TAG = /\s\[[a-z][a-z., ]*\]\.?$/;

/**
 * Checks every file in `changes/` without changing anything.
 * @param {string} [directory] Folder with the files.
 * @param {Set<string>} [rights] The known right keys (default: the catalogue in the backend).
 * @returns {string[]} Problems (empty when everything is valid).
 */
function checkFragments(directory = CHANGES_DIR, rights = rightKeys()) {
  const problems = [];
  for (const name of listFragments(directory)) {
    try {
      const fragment = parseFragment(fs.readFileSync(path.join(directory, name), 'utf8'));
      for (const item of fragment.items) {
        const unknown = item.rights.filter((right) => !rights.has(right));
        if (unknown.length) problems.push(`changes/${name}: onbekend recht [${unknown.join(', ')}]; gebruik een recht uit backend/app/Domains/Team/Rights.php: ${item.text.slice(0, 60)}`);
        if (TRAILING_TAG.test(item.text)) problems.push(`changes/${name}: zet de doelgroep vooraan, zoals "- [voorraad] Tekst", niet als [tag] achter de tekst: ${item.text.slice(0, 60)}`);
        if (!item.rights.length && STAFF_TERMS.test(item.text)) problems.push(`changes/${name}: een punt over beheer, planning of uitbesteden hoort een doelgroep te hebben, zoals [beheer]: ${item.text.slice(0, 60)}`);
      }
    } catch (error) {
      problems.push(`changes/${name}: ${error.message}`);
    }
  }
  return problems;
}

/**
 * Turns a news item with an audience tag after the text (`'Tekst. [voorraad]' }`) into an item with `for:`.
 * @param {string} line A line of releases.js.
 * @returns {string} The line with the tag as audience; unchanged when no tag ends it.
 */
function withTrailingTagAsAudience(line) {
  return line.replace(/^(\s*\{ text: '(?:[^'\\]|\\.)*?) \[([a-z][a-z., ]*)\]'( \},?)$/, (_match, start, tags, end) => {
    const rights = tags.split(',').map((right) => right.trim()).filter(Boolean).map((right) => `'${TAG_ALIASES[right] || right}'`);
    return `${start}', for: [${rights.join(', ')}]${end}`;
  });
}

/**
 * Checks whether two versions of releases.js differ only in the audiences (`for: [...]`).
 * Changing or removing an existing audience, text, versions, dates, and adding or removing items give false.
 * @param {string} before Content on the base branch.
 * @param {string} after Content in the PR.
 * @returns {boolean} True when only a `for:` audience was added to an item that had none.
 */
function audienceOnlyChange(before, after) {
  const audience = /,\s*for:\s*\[[^\]]*\]/;
  const beforeLines = String(before).split('\n');
  const afterLines = String(after).split('\n');
  if (beforeLines.length !== afterLines.length) return false;
  return beforeLines.every((line, index) => {
    const next = afterLines[index];
    const oldAudience = audience.exec(line);
    // An existing audience stays unchanged (only a tag that is no right becomes its right): widening or removing it shows an item to more people.
    if (oldAudience) return line === next || line.replace(audience, (found) => found.replace(/'([a-z]+)'/g, (_tag, right) => `'${TAG_ALIASES[right] || right}'`)) === next;
    return line === next || line === next.replace(audience, '') || withTrailingTagAsAudience(line) === next;
  });
}

/**
 * Judges the changes of a pull request (see .github/workflows/version.yml).
 * @param {{files: {status: string, name: string, similarity?: number, audienceOnly?: boolean}[], versionLineChanged: boolean, labels: string[]}} change What the PR changes.
 * @returns {string[]} Problems (empty when the PR is fine).
 */
function evaluatePullRequest(change) {
  const problems = [];
  const forbidden = [GENERATED.changelog, GENERATED.releases];
  for (const file of change.files) {
    if (file.status === 'R' && file.similarity === 100) continue; // only moved, content unchanged
    if (file.audienceOnly && file.name === GENERATED.releases) continue; // only the audience (for:) of existing items changes
    if (file.status === 'M' && FRAGMENT_PATH.test(file.name)) problems.push(`${file.name} staat al op de basisbranch en kan intussen uitgebracht zijn; zet de aanvulling in een eigen bestand changes/<naam>.md.`);
    if (forbidden.includes(file.name)) problems.push(`${file.name} wordt na het mergen automatisch bijgewerkt; haal deze wijziging uit de PR en zet de notes in changes/<naam>.md.`);
  }
  if (change.versionLineChanged) problems.push(`Het versienummer in ${GENERATED.version} wordt na het mergen automatisch verhoogd; haal die wijziging uit de PR.`);
  const appChanged = change.files.some((file) => APP_PATHS.some((prefix) => file.name.startsWith(prefix)) && !forbidden.includes(file.name));
  const hasFragment = change.files.some((file) => file.status !== 'D' && FRAGMENT_PATH.test(file.name));
  if (appChanged && !hasFragment && !change.labels.includes('geen-releasenotes')) {
    problems.push('Voeg een bestand changes/<naam>.md toe met de releasenotes (zie changes/README.md), of geef de PR het label "geen-releasenotes" als er niets te melden is.');
  }
  return problems;
}

/**
 * Reads from git what the PR changes against its base and judges that.
 * @param {string} baseRef Git reference of the base branch (e.g. origin/master).
 * @returns {string[]} Problems.
 */
function checkPullRequest(baseRef) {
  /**
   * Runs a git command in the repository.
   * @param {...string} args Arguments for git.
   * @returns {string} Its output.
   */
  const git = (...args) => execFileSync('git', args, { cwd: REPO_ROOT, encoding: 'utf8' });
  const files = git('diff', '--name-status', `${baseRef}...HEAD`).split('\n').filter(Boolean).map((line) => {
    const [status, ...rest] = line.split('\t');
    return { status: status[0], name: rest[rest.length - 1], oldName: rest[0], similarity: Number(status.slice(1)) || 0 };
  });
  const versionEntry = files.find((file) => file.name === GENERATED.version);
  /**
   * Reads the version number from VERSION at a point in git.
   * @param {string} ref Git reference.
   * @param {string} filePath Path of VERSION at that reference.
   * @returns {(string|null)} The version, or null when the file does not exist there.
   */
  const versionOf = (ref, filePath) => { try { return git('show', `${ref}:${filePath}`).trim(); } catch (error) { return null; } };
  // A VERSION that is new on this branch (the move out of the old app) only counts when the base has one too.
  const versionLineChanged = Boolean(versionEntry) && versionOf(baseRef, versionEntry.oldName) !== null
    && versionOf(baseRef, versionEntry.oldName) !== versionOf('HEAD', versionEntry.name);
  const releasesEntry = files.find((file) => file.name === GENERATED.releases && file.status === 'M');
  if (releasesEntry) {
    const baseText = git('show', `${baseRef}:${releasesEntry.oldName}`);
    releasesEntry.audienceOnly = audienceOnlyChange(baseText, git('show', `HEAD:${releasesEntry.name}`));
  }
  const labels = JSON.parse(process.env.PR_LABELS || '[]');
  // Here because this check runs on every push to a pull request, also when the tests are skipped, and is required.
  const ownBranch = process.env.HEAD_REF || git('rev-parse', '--abbrev-ref', 'HEAD').trim();
  return [...evaluatePullRequest({ files, versionLineChanged, labels }), ...checkFragments(), ...checkMigrationNumbers({ cwd: REPO_ROOT, ownBranch })];
}

if (require.main === module) {
  const argument = process.argv[2];
  try {
    if (argument === '--check') {
      const problems = checkFragments();
      if (problems.length) throw new Error(problems.join('\n'));
      console.log('Alle bestanden in changes/ zijn in orde.');
    } else if (argument === '--pull-request') {
      const problems = checkPullRequest(process.argv[3]);
      if (problems.length) throw new Error(problems.join('\n'));
      console.log('Releasenotes in orde.');
    } else {
      const versions = applyFragments();
      console.log(versions.length ? `Nieuwe versie(s): ${versions.join(', ')}` : 'Geen wijzigingen in changes/; niets te doen.');
    }
  } catch (error) {
    console.error(`FOUT: ${error.message}`);
    process.exit(1);
  }
}

module.exports = { parseFragment, nextVersion, renderRelease, listFragments, applyFragments, checkFragments, evaluatePullRequest, audienceOnlyChange, rightKeys };
