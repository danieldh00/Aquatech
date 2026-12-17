// Rechten in de view models van de nieuwe shop (ADR 0154): de oude storefront beslist per bezoeker, Laravel en Vue tekenen alleen.
// Per rol (bezoeker, particulier, zakelijk, beheerder) controleren we dat het model niets krijgt wat de rol niet mag zien
// (knop Beheer, zakelijke prijzen, interne gegevens) en dat het antwoord nooit gedeeld kan worden (cachekoppen).
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createClient, createLogin, listen, postForm } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });
const modelHeader = { 'X-Shop-View-Model': '1' };
const PAGES = ['', 'over-ons/', 'winkelwagen/', 'contact/', 'zoeken/?q=zakelijk'];

/**
 * Winkel met een beheerder en een artikel met zakelijke prijs, interne notitie en inkoopprijs; plus een particulier en een goedgekeurde zakelijke klant.
 * @returns {Promise<object>} De clients per rol: guest, consumer, business, staff.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db }));
  servers.push(server);
  const staff = await createLogin(base, { password: PW })('baas');
  await staff.put('/app/api/admin/settings', { storefront: true, shopOrdering: true });
  await staff.post('/app/api/stock/items', { code: 'BUS', name: 'Sproeier zakelijk', onHand: 50, salePrice: 10, businessPrice: 8, costPrice: 4.25, notes: 'GEHEIME-NOTITIE' });
  /**
   * Registreert een shopklant en geeft de client en het account-id terug.
   * @param {number} number Volgnummer voor het e-mailadres.
   * @param {object} extra Extra formuliervelden.
   * @returns {Promise<{ client: object, id: string }>} De client en het id.
   */
  const register = async (number, extra) => {
    const client = createClient(base);
    await postForm(base, client, '/registreren/', { displayName: `Klant ${number}`, email: `k${number}@voorbeeld.nl`, password: PW, password2: PW, website: '', ...extra });
    const user = (await staff.get('/app/api/admin/users')).body.items.find((candidate) => candidate.email === `k${number}@voorbeeld.nl`);
    return { client, id: user.id };
  };
  const consumer = await register(1, {});
  const business = await register(2, { business: '1', companyName: 'Tuinbedrijf De Groene Duim BV', kvkNumber: '12345678', vatNumber: 'NL123456789B01' });
  assert.strictEqual((await staff.patch(`/app/api/admin/users/${business.id}`, { customerGroup: 'zakelijk' })).status, 200);
  return { guest: createClient(base), consumer: consumer.client, business: business.client, staff };
}

test('view models: de rechten van de bezoeker bepalen wat het model bevat', async () => {
  const roles = await setup();
  for (const page of PAGES) {
    const answers = {};
    for (const [role, client] of Object.entries(roles)) {
      const response = await client.get(`/__shop-vm/${page}`, modelHeader);
      assert.strictEqual(response.status, 200, `${role} ${page}`);
      answers[role] = response;
      const text = JSON.stringify(response.body);
      assert.doesNotMatch(text, /GEHEIME-NOTITIE|4[.,]25/, `${role} ${page}: geen interne notitie of inkoopprijs`);
    }
    for (const role of ['guest', 'consumer']) {
      const shop = answers[role].body.layout.shop;
      assert.deepStrictEqual([shop.staff, shop.canStock, shop.business, shop.wholesale], [false, false, false, false], `${role} ${page}: geen beheerknop, geen zakelijke weergave`);
      assert.deepStrictEqual(Object.values(answers[role].body.layout.can), [false, false, false, false], `${role} ${page}: can-lijst is leeg`);
      assert.doesNotMatch(JSON.stringify(answers[role].body), /"price":8\b|"priceBusiness"/, `${role} ${page}: geen zakelijke prijs`);
    }
    const business = answers.business.body.layout.shop;
    assert.deepStrictEqual([business.staff, business.business], [false, true], `zakelijk ${page}: wel zakelijk, nooit de beheerknop`);
    assert.deepStrictEqual([answers.business.body.layout.can.beheer, answers.business.body.layout.can.businessPrices], [false, true], `zakelijk ${page}: can`);
    assert.strictEqual(answers.staff.body.layout.can.beheer, true, `beheerder ${page}: can.beheer`);
    assert.strictEqual(answers.staff.body.layout.shop.staff, true, `beheerder ${page}: de beheerknop hoort bij de beheerder`);
  }
});

test('view models: persoonlijke antwoorden zijn nooit deelbaar', async () => {
  const roles = await setup();
  for (const page of PAGES) {
    for (const role of ['business', 'staff']) {
      const cache = (await roles[role].get(`/__shop-vm/${page}`, modelHeader)).headers.get('cache-control') || '';
      assert.match(cache, /private/, `${role} ${page}`);
      assert.match(cache, /no-store/, `${role} ${page}`);
    }
    for (const role of ['guest', 'consumer']) {
      const cache = (await roles[role].get(`/__shop-vm/${page}`, modelHeader)).headers.get('cache-control') || '';
      assert.doesNotMatch(cache, /public|s-maxage|max-age=[1-9]/, `${role} ${page}: nooit in een gedeelde cache`);
    }
  }
});

test('view models: het interne adres is voor niemand bereikbaar zonder het kenmerk', async () => {
  const roles = await setup();
  for (const [role, client] of Object.entries(roles)) assert.strictEqual((await client.get('/__shop-vm/over-ons/')).status, 404, role);
});
