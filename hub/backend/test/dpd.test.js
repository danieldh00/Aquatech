// DPD-koppeling (webshop/dpd.js, dpd-routes.js): saneren van de instelling, het verzoek aan DPD (adres splitsen, gewicht per zending,
// product), inloggen met bewaard token en opnieuw proberen, leesbare fouten, en de beheerroutes (alleen hoofdtenant, wachtwoord nooit terug).
const test = require('node:test');
const assert = require('node:assert');
const { createDpd, sanitizeDpd, splitStreet, parcelWeightOf, buildShipmentRequest } = require('../src/webshop/dpd');
const { createDpdFake } = require('./helpers/dpd-fake');
const { setup } = require('./helpers/webshop-world');

const SENDER = { name: 'AquaTech Service', street: 'Industrieweg 12', postcode: '8071 AB', city: 'Nunspeet', phone: '0341123456', email: 'info@aquatech.example' };
const ORDER = {
  number: 'WB2026-0001', customerGroup: 'particulier', customer: { name: 'Els Bakker', company: '', email: 'els@bakker.example', phone: '0612345678' },
  address: { street: 'Tuinstraat 1 A', postcode: '8071 AB', city: 'Nunspeet', country: 'NL' },
  shipping: { method: 'dpd', weightGrams: 2500 }, lines: [{ qty: 4 }],
};
const SHIPMENT = { id: 'z1', lines: [{ index: 0, qty: 4 }] };

/**
 * Een DPD-koppeling met nagebootste instellingen en DPD.
 * @param {object} [overrides] Wijzigingen op de instelling (dpd) en het wachtwoord.
 * @returns {{ dpd: object, fake: object }} De koppeling en de nagebootste DPD.
 */
function makeDpd(overrides = {}) {
  const fake = createDpdFake();
  const values = { dpd: { enabled: true, test: true, delisId: 'DELIS123', depot: '0522', sender: SENDER, ...overrides.dpd }, dpdPassword: overrides.password === undefined ? 'geheim-wachtwoord' : overrides.password };
  const dpd = createDpd({ fetchImpl: fake.fetchImpl, settingsFor: () => ({ get: (key) => values[key] }) });
  return { dpd, fake };
}

test('sanitizeDpd: testmodus standaard aan, depot alleen 4 cijfers, postcode zonder spatie', () => {
  const empty = sanitizeDpd(undefined);
  assert.strictEqual(empty.enabled, false);
  assert.strictEqual(empty.test, true);
  const value = sanitizeDpd({ enabled: true, test: false, delisId: ' DELIS 1 ', depot: '522', sender: { postcode: '8071 ab', name: 'x'.repeat(80) } });
  assert.strictEqual(value.depot, '');
  assert.strictEqual(value.test, false);
  assert.strictEqual(value.delisId, 'DELIS1');
  assert.strictEqual(value.sender.postcode, '8071AB');
  assert.strictEqual(value.sender.name.length, 35);
  assert.strictEqual(sanitizeDpd({ depot: '0522' }).depot, '0522');
});

test('splitStreet en gewicht per zending', () => {
  assert.deepStrictEqual(splitStreet('Tuinstraat 1 A'), { street: 'Tuinstraat', houseNo: '1 A' });
  assert.deepStrictEqual(splitStreet('Dr. Kuyperlaan 12-14'), { street: 'Dr. Kuyperlaan', houseNo: '12-14' });
  assert.deepStrictEqual(splitStreet('Postbus'), { street: 'Postbus', houseNo: '' });
  assert.strictEqual(parcelWeightOf(ORDER, SHIPMENT), 250, '2500 g = 250 decagram');
  assert.strictEqual(parcelWeightOf(ORDER, { lines: [{ index: 0, qty: 1 }] }), 63, 'een kwart van 2500 g, afgerond');
  assert.strictEqual(parcelWeightOf({ lines: [] }, { lines: [] }), 100, 'zonder gewicht 1 kg');
});

