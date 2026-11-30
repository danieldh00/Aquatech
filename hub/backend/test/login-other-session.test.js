// FU-33: een bestaande sessie van een andere organisatie houdt het inloggen
// bij een andere organisatie niet tegen.

const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const PASSWORD = 'Tuin-Plan-2026!';

test('inloggen bij een andere organisatie werkt met een sessie van de eerste organisatie in dezelfde browser', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PASSWORD }, { mustChangePassword: false });
  await store.createAccount(other.id, { username: 'vreemd', displayName: 'Vreemd', role: 'beheerder', password: PASSWORD }, { mustChangePassword: false });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: 'w'.repeat(64), db, loginDelayMs: 0 }));
  try {
    const browser = await createLogin(base, { password: PASSWORD })('baas');
    const relogin = await browser.post('/app/api/auth/login', { username: 'vreemd', password: PASSWORD, tenant: 'ander' });
    assert.strictEqual(relogin.status, 200, JSON.stringify(relogin.body));
    assert.strictEqual((await browser.get('/app/api/me')).body.user.username, 'vreemd');
  } finally { server.close(); }
});
