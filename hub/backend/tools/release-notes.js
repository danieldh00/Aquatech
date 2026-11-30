#!/usr/bin/env node
/**
 * Releasenotes per wijziging: leest de kleine bestanden in `changes/`, geeft elk een volgend
 * versienummer en zet de notes in package.json, CHANGELOG.md en frontend/nieuws/releases.js.
 * Wordt door .github/workflows/release.yml na een merge op master gedraaid; een PR raakt die
 * drie bestanden zelf niet meer aan.
 *
 * Gebruik: node tools/release-notes.js            (verwerkt en verwijdert de bestanden)
 *          node tools/release-notes.js --check     (controleert alleen of alle bestanden kloppen)
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const Roles = require('../../frontend/shared/roles');

const REPO_ROOT = path.resolve(__dirname, '..', '..', '..');
const CHANGES_DIR = path.join(REPO_ROOT, 'changes');
const APP_DIR = path.join(REPO_ROOT, 'hub');
const PACKAGE_FILE = path.join(APP_DIR, 'backend', 'package.json');
const CHANGELOG_FILE = path.join(APP_DIR, 'CHANGELOG.md');
const RELEASES_FILE = path.join(APP_DIR, 'frontend', 'nieuws', 'releases.js');

/**
 * Leest één bestand uit `changes/`: kopregels (titel, optioneel bump), het kopje Nieuws
 * (punten voor de pagina Nieuws) en het kopje Changelog (vrije markdown).
 * @param {string} text Inhoud van het bestand.
 * @returns {{title: string, bump: string, items: {text: string, rights: string[]}[], changelog: string}} De gelezen wijziging.
 * @throws {Error} Als het bestand niet aan het formaat voldoet.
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
 * Berekent het volgende versienummer: patch + 1, na x.y.9 komt x.(y+1).0; met bump minor
 * komt x.(y+1).0. Een major-versie verhoogt alleen de beheerder met de hand.
 * @param {string} version Huidige versie (x.y.z).
 * @param {string} [bump] 'patch' (standaard) of 'minor'.
 * @returns {string} De nieuwe versie.
 */
function nextVersion(version, bump = 'patch') {
  const [major, minor, patch] = String(version).split('.').map(Number);
  if ([major, minor, patch].some((part) => !Number.isInteger(part))) throw new Error(`onbekende versie: ${version}`);
  if (bump === 'minor' || patch >= 9) return `${major}.${minor + 1}.0`;
  return `${major}.${minor}.${patch + 1}`;
}

/**
 * Zet tekst tussen enkele aanhalingstekens voor in releases.js.
 * @param {string} text De tekst.
 * @returns {string} De tekst als JavaScript-tekenreeks.
 */
function quote(text) {
  return `'${String(text).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
}

/**
 * Maakt het blok voor releases.js.
 * @param {string} version Versienummer.
 * @param {string} date Datum (JJJJ-MM-DD).
 * @param {{title: string, items: {text: string, rights: string[]}[]}} fragment De gelezen wijziging.
 * @returns {string} Het blok, inclusief inspringing en komma.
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
 * Zoekt de wijzigingen op in `changes/` (zonder README), op volgorde van toevoegen.
 * @param {string} [directory] Map met de bestanden.
 * @returns {string[]} Bestandsnamen, oudste eerst.
 */
function listFragments(directory = CHANGES_DIR) {
  if (!fs.existsSync(directory)) return [];
  const names = fs.readdirSync(directory).filter((name) => name.endsWith('.md') && name.toLowerCase() !== 'readme.md');
  /**
   * Tijdstip waarop het bestand voor het eerst is toegevoegd (git), 0 als dat onbekend is.
   * @param {string} name Bestandsnaam.
   * @returns {number} Unix-tijd in seconden.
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
 * Verwerkt alle wijzigingen: nieuwe versie, notes erin, bestanden weg.
 * @param {{date?: string, directory?: string, packageFile?: string, changelogFile?: string, releasesFile?: string}} [options] Paden en datum (voor tests).
 * @returns {string[]} De nieuwe versies, oudste eerst (leeg als er niets te doen was).
 */
function applyFragments(options = {}) {
  const directory = options.directory || CHANGES_DIR;
  const packageFile = options.packageFile || PACKAGE_FILE;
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

  let packageText = fs.readFileSync(packageFile, 'utf8');
  let changelog = fs.readFileSync(changelogFile, 'utf8');
  let releases = fs.readFileSync(releasesFile, 'utf8');
  let version = JSON.parse(packageText).version;
  const versions = [];
  for (const fragment of fragments) {
    version = nextVersion(version, fragment.bump);
    versions.push(version);
    packageText = packageText.replace(/("version":\s*")[^"]+(")/, `$1${version}$2`);
    changelog = changelog.replace(/^# Changelog\r?\n\r?\n/, (heading) => `${heading}## ${version}\n\n${fragment.changelog}\n\n`);
    releases = releases.replace(/(const RELEASES = \[\r?\n)/, (head) => head + renderRelease(version, date, fragment));
  }
  fs.writeFileSync(packageFile, packageText);
  fs.writeFileSync(changelogFile, changelog);
  fs.writeFileSync(releasesFile, releases);
  for (const name of names) fs.unlinkSync(path.join(directory, name));
  return versions;
}