test('create: logt in, maakt het label en geeft de volgcode; het token wordt hergebruikt', async () => {
  const { dpd, fake } = makeDpd();
  const made = await dpd.create('t1', { order: ORDER, shipment: SHIPMENT });
  assert.strictEqual(made.trackingCode, '05222835034925');
  assert.strictEqual(made.pdf.toString('latin1'), '%PDF-1.4 dpd-label');
  assert.ok(fake.calls[0].url.startsWith('https://wsshippertest.dpd.nl/'), 'testmodus gebruikt de testomgeving');
  const sent = fake.calls[1].body.storeOrders;
  assert.deepStrictEqual(sent.printOptions, { printerLanguage: 'PDF', paperFormat: 'A6' });
  const general = sent.order[0].generalShipmentData;
  assert.strictEqual(general.product, 'B2C');
  assert.strictEqual(general.sendingDepot, '0522');
  assert.strictEqual(general.recipient.street, 'Tuinstraat');
  assert.strictEqual(general.recipient.houseNo, '1 A');
  assert.strictEqual(general.recipient.zipCode, '8071AB');
  assert.strictEqual(general.sender.zipCode, '8071AB');
  assert.strictEqual(sent.order[0].parcels[0].weight, 250);
  assert.strictEqual(sent.order[0].parcels[0].customerReferenceNumber1, 'WB2026-0001');
  await dpd.create('t1', { order: ORDER, shipment: SHIPMENT });
  assert.strictEqual(fake.calls.filter((call) => call.url.endsWith('getAuth')).length, 1, 'één keer inloggen');
});

test('create: zakelijke klant geeft B2B, live gebruikt de echte omgeving, bedrijfsnaam komt voor de contactpersoon', async () => {
  const { dpd, fake } = makeDpd({ dpd: { test: false } });
  await dpd.create('t1', { order: { ...ORDER, customerGroup: 'zakelijk', customer: { ...ORDER.customer, company: 'Tuinbedrijf BV' } }, shipment: SHIPMENT });
  assert.ok(fake.calls[0].url.startsWith('https://wsshipper.dpd.nl/'));
  const general = fake.calls[1].body.storeOrders.order[0].generalShipmentData;
  assert.strictEqual(general.product, 'B2B');
  assert.strictEqual(general.recipient.name1, 'Tuinbedrijf BV');
  assert.strictEqual(general.recipient.name2, 'Els Bakker');
});

test('create: verlopen token geeft één keer opnieuw inloggen; fout bij inloggen is leesbaar en lekt geen wachtwoord', async () => {
  const { dpd, fake } = makeDpd();
  await dpd.create('t1', { order: ORDER, shipment: SHIPMENT });
  fake.state.expireTokenOnce = true;
  const again = await dpd.create('t1', { order: ORDER, shipment: SHIPMENT });
  assert.strictEqual(again.trackingCode, '05222835034925');
  assert.strictEqual(fake.state.tokenCounter, 2);
  const wrong = makeDpd({ password: 'fout-wachtwoord' });
  await assert.rejects(wrong.dpd.create('t1', { order: ORDER, shipment: SHIPMENT }), (error) => {
    assert.strictEqual(error.readable, true);
    assert.match(error.message, /Delis ID en het wachtwoord/);
    assert.ok(!error.message.includes('fout-wachtwoord'));
    return true;
  });
});

test('create: weigering van DPD, onbereikbaar, te zwaar en een onvolledig adres geven een leesbare melding', async () => {
  const { dpd, fake } = makeDpd();
  fake.state.fault = 'Postcode klopt niet bij de straat';
  await assert.rejects(dpd.create('t1', { order: ORDER, shipment: SHIPMENT }), /Postcode klopt niet bij de straat/);
  fake.state.fault = '';
  fake.state.down = true;
  await assert.rejects(dpd.create('t1', { order: ORDER, shipment: SHIPMENT }), /niet bereikbaar/);
  fake.state.down = false;
  await assert.rejects(dpd.create('t1', { order: { ...ORDER, shipping: { weightGrams: 40000 } }, shipment: SHIPMENT }), /31,5 kg/);
  await assert.rejects(dpd.create('t1', { order: { ...ORDER, address: { street: '', postcode: '', city: '' } }, shipment: SHIPMENT }), /niet volledig/);
  assert.throws(() => buildShipmentRequest({ delisId: 'x', token: 'y' }, sanitizeDpd({ depot: '0522', sender: SENDER }), { ...ORDER, customer: { name: 'A' } }, SHIPMENT), /e-mailadres/);
});

