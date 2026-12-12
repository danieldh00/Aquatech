// Bewaakt dat elke instelling van de oude app (hub/backend/src/platform/settings.js, FIELDS) een regel heeft in de
// overnamelijst van de nieuwe app (backend/app/Domains/Settings/Legacy/LegacySettingsMap.php, ADR 0085). Draait mee
// met `inventaris.mjs --check`, dus ook als alleen hub/ verandert; de PHP-test LegacySettingsMapTest doet hetzelfde
// vanaf de kant van de backend.
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const OLD_FILE = 'hub/backend/src/platform/settings.js';
const MAP_FILE = 'backend/app/Domains/Settings/Legacy/LegacySettingsMap.php';

/**
 * Haalt de namen van de instellingen uit het FIELDS-blok van de oude app.
 * @param {string} source Inhoud van settings.js.
 * @returns {string[]} De namen, in volgorde.
 */
export function oldSettingKeys(source) {
  const start = source.indexOf('const FIELDS = {');
  const end = source.indexOf('\n};', start);
  if (start < 0 || end < 0) return [];
  return [...source.slice(start, end).matchAll(/^ {2}([A-Za-z][A-Za-z0-9]*): \{/gm)].map((match) => match[1]);
}

/**
 * Haalt de oude sleutels uit de constante MAP van LegacySettingsMap.php.
 * @param {string} source Inhoud van het PHP-bestand.
 * @returns {string[]} De sleutels.
 */
export function mappedKeys(source) {
  const start = source.indexOf('public const array MAP = [');
  const end = source.indexOf('\n    ];', start);
  if (start < 0 || end < 0) return [];
  return [...source.slice(start, end).matchAll(/^ {8}'([A-Za-z0-9]+)' => \['status'/gm)].map((match) => match[1]);
}

/**
 * Vergelijkt beide lijsten. Ontbreekt een van de bestanden (testmap zonder hub/), dan is er niets te controleren.
 * @param {string} root Repo-root.
 * @returns {string[]} De problemen (leeg = in orde).
 */
export function checkSettings(root) {
  const oldPath = join(root, OLD_FILE);
  const mapPath = join(root, MAP_FILE);
  if (!existsSync(oldPath) || !existsSync(mapPath)) return [];
  const old = oldSettingKeys(readFileSync(oldPath, 'utf8'));
  const mapped = new Set(mappedKeys(readFileSync(mapPath, 'utf8')));
  const oldSet = new Set(old);
  const problems = [];
  if (!old.length) problems.push(`Geen instellingen gevonden in ${OLD_FILE} (FIELDS): pas instellingen.mjs aan.`);
  for (const key of old) if (!mapped.has(key)) problems.push(`Instelling "${key}" van de oude app staat niet in ${MAP_FILE}: geef haar een status (overgenomen, elders, geparkeerd of niet met reden).`);
  for (const key of mapped) if (!oldSet.has(key)) problems.push(`"${key}" staat in ${MAP_FILE} maar niet (meer) in de oude app: haal de regel weg.`);
  return problems;
}
