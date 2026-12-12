// Routes van de proefomgeving van de nieuwe stack (platform/proefomgeving-routes.js): wie mag, niet ingericht,
// verversen aanvragen, dubbel aanvragen, een vastgelopen run en het auditlog.

const test = require('node:test');
const assert = require('node:assert');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createProefomgeving } = require('../src/platform/proefomgeving');
const { createClient, createLogin, listen } = require('./helpers/http-client');

const SECRET = 'p'.repeat(64);
const PW = 'Tuin-Plan-2026!';

/**
 * Testserver met statusmap en aanvraagmap: beheerder 'bert' en installateur 'kees' in de hoofdtenant.
 * @returns {Promise<object>} server, base, as, store, main, statusDir en requestDir.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'bert', displayName: 'Bert', role: 'beheerder', password: PW }, { mustChangePassword: false });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW }, { mustChangePassword: false });
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-proef-'));
  const statusDir = path.join(root, 'status');
  const requestDir = path.join(root, 'request');
  fs.mkdirSync(statusDir);
  fs.mkdirSync(requestDir);
  const app = createApp({ secret: SECRET, db, env: { UPDATE_STATUS_DIR: statusDir, UPDATE_REQUEST_DIR: requestDir }, loginDelayMs: 0 });
  const { server, base } = await listen(app);
  return { server, base, as: createLogin(base, { password: PW }), store, main, statusDir, requestDir };
}

test('API: alleen de hoofdbeheerder, niet ingericht, verversen, dubbel aanvragen en auditlog', async () => {
  const { server, base, as, store, main, statusDir, requestDir } = await setup();
  try {
    const bert = await as('bert');
    const kees = await as('kees');
    assert.strictEqual((await createClient(base).get('/app/api/admin/proefomgeving')).status, 401);
    assert.strictEqual((await kees.get('/app/api/admin/proefomgeving')).status, 403);
    assert.strictEqual((await kees.post('/app/api/admin/proefomgeving/verversen', {})).status, 403);

    const before = await bert.get('/app/api/admin/proefomgeving');
    assert.strictEqual(before.status, 200);
    assert.strictEqual(before.body.installed, false);
    const notInstalled = await bert.post('/app/api/admin/proefomgeving/verversen', {});
    assert.strictEqual(notInstalled.status, 409);
    assert.strictEqual(notInstalled.body.error, 'not_installed');
    assert.ok(!fs.existsSync(path.join(requestDir, 'proef-verversen.json')));

    fs.writeFileSync(path.join(statusDir, 'proef.json'), JSON.stringify({ state: 'klaar', message: 'Proefomgeving ververst', at: '2026-12-12T18:00:00Z', startedAt: '2026-12-12T17:55:00Z', token: 'geheim' }));
    const view = await bert.get('/app/api/admin/proefomgeving');
    assert.deepStrictEqual(view.body, { configured: true, installed: true, requested: false, state: 'klaar', message: 'Proefomgeving ververst', at: '2026-12-12T18:00:00.000Z', startedAt: '2026-12-12T17:55:00.000Z', log: '' });

    const started = await bert.post('/app/api/admin/proefomgeving/verversen', {});
    assert.strictEqual(started.status, 202);
    assert.strictEqual(started.body.requested, true);
    assert.ok(fs.existsSync(path.join(requestDir, 'proef-verversen.json')));
    assert.strictEqual((await bert.post('/app/api/admin/proefomgeving/verversen', {})).status, 409);

    const actions = store.listAudit(main, { limit: 50 }).items.map((row) => row.action);
    assert.ok(actions.includes('proefomgeving_verversen'));
  } finally {
    server.close();
  }
});

test('stand: een run die langer dan een uur "bezig" staat telt als mislukt; zonder mappen niets', () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-proef-'));
  fs.writeFileSync(path.join(root, 'proef.json'), JSON.stringify({ state: 'bezig', startedAt: '2026-12-12T10:00:00Z', at: '2026-12-12T10:00:00Z' }));
  const stuck = createProefomgeving({ statusDir: root, requestDir: root, now: () => Date.parse('2026-12-12T12:00:00Z') });
  assert.strictEqual(stuck.view().state, 'mislukt');
  assert.deepStrictEqual(stuck.requestRefresh({ userId: 'u' }), {});
  const running = createProefomgeving({ statusDir: root, requestDir: path.join(root, 'leeg'), now: () => Date.parse('2026-12-12T10:10:00Z') });
  fs.mkdirSync(path.join(root, 'leeg'));
  assert.strictEqual(running.view().state, 'bezig');
  assert.strictEqual(running.requestRefresh({ userId: 'u' }).error, 'busy');
  const none = createProefomgeving({ statusDir: '', requestDir: '' });
  assert.strictEqual(none.view().configured, false);
  assert.strictEqual(none.requestRefresh({ userId: 'u' }).error, 'not_configured');
});

test('stand: bij mislukt de laatste logregels (begrensd, zonder stuurtekens), anders niets; een symlink nooit', () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'aqt-proef-'));
  const proef = createProefomgeving({ statusDir: root, requestDir: root });
  const lines = Array.from({ length: 120 }, (_, index) => `regel ${index}`);
  lines.push(`web-1 | connect() failed (111)\u001b[31m ${'x'.repeat(400)}`);
  fs.writeFileSync(path.join(root, 'proef-fout.log'), lines.join('\n'));
  fs.writeFileSync(path.join(root, 'proef.json'), JSON.stringify({ state: 'klaar', at: '2026-12-12T10:00:00Z', startedAt: '2026-12-12T10:00:00Z' }));
  assert.strictEqual(proef.view().log, '');
  fs.writeFileSync(path.join(root, 'proef.json'), JSON.stringify({ state: 'mislukt', message: 'Verversen mislukt', at: '2026-12-12T10:00:00Z', startedAt: '2026-12-12T10:00:00Z' }));
  const log = proef.view().log.split('\n');
  assert.strictEqual(log.length, 80);
  assert.strictEqual(log[0], 'regel 41');
  assert.ok(log[79].startsWith('web-1 | connect() failed (111)[31m'));
  assert.strictEqual(log[79].length, 300);
  fs.rmSync(path.join(root, 'proef-fout.log'));
  fs.symlinkSync('/etc/passwd', path.join(root, 'proef-fout.log'));
  assert.strictEqual(proef.view().log, '');
});
