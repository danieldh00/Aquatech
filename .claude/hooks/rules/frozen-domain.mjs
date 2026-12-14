// Conversion: once a domain is being rebuilt in the new stack, its files in hub/ are frozen.
// Source: docs/omzetting/bevroren.json
//   { "domeinen": [ { "naam": "nieuws", "paden": ["hub/backend/src/platform/news.js", "hub/frontend/nieuws/"],
//                     "sinds": "2026-12-12", "reden": "in omzetting" } ] }
// A path ending in "/" freezes the whole directory. No file or an empty list: nothing is blocked.
// Optional "behalve": paths (same notation) that stay editable inside a frozen directory.
import { existsSync, readFileSync } from 'node:fs';
import { isAbsolute, join, relative, resolve } from 'node:path';
import { bashCommand, editedFile, isRecord } from '../lib/input.mjs';
import { writeTargets } from '../lib/shell.mjs';

export const name = 'frozen-domain';

export const FROZEN_FILE = 'docs/omzetting/bevroren.json';

/**
 * @typedef {{ naam: string, paden: string[], behalve: string[], sinds: string, reden: string }} FrozenDomain
 */

/**
 * Reads the frozen domains; a missing or unreadable file yields an empty list (never block by accident).
 * @param {string} projectDir
 * @returns {FrozenDomain[]}
 */
export function loadFrozenDomains(projectDir) {
  const file = join(projectDir, FROZEN_FILE);
  if (!existsSync(file)) return [];
  try {
    /** @type {unknown} */
    const data = JSON.parse(readFileSync(file, 'utf8'));
    const list = isRecord(data) && Array.isArray(data.domeinen) ? data.domeinen : [];
    return list.filter(isRecord).map((entry) => ({
      naam: typeof entry.naam === 'string' ? entry.naam : '(naamloos)',
      paden: Array.isArray(entry.paden) ? entry.paden.filter((pad) => typeof pad === 'string' && pad.startsWith('hub/')) : [],
      behalve: Array.isArray(entry.behalve) ? entry.behalve.filter((pad) => typeof pad === 'string') : [],
      sinds: typeof entry.sinds === 'string' ? entry.sinds : '',
      reden: typeof entry.reden === 'string' ? entry.reden : '',
    }));
  } catch {
    return [];
  }
}

/**
 * The frozen domain a project-relative path belongs to, or null.
 * @param {string} rel @param {FrozenDomain[]} domains
 */
export function frozenDomainOf(rel, domains) {
  /** @param {string} pad */
  const covers = (pad) => (pad.endsWith('*') ? rel.startsWith(pad.slice(0, -1)) : pad.endsWith('/') ? rel.startsWith(pad) || rel === pad.slice(0, -1) : rel === pad);
  return domains.find((domain) => domain.paden.some(covers) && !domain.behalve.some(covers)) ?? null;
}

/** @param {string} path @param {FrozenDomain} domain */
function message(path, domain) {
  const since = domain.sinds === '' ? '' : ` sinds ${domain.sinds}`;
  const reason = domain.reden === '' ? '' : ` (${domain.reden})`;
  return `${path} hoort bij het domein "${domain.naam}", dat in hub/ bevroren is${since}${reason}. Maak de wijziging in de nieuwe stack (backend/ en frontend/) of stem eerst af met de eigenaar. Lijst: ${FROZEN_FILE}.`;
}

/** @param {import('../lib/input.mjs').HookInput} input */
export function check(input) {
  const file = editedFile(input);
  const command = bashCommand(input);
  const targets = file !== null ? [file] : command === '' ? [] : writeTargets(command);
  if (targets.length === 0) return null;
  const domains = loadFrozenDomains(input.projectDir);
  if (domains.length === 0) return null;
  for (const target of targets) {
    const absolute = isAbsolute(target) ? target : resolve(input.cwd, target);
    const rel = relative(input.projectDir, absolute).split('\\').join('/');
    if (!rel.startsWith('hub/') && rel !== 'hub') continue;
    const domain = frozenDomainOf(rel, domains);
    if (domain !== null) return message(target, domain);
  }
  return null;
}
