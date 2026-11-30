// Vangnet voor de klantrol (aanvalsanalyse 1.50.4, AV-02): iedereen kan zich in de webshop registreren en is dan een
// ingelogde klant in de hoofdtenant. De database-afscherming geldt voor de hele organisatie, dus alleen de rechten per
// route scheiden een klant van de bedrijfsgegevens. Deze test roept elke /api-route aan als klant en eist dat alleen de
// routes in KLANT_BEREIKBAAR verder komen dan 401/403/404/405/409/429. Een nieuwe route die een klant mag gebruiken komt
// bewust in die lijst; een route die per ongeluk openstaat laat de test falen.

const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, listen } = require('./helpers/http-client');

const PASSWORD = 'Tuin-Plan-2026!';
const SECRET = 'k'.repeat(64);
const SAMPLE_ID = '3f2b6c1e-8a4d-4c2b-9e7f-1a2b3c4d5e6f';
/** Antwoorden die betekenen dat de klant er niet doorheen komt. */
const BLOCKED = new Set([401, 403, 404, 405, 409, 429]);
/** Routes die de sessie beëindigen of wisselen; die slaan we over (ze zouden de rest van de test uitloggen). */
const SKIP = /logout|environment|impersonation/;

/** Routes waar een klant (bewust) verder komt dan de rechtencontrole, als "METHODE pad". */
const KLANT_BEREIKBAAR = new Set([
  'GET /api/health', 'GET /api/auth/status', 'GET /api/setup', 'GET /api/me', 'GET /api/config', 'GET /api/environments',
  'POST /api/auth/login',
  'GET /api/account/profile', 'PUT /api/account/profile', 'POST /api/account/password',
  'GET /api/account/totp', 'POST /api/account/totp/setup', 'POST /api/account/totp/confirm', 'POST /api/account/totp/disable',
  'GET /api/plans', 'POST /api/plans', 'PUT /api/plans/:id', 'GET /api/plan/status', 'GET /api/plan/learned',
  'POST /api/plan/analyze', 'POST /api/plan/learn',
  'GET /api/public/drawing', 'GET /api/public/planner-catalog', 'POST /api/public/invoice-payment/:invoiceId/webhook',
  'GET /api/search', 'GET /api/quote-profile', 'GET /api/quotes', 'POST /api/quotes/:id/respond',
  'GET /api/news', 'POST /api/news/seen', 'GET /api/sprinkler-library', 'GET /api/catalog', 'GET /api/tasks',
  'GET /api/portal', 'GET /api/portal/requests', 'POST /api/portal/requests', 'POST /api/portal/workorders/:id/appointment',
  'GET /api/support', 'POST /api/support', 'DELETE /api/support', 'GET /api/address-lookup',
]);

/**
 * Alle routes van de app als [methode, pad], ook die in routers met een eigen stack.
 * @param {Array} stack De stack van de Express-router.
 * @param {Array} found Verzamelde routes.
 * @returns {Array} De routes.
 */
function routesOf(stack, found = []) {
  for (const layer of stack) {
    if (layer.route) {
      for (const method of Object.keys(layer.route.methods)) {
        for (const routePath of [].concat(layer.route.path)) if (typeof routePath === 'string') found.push([method.toUpperCase(), routePath]);
      }
    } else if (layer.handle && layer.handle.stack) routesOf(layer.handle.stack, found);
  }
  return found;
}

test('klant komt alleen bij de routes die daarvoor bedoeld zijn (AV-02)', async () => {
  const db = openDb();
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  await store.createAccount(tenantId, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PASSWORD });
  await store.createAccount(tenantId, { username: 'klaas', displayName: 'Klaas', role: 'klant', password: PASSWORD });
  const app = createApp({ env: { AUTO_WORK_ORDER: '0' }, secret: SECRET, db });
  const routes = [...new Map(routesOf(app._router.stack).filter(([, routePath]) => routePath.startsWith('/api/') && !SKIP.test(routePath))
    .map((route) => [route.join(' '), route])).values()];
  const { server, base } = await listen(app);
  try {
    const klaas = await createLogin(base, { password: PASSWORD, extraBody: { mustChangePassword: false } })('klaas');
    const reached = [];
    for (const [method, routePath] of routes) {
      const url = `/app${routePath.replace(/:[A-Za-z]+/g, SAMPLE_ID)}`;
      const response = method === 'GET' ? await klaas.get(url) : method === 'DELETE' ? await klaas.del(url, {}) : await klaas[method.toLowerCase()](url, {});
      if (!BLOCKED.has(response.status)) reached.push(`${method} ${routePath}`);
    }
    const unexpected = reached.filter((key) => !KLANT_BEREIKBAAR.has(key));
    assert.deepStrictEqual(unexpected, [], `klant komt onverwacht bij: ${unexpected.join(', ')}`);
    assert.ok(routes.length > 300, 'de routes van de app zijn gevonden');
  } finally {
    server.close();
  }
});