/** Termen die zeker alleen medewerkers aangaan (Beheer → …, Uitbesteden); een nieuwspunt erover zonder rechten ziet ook een klant. De planner staat er bewust niet in: de openbare tekenplanner is ook voor klanten. */
const STAFF_TERMS = /Beheer\s*(?:→|>)\s*\w+|Uitbesteden/i;

/** Tags uit oude fragmenten die geen recht zijn, en het recht dat erbij hoort (anders zag niemand behalve een hoofdbeheerder het punt). */
const TAG_ALIASES = { updates: 'beheer', webshop: 'beheer', offline: 'werkorders' };

/** Een doelgroeptag aan het eind van de tekst (`... [voorraad]`): dat komt letterlijk in het nieuws te staan. */
const TRAILING_TAG = /\s\[[a-z][a-z., ]*\]\.?$/;

/**
 * Controleert alle bestanden in `changes/` zonder iets te wijzigen.
 * @param {string} [directory] Map met de bestanden.
 * @returns {string[]} Foutmeldingen (leeg als alles klopt).
 */
function checkFragments(directory = CHANGES_DIR) {
  const problems = [];
  for (const name of listFragments(directory)) {
    try {
      const fragment = parseFragment(fs.readFileSync(path.join(directory, name), 'utf8'));
      for (const item of fragment.items) {
        const unknown = item.rights.filter((right) => !Roles.RIGHT_INFO[right]);
        if (unknown.length) problems.push(`changes/${name}: onbekend recht [${unknown.join(', ')}]; gebruik een recht uit shared/roles.js: ${item.text.slice(0, 60)}`);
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
 * Maakt van een nieuwspunt met een doelgroeptag achter de tekst (`'Tekst. [voorraad]' }`) een punt met `for:`.
 * @param {string} line Een regel uit releases.js.
 * @returns {string} De regel met de tag als doelgroep; ongewijzigd als er geen tag achteraan staat.
 */
function withTrailingTagAsAudience(line) {
  return line.replace(/^(\s*\{ text: '(?:[^'\\]|\\.)*?) \[([a-z][a-z., ]*)\]'( \},?)$/, (_match, start, tags, end) => {
    const rights = tags.split(',').map((right) => right.trim()).filter(Boolean).map((right) => `'${TAG_ALIASES[right] || right}'`);
    return `${start}', for: [${rights.join(', ')}]${end}`;
  });
}

/**
 * Controleert of twee versies van releases.js alleen in de doelgroepen (`for: [...]`) verschillen.
 * Een bestaande doelgroep wijzigen of weghalen, tekst, versies, datums en punten toevoegen of verwijderen geven false.
 * @param {string} before Inhoud op de basisbranch.
 * @param {string} after Inhoud in de PR.
 * @returns {boolean} True als alleen een `for:`-doelgroep is toegevoegd aan een punt dat er nog geen had.
 */
function audienceOnlyChange(before, after) {
  const audience = /,\s*for:\s*\[[^\]]*\]/;
  const beforeLines = String(before).split('\n');
  const afterLines = String(after).split('\n');
  if (beforeLines.length !== afterLines.length) return false;
  return beforeLines.every((line, index) => {
    const next = afterLines[index];
    const oldAudience = audience.exec(line);
    // Een bestaande doelgroep blijft ongewijzigd (alleen een tag die geen recht is, wordt het bijbehorende recht): verbreden of weghalen maakt een punt zichtbaar voor meer mensen.
    if (oldAudience) return line === next || line.replace(audience, (found) => found.replace(/'([a-z]+)'/g, (_tag, right) => `'${TAG_ALIASES[right] || right}'`)) === next;
    return line === next || line === next.replace(audience, '') || withTrailingTagAsAudience(line) === next;
  });
}

/**
 * Beoordeelt de wijzigingen van een pull request (zie .github/workflows/version.yml).
 * @param {{files: {status: string, name: string, similarity?: number, audienceOnly?: boolean}[], versionLineChanged: boolean, labels: string[]}} change Wat de PR wijzigt.
 * @returns {string[]} Foutmeldingen (leeg als de PR in orde is).
 */
function evaluatePullRequest(change) {
  const problems = [];
  const forbidden = ['hub/CHANGELOG.md', 'hub/frontend/nieuws/releases.js'];
  for (const file of change.files) {
    if (file.status === 'R' && file.similarity === 100) continue; // alleen verplaatst, inhoud ongewijzigd
    if (file.audienceOnly && file.name === 'hub/frontend/nieuws/releases.js') continue; // alleen de doelgroep (for:) van bestaande punten wijzigt
    if (forbidden.includes(file.name)) problems.push(`${file.name} wordt na het mergen automatisch bijgewerkt; haal deze wijziging uit de PR en zet de notes in changes/<naam>.md.`);
  }
  if (change.versionLineChanged) problems.push('Het versienummer in hub/backend/package.json wordt na het mergen automatisch verhoogd; haal die wijziging uit de PR.');
  const appChanged = change.files.some((file) => file.name.startsWith('hub/') && !forbidden.includes(file.name));
  const hasFragment = change.files.some((file) => file.status !== 'D' && /^changes\/(?!README\.md$)[^/]+\.md$/.test(file.name));
  if (appChanged && !hasFragment && !change.labels.includes('geen-releasenotes')) {
    problems.push('Voeg een bestand changes/<naam>.md toe met de releasenotes (zie changes/README.md), of geef de PR het label "geen-releasenotes" als er niets te melden is.');
  }
  return problems;
}

/**
 * Leest uit git wat de PR wijzigt ten opzichte van de basis en beoordeelt dat.
 * @param {string} baseRef Git-verwijzing van de basisbranch (bijv. origin/master).
 * @returns {string[]} Foutmeldingen.
 */
function checkPullRequest(baseRef) {
  /**
   * Voert een git-opdracht uit in de repository.
   * @param {...string} args Argumenten voor git.
   * @returns {string} De uitvoer.
   */
  const git = (...args) => execFileSync('git', args, { cwd: REPO_ROOT, encoding: 'utf8' });
  const files = git('diff', '--name-status', `${baseRef}...HEAD`).split('\n').filter(Boolean).map((line) => {
    const [status, ...rest] = line.split('\t');
    return { status: status[0], name: rest[rest.length - 1], oldName: rest[0], similarity: Number(status.slice(1)) || 0 };
  });
  // Het versienummer vergelijken we met het bestand op de oude plek, zodat een verplaatste map niet als wijziging telt.
  const packageEntry = files.find((file) => file.name === 'hub/backend/package.json');
  /**
   * Leest het versienummer uit package.json op een bepaald punt in git.
   * @param {string} ref Git-verwijzing.
   * @param {string} filePath Pad van package.json bij die verwijzing.
   * @returns {(string|null)} Het versienummer, of null als het bestand daar niet bestaat.
   */
  const versionOf = (ref, filePath) => { try { return JSON.parse(git('show', `${ref}:${filePath}`)).version; } catch (error) { return null; } };
  const versionLineChanged = Boolean(packageEntry) && versionOf(baseRef, packageEntry.oldName) !== versionOf('HEAD', packageEntry.name);
  const releasesEntry = files.find((file) => file.name === 'hub/frontend/nieuws/releases.js' && file.status === 'M');
  if (releasesEntry) {
    const baseText = git('show', `${baseRef}:${releasesEntry.oldName}`);
    releasesEntry.audienceOnly = audienceOnlyChange(baseText, git('show', `HEAD:${releasesEntry.name}`));
  }
  const labels = JSON.parse(process.env.PR_LABELS || '[]');
  return [...evaluatePullRequest({ files, versionLineChanged, labels }), ...checkFragments()];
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

module.exports = { parseFragment, nextVersion, renderRelease, listFragments, applyFragments, checkFragments, evaluatePullRequest, audienceOnlyChange };
