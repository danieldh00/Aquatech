// WAL-archivering (structurele hiaten H-04): de app saneert de statusbestanden van de hostscripts en de bewaking beoordeelt ze.
const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { createWalArchive } = require('../src/platform/wal-archive');
const { createMonitoringChecks } = require('../src/platform/monitoring-checks');

const NOW = Date.parse('2026-11-30T12:00:00Z');
const HOUR = 3600 * 1000;

/**
 * Maakt een statusmap met de gegeven bestanden.
 * @param {object} files Bestandsnaam → inhoud (object).
 * @returns {string} De map.
 */
function statusDirWith(files) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-wal-'));
  for (const [name, content] of Object.entries(files)) fs.writeFileSync(path.join(dir, name), JSON.stringify(content));
  return dir;
}

/**
 * Een goede archiefstatus van nu, met eventuele afwijkingen.
 * @param {object} [extra] Velden die de standaard overschrijven.
 * @returns {object} Inhoud van wal-archive.json.
 */
const goodArchive = (extra = {}) => ({
  updatedAt: new Date(NOW - 5 * 60 * 1000).toISOString(), archiving: 'ok', lastArchivedAt: new Date(NOW - 20 * 60 * 1000).toISOString(), lastFailedAt: '',
  archivedCount: 120, failedCount: 0, lastBase: { name: 'base-20261130-031500.tar.gz.enc', at: new Date(NOW - 9 * HOUR).toISOString(), bytes: 123456 },
  baseCount: 7, oldestBaseAt: new Date(NOW - 6 * 24 * HOUR).toISOString(), wal: { files: 300, bytes: 9999999 }, keepBaseDays: 7, message: '', ...extra,
});

/**
 * Voert de controle wal-archivering uit op een statusmap.
 * @param {string} statusDir De map.
 * @returns {Promise<object>} De uitkomst van de controle.
 */
async function runWalCheck(statusDir) {
  const checks = createMonitoringChecks({ walArchive: createWalArchive({ statusDir }), runtimeStats: false });
  const check = checks.find((entry) => entry.key === 'wal-archivering');
  return check.run({ tenantId: 't', scope: 'platform', config: {}, now: () => NOW });
}

test('wal-archive: zonder statusmap niet ingericht, zonder bestand geen stand', () => {
  assert.deepStrictEqual(createWalArchive({}).view(), { configured: false, archive: null, pitrTest: null });
  const view = createWalArchive({ statusDir: statusDirWith({}) }).view();
  assert.strictEqual(view.configured, true);
  assert.strictEqual(view.archive, null);
});

test('wal-archive: saneert vreemde waarden en kapt af', () => {
  const dir = statusDirWith({
    'wal-archive.json': goodArchive({ archiving: 'wat-dan-ook', archivedCount: -5, failedCount: 'x', message: 'm'.repeat(1000) }),
    'pitr-test.json': { state: 'vreemd', walSegments: 3, base: 'base-x' },
  });
  const { archive, pitrTest } = createWalArchive({ statusDir: dir }).view();
  assert.strictEqual(archive.archiving, 'onbekend');
  assert.strictEqual(archive.archivedCount, 0);
  assert.strictEqual(archive.failedCount, 0);
  assert.strictEqual(archive.message.length, 300);
  assert.strictEqual(pitrTest.state, 'mislukt');
  assert.strictEqual(pitrTest.walSegments, 3);
});

test('bewaking wal-archivering: overslaan zonder status, ok, en de afwijkingen', async () => {
  assert.deepStrictEqual(await runWalCheck(statusDirWith({})), { skip: true });
  assert.deepStrictEqual(await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive() })), { ok: true });

  const failing = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ archiving: 'fout', lastFailedAt: new Date(NOW - 60000).toISOString() }) }));
  assert.strictEqual(failing.severity, 'fout');
  const off = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ archiving: 'uit' }) }));
  assert.strictEqual(off.severity, 'waarschuwing');
  const stale = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ updatedAt: new Date(NOW - 2 * HOUR).toISOString() }) }));
  assert.strictEqual(stale.severity, 'waarschuwing');
  const oldBase = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ lastBase: { name: 'b', at: new Date(NOW - 40 * HOUR).toISOString(), bytes: 1 } }) }));
  assert.strictEqual(oldBase.severity, 'waarschuwing');
  const veryOld = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ lastBase: { name: 'b', at: new Date(NOW - 80 * HOUR).toISOString(), bytes: 1 } }) }));
  assert.strictEqual(veryOld.severity, 'fout');
  const noBase = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive({ lastBase: { name: '', at: '', bytes: 0 } }) }));
  assert.strictEqual(noBase.severity, 'fout', 'zonder basisback-up is herstel tot op een moment niet mogelijk');
});

test('bewaking wal-archivering: mislukte of verouderde herstelproef', async () => {
  const failed = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive(), 'pitr-test.json': { state: 'mislukt', finishedAt: new Date(NOW - HOUR).toISOString(), message: 'WAL ontbreekt' } }));
  assert.strictEqual(failed.severity, 'fout');
  assert.match(failed.message, /WAL ontbreekt/);
  const old = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive(), 'pitr-test.json': { state: 'geslaagd', finishedAt: new Date(NOW - 12 * 24 * HOUR).toISOString() } }));
  assert.strictEqual(old.severity, 'waarschuwing');
  const fine = await runWalCheck(statusDirWith({ 'wal-archive.json': goodArchive(), 'pitr-test.json': { state: 'geslaagd', finishedAt: new Date(NOW - 2 * 24 * HOUR).toISOString() } }));
  assert.deepStrictEqual(fine, { ok: true });
});
