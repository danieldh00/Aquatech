// Tweestapsverificatie verplicht voor beheerders en hoofdbeheerders (aanvalsanalyse 1.50.4, AV-01): zonder 2FA alleen
// Mijn profiel en de API die nodig is om 2FA aan te zetten; andere rollen merken er niets van. De testhulp zet de regel
// standaard uit (test/helpers/fast-scrypt.js); dit bestand zet hem expres aan.

const test = require('node:test');
const assert = require('node:assert');
process.env.ADMIN_TOTP_REQUIRED = '1';
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const totp = require('../src/beveiliging/totp');
const { createLogin, createClient, listen } = require('./helpers/http-client');

const PASSWORD = 'Tuin-Plan-2026!';
const SECRET = 't'.repeat(64);

/**
 * Start een app met een beheerder (baas) en een installateur (ivo), beide zonder 2FA.
 * @param {object} [env] Extra omgevingswaarden voor createApp.
 * @returns {Promise<{ server: object, base: string, login: Function }>} De draaiende app en een inlogfunctie.
 */
async function start(env = {}) {
  const db = openDb();
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  await store.createAccount(tenantId, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PASSWORD });
  await store.createAccount(tenantId, { username: 'ivo', displayName: 'Ivo', role: 'installateur', password: PASSWORD });
  const app = createApp({ env: { AUTO_WORK_ORDER: '0', ...env }, secret: SECRET, db, loginDelayMs: 0 });
  const { server, base } = await listen(app);
  return { server, base, login: createLogin(base, { password: PASSWORD, extraBody: { mustChangePassword: false } }) };
}

test('beheerder zonder 2FA komt alleen bij Mijn profiel en het aanzetten van 2FA', async () => {
  const { server, base, login } = await start();
  try {
    const baas = await login('baas');
    const blocked = await baas.get('/app/api/plans');
    assert.strictEqual(blocked.status, 403);
    assert.strictEqual(blocked.body.error, 'totp_setup_required');
    assert.strictEqual((await baas.get('/app/beheer/api/admin/users')).status, 403, 'ook via het adres van een module');
    assert.strictEqual((await baas.post('/app/api/quotes', { data: {} })).status, 403);
    for (const open of ['/app/api/me', '/app/api/config', '/app/api/account/totp', '/app/api/account/profile']) {
      assert.strictEqual((await baas.get(open)).status, 200, `${open} blijft bereikbaar`);
    }
    // Pagina's sturen (relatief) door naar Mijn profiel; die pagina zelf en de bestanden blijven bereikbaar.
    const pages = createClient(base, { jar: baas.jar, followRedirects: false });
    assert.strictEqual((await pages.get('/app/')).location, 'profiel/?tweestaps=verplicht');
    assert.strictEqual((await pages.get('/app/beheer/')).location, '../profiel/?tweestaps=verplicht');
    assert.strictEqual((await pages.get('/app/profiel/')).status, 200);
    assert.strictEqual((await pages.get('/app/shared/common.js')).status, 200);
<<<<<<< HEAD
    // Buiten de app (webshop, of zonder shop de doorverwijzing naar app/) en de openbare pagina's en routes: geen poort.
    assert.strictEqual((await pages.get('/')).location, 'app/');
    assert.strictEqual((await pages.get('/app/openbaar/offerte.html')).status, 200);
    assert.notStrictEqual((await baas.get('/app/api/public/quote')).body?.error, 'totp_setup_required');
=======
>>>>>>> origin/master

    // Aanzetten (wachtwoord + eerste code) heft de blokkade direct op, zonder opnieuw in te loggen.
    const setup = await baas.post('/app/api/account/totp/setup', { password: PASSWORD });
    assert.strictEqual(setup.status, 200);
    const confirm = await baas.post('/app/api/account/totp/confirm', { code: totp.codeAt(setup.body.secret, totp.stepOf(Date.now())) });
    assert.strictEqual(confirm.status, 200);
    assert.strictEqual((await baas.get('/app/api/plans')).status, 200);
    assert.strictEqual((await pages.get('/app/')).status, 200);
  } finally {
    server.close();
  }
});

test('andere rollen merken niets van de verplichting', async () => {
  const { server, login } = await start();
  try {
    const ivo = await login('ivo');
    assert.strictEqual((await ivo.get('/app/api/plans')).status, 200);
  } finally {
    server.close();
  }
});

test('noodschakelaar ADMIN_TOTP_REQUIRED=0 zet de verplichting uit', async () => {
  const { server, login } = await start({ ADMIN_TOTP_REQUIRED: '0' });
  try {
    const baas = await login('baas');
    assert.strictEqual((await baas.get('/app/api/plans')).status, 200);
  } finally {
    server.close();
  }
});