test('klant krijgt via een route met id niets van een andere klant of van het bedrijf (AV-02, IDOR)', async () => {
  const db = openDb();
  const store = createStore(db);
  const tenantId = store.ensureTenant().id;
  for (const [username, role] of [['baas', 'beheerder'], ['klaas', 'klant'], ['piet', 'klant']]) {
    await store.createAccount(tenantId, { username, displayName: username, role, password: PASSWORD });
  }
  const app = createApp({ env: { AUTO_WORK_ORDER: '0' }, secret: SECRET, db });
  const routes = routesOf(app._router.stack).filter(([, routePath]) => routePath.startsWith('/api/') && routePath.includes(':')
    && !routePath.startsWith('/api/public/') && !SKIP.test(routePath));
  const { server, base } = await listen(app);
  try {
    const login = createLogin(base, { password: PASSWORD, extraBody: { mustChangePassword: false } });
    const baas = await login('baas');
    const piet = await login('piet');
    const klaas = await login('klaas');
    const pietId = (await piet.get('/app/api/me')).body.user.id;
    // Gegevens van anderen: een offerte en werkorder voor Piet, een plan van Piet en een plan van het bedrijf.
    const data = { title: 'Aanleg', customer: { name: 'Piet' }, lines: [{ section: 'materiaal', description: 'Sproeier', qty: 1, unit: 'st', price: 20, vat: 21 }] };
    const quote = (await baas.post('/app/api/quotes', { data, customerId: pietId })).body;
    await baas.put(`/app/api/quotes/${quote.id}`, { status: 'akkoord' });
    const workOrder = (await baas.post('/app/api/workorders', { quoteId: quote.id })).body;
    const pietPlan = (await piet.post('/app/api/plans', { data: { meta: { name: 'Tuin Piet' }, areas: [] } })).body;
    const companyPlan = (await baas.post('/app/api/plans', { data: { meta: { name: 'Intern' }, areas: [] } })).body;
    const foreignIds = [quote.id, workOrder.id, pietPlan.id, companyPlan.id];
    assert.ok(foreignIds.every(Boolean), 'de testgegevens zijn aangemaakt');
    /**
     * Momentopname van de gegevens van anderen, zoals de beheerder ze ziet.
     * @returns {Promise<string>} De gegevens als JSON.
     */
    const snapshot = async () => JSON.stringify(await Promise.all([`/app/api/quotes/${quote.id}`, `/app/api/workorders/${workOrder.id}`,
      `/app/api/plans/${pietPlan.id}`, `/app/api/plans/${companyPlan.id}`].map(async (url) => (await baas.get(url)).body)));
    const before = await snapshot();
    const leaks = [];
    for (const [method, routePath] of routes) {
      for (const foreignId of foreignIds) {
        const url = `/app${routePath.replace(/:[A-Za-z]+/g, foreignId)}`;
        const response = method === 'GET' ? await klaas.get(url) : method === 'DELETE' ? await klaas.del(url, {}) : await klaas[method.toLowerCase()](url, {});
        // Een 400 bij schrijven is een invoerfout vóór de eigendomscontrole en geeft niets prijs; lezen moet echt geweigerd worden.
        const refused = BLOCKED.has(response.status) || (method !== 'GET' && response.status === 400);
        if (!refused) leaks.push(`${method} ${routePath} (${response.status})`);
      }
    }
    assert.deepStrictEqual([...new Set(leaks)], [], `klant komt bij gegevens van een ander: ${[...new Set(leaks)].join(', ')}`);
    // Ook een geweigerde schrijfactie (bijvoorbeeld een 400) mag niets van de ander hebben veranderd.
    assert.strictEqual(await snapshot(), before, 'de gegevens van de ander zijn onveranderd');
  } finally {
    server.close();
  }
});
