// Proefomgeving van de nieuwe stack (servertaak 025, ops/servertaken/0003-proef-verversen.sh): de app draait daar niets
// zelf. Ze toont alleen de stand die het hostscript schrijft en zet een aanvraag "verversen" klaar, net als de
// hersteltest (platform/restore-test.js):
//
// - statusmap (UPDATE_STATUS_DIR, alleen-lezen): `proef.json` {state bezig|klaar|mislukt, message, at, startedAt};
// - aanvraagmap (UPDATE_REQUEST_DIR): `proef-verversen.json` = verversen (een path-unit op de host start het script,
//   dat de aanvraag eerst weghaalt en verder niets uit het bestand vertrouwt).
// @ts-check
const fs = require('fs');
const path = require('path');
const { readJsonFile, writeJsonFile, cleanTime, cleanText } = require('./system-update');

const STATES = ['bezig', 'klaar', 'mislukt'];
const REQUEST_FILE = 'proef-verversen.json';
const STATUS_FILE = 'proef.json';
// Een verversing duurt minuten; een script dat hard stopte laat "bezig" staan, na dit maximum telt dat niet meer.
const RUNNING_MAX_MS = 60 * 60 * 1000;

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
   * @returns {{ configured: boolean, installed: boolean, requested: boolean, state: string|null, message: string, at: string|null, startedAt: string|null }} De stand.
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
