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
    // Ook met andere hoofdletters en een slash aan het eind, zoals Express ze routeert.
    const back = await createLogin(base, { password: PASSWORD })('baas');
    const variant = await back.post('/app/api/Auth/Login/', { username: 'vreemd', password: PASSWORD, tenant: 'ander' });
    assert.strictEqual(variant.status, 200, JSON.stringify(variant.body));
    // Een openbare klantlink met de sessie van een andere organisatie wordt niet door de sessie gehinderd.
    const publicLink = await back.get('/app/api/Public/quote');
    assert.notStrictEqual(publicLink.status, 500);
  } finally { server.close(); }
});
