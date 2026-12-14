// Test environment of the new stack (servertaak 025, ops/servertaken/0003-proef-verversen.sh): the app runs nothing
// there itself. It only shows the state the host script writes and places a "refresh" request, like the restore
// test (platform/restore-test.js):
//
// - status directory (UPDATE_STATUS_DIR, read-only): `proef.json` {state bezig|klaar|mislukt, message, at, startedAt};
// - request directory (UPDATE_REQUEST_DIR): `proef-verversen.json` = refresh (a path unit on the host starts the script,
//   which removes the request first and trusts nothing else in the file);
// - status directory: `proef-fout.log` = the last log lines of a failed refresh (the script strips passwords and
//   keys); only shown when the state is failed, so nobody has to scroll in a terminal.
// @ts-check
const fs = require('fs');
const path = require('path');
const { readJsonFile, writeJsonFile, cleanTime, cleanText } = require('./system-update');

const STATES = ['bezig', 'klaar', 'mislukt'];
const REQUEST_FILE = 'proef-verversen.json';
const STATUS_FILE = 'proef.json';
const FAILURE_LOG = 'proef-fout.log';
// Limits for the failure log: enough for the cause, never a large file in memory.
const LOG_MAX_BYTES = 64 * 1024;
const LOG_MAX_LINES = 80;
const LOG_LINE_MAX = 300;
// A refresh takes minutes; a script that stopped hard leaves "bezig" behind, after this maximum it no longer counts.
const RUNNING_MAX_MS = 60 * 60 * 1000;

/**
 * Reads the last lines of the failure log: only a regular file (no symlink), bounded, without control characters.
 * @param {string} statusDir Status directory of the host.
 * @returns {string} The lines (empty when there is no log).
 */
function readFailureLog(statusDir) {
  const file = path.join(statusDir, FAILURE_LOG);
  try {
    // O_NOFOLLOW: a symlink already fails on open; the check is on the opened file itself (no race between check and
    // read). O_NONBLOCK: a FIFO placed there opens without waiting for a writer, and the isFile check then refuses it.
    const handle = fs.openSync(file, fs.constants.O_RDONLY | fs.constants.O_NOFOLLOW | fs.constants.O_NONBLOCK);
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
 * Creates the controls of the test environment.
 * @param {object} options statusDir and requestDir (empty = not set up), now (for tests).
 * @param {string} options.statusDir Status directory of the host.
 * @param {string} options.requestDir Request directory.
 * @param {() => number} [options.now] Current time in ms.
 * @returns {{ view: () => object, requestRefresh: (by: { userId: string }) => { error?: string, status?: number, message?: string } }} The controls.
 */
function createProefomgeving({ statusDir, requestDir, now = Date.now }) {
  /**
   * The state for the screen: only fixed, sanitized fields.
   * @returns {{ configured: boolean, installed: boolean, requested: boolean, state: string|null, message: string, at: string|null, startedAt: string|null, log: string }} The state.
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
   * Places the "refresh" request.
   * @param {{ userId: string }} by Who asks.
   * @returns {{ error?: string, status?: number, message?: string }} Empty on success, otherwise the error.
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