test('configured: alleen aan én volledig ingevuld; check meldt wat ontbreekt en het depot van het account', async () => {
  assert.strictEqual(makeDpd().dpd.configured('t1'), true);
  assert.strictEqual(makeDpd({ dpd: { enabled: false } }).dpd.configured('t1'), false);
  assert.strictEqual(makeDpd({ password: '' }).dpd.configured('t1'), false);
  assert.strictEqual(makeDpd({ dpd: { depot: '' } }).dpd.configured('t1'), false);
  const incomplete = makeDpd({ password: '' });
  await assert.rejects(incomplete.dpd.check('t1'), /wachtwoord/);
  const ok = await makeDpd().dpd.check('t1');
  assert.deepStrictEqual(ok, { ok: true, depot: '0522', test: true });
});

test('beheerroutes: opslaan, wachtwoord nooit terug, testen, alleen hoofdtenant en alleen beheerder', async () => {
  const fake = createDpdFake();
  const world = await setup({ appOptions: { dpdFetch: fake.fetchImpl } });
  const { admin, vreemd } = world;
  const first = await admin.get('/app/api/admin/dpd');
  assert.strictEqual(first.status, 200);
  assert.strictEqual(first.body.enabled, false);
  assert.strictEqual(first.body.passwordSet, false);
  assert.strictEqual(first.body.test, true);
  const bad = await admin.put('/app/api/admin/dpd', { depot: '12' });
  assert.strictEqual(bad.status, 400);
  assert.strictEqual(bad.body.field, 'depot');
  const saved = await admin.put('/app/api/admin/dpd', { enabled: true, delisId: 'DELIS123', depot: '0522', password: 'geheim-wachtwoord', sender: SENDER });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  assert.strictEqual(saved.body.passwordSet, true);
  assert.strictEqual(saved.body.ready, true);
  assert.ok(!JSON.stringify(saved.body).includes('geheim-wachtwoord'));
  assert.ok(!JSON.stringify((await admin.get('/app/api/admin/settings')).body).includes('geheim-wachtwoord'));
  assert.strictEqual((await admin.get('/app/api/admin/settings')).body.settings.dpd, undefined, 'internal: niet via de gewone instellingen');
  const tested = await admin.post('/app/api/admin/dpd/test', {});
  assert.strictEqual(tested.status, 200, JSON.stringify(tested.body));
  assert.strictEqual(tested.body.depot, '0522');
  const kept = await admin.put('/app/api/admin/dpd', { test: false });
  assert.strictEqual(kept.body.passwordSet, true, 'leeg wachtwoord laat het bestaande staan');
  assert.strictEqual(kept.body.sender.city, 'Nunspeet');
  fake.state.password = 'ander';
  const refused = await admin.post('/app/api/admin/dpd/test', {});
  assert.strictEqual(refused.status, 400);
  assert.match(refused.body.message, /Delis ID/);
  assert.strictEqual((await admin.put('/app/api/admin/dpd', { clearPassword: true })).body.passwordSet, false);
  const foreign = await vreemd.get('/app/api/admin/dpd');
  assert.deepStrictEqual(foreign.body, { available: false }, 'een andere organisatie ziet alleen dat er geen DPD-koppeling is');
  assert.strictEqual((await vreemd.put('/app/api/admin/dpd', { enabled: true })).status, 404, 'en kan niets wijzigen');
  assert.strictEqual((await world.shoppers[0].client.get('/app/api/admin/dpd')).status === 200, false);
});
