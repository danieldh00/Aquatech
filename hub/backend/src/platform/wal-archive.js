// WAL-archivering en herstel tot op een moment (structurele hiaten H-04): de app leest alleen wat de hostscripts
// deploy/apps01/wal/wal-backup.sh (`update/status/wal-archive.json`) en pitr-restore.sh (`update/status/pitr-test.json`)
// neerzetten en saneert dat. De app voert niets uit; de bewaking (monitoring-checks.js) en Beheer lezen deze weergave.
// @ts-check
const { readJsonFile, cleanTime, cleanText } = require('./system-update');

const ARCHIVING = ['ok', 'fout', 'uit', 'onbekend'];
const PITR_STATES = ['geslaagd', 'mislukt'];

/**
 * Een niet-negatief geheel getal, anders 0.
 * @param {*} value Invoer.
 * @returns {number} Het getal.
 */
function cleanCount(value) {
  const number = Number(value);
  return Number.isFinite(number) && number >= 0 ? Math.floor(number) : 0;
}

/**
 * Maakt de koppeling met de statusbestanden van de WAL-archivering.
 * @param {{ statusDir?: string }} options De statusmap (UPDATE_STATUS_DIR); leeg = niet ingericht op deze server.
 * @returns {{ view: () => object }} view() geeft de gesaneerde stand.
 */
function createWalArchive({ statusDir = '' } = {}) {
  /**
   * De stand van de archivering en van de laatste herstelproef.
   * @returns {{ configured: boolean, archive: object|null, pitrTest: object|null }} `archive` is null zolang servertaak 024
   *   niet gedaan is (geen statusbestand); `pitrTest` is null zolang er nog geen proef is gedraaid.
   */
  function view() {
    if (!statusDir) return { configured: false, archive: null, pitrTest: null };
    const raw = readJsonFile(statusDir, 'wal-archive.json');
    const base = raw && typeof raw.lastBase === 'object' && raw.lastBase ? raw.lastBase : {};
    const wal = raw && typeof raw.wal === 'object' && raw.wal ? raw.wal : {};
    const archive = raw ? {
      updatedAt: cleanTime(raw.updatedAt),
      archiving: ARCHIVING.includes(raw.archiving) ? raw.archiving : 'onbekend',
      lastArchivedAt: cleanTime(raw.lastArchivedAt),
      lastFailedAt: cleanTime(raw.lastFailedAt),
      archivedCount: cleanCount(raw.archivedCount),
      failedCount: cleanCount(raw.failedCount),
      lastBase: { name: cleanText(base.name, 80), at: cleanTime(base.at), bytes: cleanCount(base.bytes) },
      baseCount: cleanCount(raw.baseCount),
      oldestBaseAt: cleanTime(raw.oldestBaseAt),
      wal: { files: cleanCount(wal.files), bytes: cleanCount(wal.bytes) },
      keepBaseDays: cleanCount(raw.keepBaseDays),
      message: cleanText(raw.message, 300),
    } : null;
    const proof = readJsonFile(statusDir, 'pitr-test.json');
    const pitrTest = proof ? {
      state: PITR_STATES.includes(String(proof.state)) ? String(proof.state) : 'mislukt',
      startedAt: cleanTime(proof.startedAt),
      finishedAt: cleanTime(proof.finishedAt),
      durationSec: cleanCount(proof.durationSec),
      base: cleanText(proof.base, 80),
      walSegments: cleanCount(proof.walSegments),
      message: cleanText(proof.message, 300),
    } : null;
    return { configured: true, archive, pitrTest };
  }
  return { view };
}

module.exports = { createWalArchive };
