// Proefomgeving van de nieuwe stack (servertaak 025, ops/servertaken/0003-proef-verversen.sh): de app draait daar niets
// zelf. Ze toont alleen de stand die het hostscript schrijft en zet een aanvraag "verversen" klaar, net als de
// hersteltest (platform/restore-test.js):
//
// - statusmap (UPDATE_STATUS_DIR, alleen-lezen): `proef.json` {state bezig|klaar|mislukt, message, at, startedAt};
// - aanvraagmap (UPDATE_REQUEST_DIR): `proef-verversen.json` = verversen (een path-unit op de host start het script,
//   dat de aanvraag eerst weghaalt en verder niets uit het bestand vertrouwt);
// - statusmap: `proef-fout.log` = de laatste logregels van een mislukte verversing (het script haalt wachtwoorden en
//   sleutels eruit); alleen getoond als de stand mislukt is, zodat niemand in de terminal hoeft te scrollen.
// @ts-check
const fs = require('fs');
const path = require('path');
const { readJsonFile, writeJsonFile, cleanTime, cleanText } = require('./system-update');

const STATES = ['bezig', 'klaar', 'mislukt'];
const REQUEST_FILE = 'proef-verversen.json';
const STATUS_FILE = 'proef.json';
const FAILURE_LOG = 'proef-fout.log';
// Grenzen voor het foutlog: genoeg voor de oorzaak, nooit een groot bestand in het geheugen.
const LOG_MAX_BYTES = 64 * 1024;
const LOG_MAX_LINES = 80;
const LOG_LINE_MAX = 300;
// Een verversing duurt minuten; een script dat hard stopte laat "bezig" staan, na dit maximum telt dat niet meer.
const RUNNING_MAX_MS = 60 * 60 * 1000;

/**
 * Leest de laatste regels van het foutlog: alleen een gewoon bestand (geen symlink), begrensd, zonder stuurtekens.
 * @param {string} statusDir Statusmap van de host.
 * @returns {string} De regels (leeg als er geen log is).
 */
function readFailureLog(statusDir) {
  const file = path.join(statusDir, FAILURE_LOG);
  try {
    // O_NOFOLLOW: een symlink faalt al bij openen; de controle gaat over het geopende bestand zelf (geen race tussen controle en lezen).
    const handle = fs.openSync(file, fs.constants.O_RDONLY | fs.constants.O_NOFOLLOW);
    try {
      const stat = fs.fstatSync(handle);
      if (!stat.isFile()) return '';
      const length = Math.min(stat.size, LOG_MAX_BYTES);
      const buffer = Buffer.alloc(length);
      fs.readSync(handle, buffer, 0, length, stat.size - length);
      return buffer.toString('utf8').split('\n')
        .map((line) => line.replace(/[\u0000-\u0008\u000b-\u001f\u007f]/g, '').slice(0, LOG_LINE_MAX))
        .slice(-LOG_MAX_LINES).join('\n').trim();
    } finally {
      fs.closeSync(handle);
    }
  } catch {
    return '';
  }
}

/**
 * Maakt de bediening van de proefomgeving.
 * @param {object} options statusDir en requestDir (leeg = niet ingericht), now (voor tests).
 * @param {string} options.statusDir Statusmap van de host.
 * @param {string} options.requestDir Aanvraagmap.
 * @param {() => number} [options.now] Huidige tijd in ms.
 * @returns {{ view: () => object, requestRefresh: (by: { userId: string }) => { error?: string, status?: number, message?: string } }} De bediening.
 */
function createProefomgeving({ statusDir, requestDir, now = Date.now }) {
  /**
   * De stand voor het scherm: alleen vaste, gesaneerde velden.
   * @returns {{ configured: boolean, installed: boolean, requested: boolean, state: string|null, message: string, at: string|null, startedAt: string|null, log: string }} De stand.
   */
  function view() {
    const configured = Boolean(statusDir && requestDir);
    const raw = configured ? readJsonFile(statusDir, STATUS_FILE) : null;
    let state = raw && STATES.includes(raw.state) ? raw.state : null;
    const startedAt = raw ? cleanTime(raw.startedAt) : null;
    if (state === 'bezig' && (!startedAt || now() - Date.parse(startedAt) > RUNNING_MAX_MS)) state = 'mislukt';
    let requested = false;
    if (configured) {
      try { requested = fs.lstatSync(path.join(requestDir, REQUEST_FILE)).isFile(); } catch { requested = false; }
    }
    return {
      configured,
      installed: Boolean(raw),
      requested,
      state,
      message: raw ? cleanText(raw.message, 200) : '',
      at: raw ? cleanTime(raw.at) : null,
      startedAt,
      log: state === 'mislukt' ? readFailureLog(statusDir) : '',
    };
  }

  /**
   * Zet de aanvraag "verversen" klaar.
   * @param {{ userId: string }} by Wie het vraagt.
   * @returns {{ error?: string, status?: number, message?: string }} Leeg bij succes, anders de fout.
   */
  function requestRefresh(by) {
    const current = view();
    if (!current.configured) return { error: 'not_configured', status: 409, message: 'De statusmappen van de server zijn niet ingericht.' };
    if (!current.installed) return { error: 'not_installed', status: 409, message: 'De proefomgeving is nog niet ingericht (servertaak 025).' };
    if (current.requested || current.state === 'bezig') return { error: 'busy', status: 409, message: 'De proefomgeving wordt al ververst.' };
    writeJsonFile(requestDir, REQUEST_FILE, { requestedAt: new Date(now()).toISOString(), userId: by.userId });
    return {};
  }

  return { view, requestRefresh };
}

module.exports = { createProefomgeving };
