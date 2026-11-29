// De inloglimiet per adres telt alleen mislukte pogingen (FU-27): veel geslaagde logins sluiten niemand buiten,
// en een geslaagde login zet de teller van mislukte pogingen niet terug.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createClient, listen } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

test('geslaagde logins tellen niet mee; mislukte wel, ook als er geslaagde tussen zitten', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW, mustChangePassword: false });
  const { server, base } = await listen(createApp({ secret: 't'.repeat(64), db, loginDelayMs: 0 }));
  servers.push(server);
  const client = createClient(base);
  for (let attempt = 0; attempt < 12; attempt += 1) {
    assert.strictEqual((await client.post('/app/api/auth/login', { username: 'baas', password: PW })).status, 200, `geslaagde login ${attempt + 1}`);
  }
  let blocked = false;
  for (let attempt = 0; attempt < 15 && !blocked; attempt += 1) {
    const wrong = await client.post('/app/api/auth/login', { username: `onbekend${attempt}`, password: 'fout-wachtwoord-123' });
    if (wrong.status === 429) blocked = true;
    else assert.strictEqual(wrong.status, 401);
    const good = await client.post('/app/api/auth/login', { username: 'baas', password: PW });
    if (good.status === 429) blocked = true;
  }
  assert.ok(blocked, 'na tien mislukte pogingen is het adres dicht, ook al zitten er geslaagde logins tussen');
});
