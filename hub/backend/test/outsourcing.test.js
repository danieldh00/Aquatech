// Opdrachten uitbesteden aan een andere organisatie: alleen met opt-in aan
// beide kanten, alleen de nodige gegevens, en de ontvanger krijgt een eigen werkorder.
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { placeOf, previewOf, sanitizeOutsourcing } = require('../src/uitvoering/outsourcing');
const { createLogin, listen } = require('./helpers/http-client');

const SECRET = 'z'.repeat(64);
const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met beheerder en installateur, organisaties voor uitbesteden, plus een testserver.
 * @param {{ mailerFor?: Function }} [options] mailerFor: vervangt de mailverzending (voor tests die mails tellen).
 * @returns {Promise<object>} db, server, base, as (inloggen), baas, orgs en main.
 */
async function setup({ mailerFor } = {}) {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db, ...(mailerFor ? { mailerFor } : {}) }));
  const as = createLogin(base, { password: PW });
  const baas = await as('baas');
  const orgs = {};
  for (const [slug, name, admin] of [['groen', 'Groen BV', 'piet'], ['blauw', 'Blauw BV', 'bram']]) {
    const made = await baas.post('/app/api/platform/tenants', { name, slug, admin: { username: admin, displayName: admin, password: PW, mustChangePassword: false } });
    assert.strictEqual(made.status, 201, JSON.stringify(made.body));
    orgs[slug] = made.body.tenant;
  }
  return { db, server, base, as, baas, orgs, main };
}

/**
 * Maakt een geaccordeerde offerte met werkorder en vult de planning in.
 * @param {object} client Ingelogde client (met recht op offertes en werkorders).
 * @param {object} [extra] Extra velden voor de werkordergegevens.
 * @returns {Promise<object>} De bijgewerkte werkorder.
 */
async function acceptedWorkOrder(client, extra = {}) {
  const quote = (await client.post('/app/api/quotes', { data: { title: 'Aanleg beregening', customer: { name: 'Fam. Jansen', address: 'Tuinstraat 1\n8071 AB Nunspeet', email: 'jansen@voorbeeld.nl', phone: '0612345678' },
    lines: [{ section: 'materiaal', code: 'PE25', description: 'PE-buis 25 mm', qty: 50, unit: 'm', price: 1.2 }, { section: 'arbeid', description: 'Sleuven graven', qty: 6, unit: 'uur', price: 55 }] } })).body;
  await client.put(`/app/api/quotes/${quote.id}`, { status: 'akkoord' });
  const wo = (await client.post('/app/api/workorders', { quoteId: quote.id })).body;
  const data = { ...wo.data, plannedDate: '2027-04-12', instructions: 'Sleutel ligt bij de buren (nr. 3).', crew: 'Jan en Kees', ...extra };
  return (await client.put(`/app/api/workorders/${wo.id}`, { data })).body;
}

test('plaats zonder straat; voorvertoning zonder klantgegevens', () => {
  assert.strictEqual(placeOf('Dorpsstraat 1\n8071 AB Nunspeet'), '8071 Nunspeet');
  assert.strictEqual(placeOf('Dorpsstraat 1, 8071AB  Nunspeet'), '8071 Nunspeet');
  assert.strictEqual(placeOf('Dorpsstraat 1, Nunspeet'), 'Nunspeet');
  assert.strictEqual(placeOf('Dorpsstraat 1'), '', 'alleen een straat geeft niets prijs');
  const preview = previewOf({ title: 'Tuin', customer: { name: 'Fam. Jansen', contact: 'Jan', address: 'Dorpsstraat 1, Nunspeet', email: 'j@x.nl', phone: '06' },
    instructions: 'Sleutel onder de mat', siteNotes: 'Hond', steps: [{ title: 'Graven', hours: 4, details: 'bij Jansen' }], materials: [{ code: 'A', description: 'Buis', qty: 2, unit: 'm' }] });
  const text = JSON.stringify(preview);
  for (const secret of ['Jansen', 'Dorpsstraat', 'j@x.nl', 'Sleutel', 'Hond', 'Jan"']) assert.ok(!text.includes(secret), `${secret} hoort niet in de voorvertoning`);
  assert.strictEqual(preview.place, 'Nunspeet');
  assert.strictEqual(preview.hours, 4);
  assert.deepStrictEqual(sanitizeOutsourcing({ send: 'ja', receive: true, region: ' Veluwe ' }), { send: false, receive: true, region: 'Veluwe' });
});

test('uitbesteden: opt-in aan beide kanten, aannemen geeft een eigen werkorder, voortgang terug', async () => {
  const { server, as, baas, orgs } = await setup();
  try {
    const kees = await as('kees');
    const mainName = (await baas.get('/app/api/platform/tenants')).body.items.find((tenant) => tenant.slug === 'default').name;
    const piet = await as('piet', 'groen');
    const bram = await as('bram', 'blauw');
    const wo = await acceptedWorkOrder(baas);

    // Alleen beheerders; zonder opt-in kan niets.
    assert.strictEqual((await kees.get('/app/api/outsourcing')).status, 403);
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id })).body.error, 'outsourcing_off');
    await baas.put('/app/api/admin/settings', { outsourcing: { send: true } });
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id })).body.error, 'no_partners', 'nog niemand ontvangt');

    // Groen en Blauw zetten ontvangen aan; Aquatech ziet ze als partner.
    await piet.put('/app/api/admin/settings', { outsourcing: { receive: true, region: 'Veluwe' } });
    await bram.put('/app/api/admin/settings', { outsourcing: { receive: true } });
    const ov = (await baas.get('/app/api/outsourcing')).body;
    assert.deepStrictEqual(ov.partners.map((partner) => [partner.name, partner.region]), [['Blauw BV', ''], ['Groen BV', 'Veluwe']]);
    assert.deepStrictEqual(ov.incoming, [], 'Aquatech ontvangt zelf niet');

    // Gericht aan Groen: Blauw ziet het niet.
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id, toTenantId: 'bestaat-niet' })).status, 400);
    const offer = await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id, toTenantId: orgs.groen.id, message: 'Kunnen jullie dit in april doen?', fee: 450 });
    assert.strictEqual(offer.status, 201, JSON.stringify(offer.body));
    assert.strictEqual(offer.body.receiverName, 'Groen BV');
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id })).body.error, 'active', 'één aanbod tegelijk');
    assert.deepStrictEqual((await bram.get('/app/api/outsourcing')).body.incoming, []);
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer.body.id}/accept`)).status, 404);

    // Groen ziet alleen de voorvertoning.
    const inc = (await piet.get('/app/api/outsourcing')).body.incoming;
    assert.strictEqual(inc.length, 1);
    assert.strictEqual(inc[0].fromName, mainName);
    assert.strictEqual(inc[0].fee, 450);
    assert.strictEqual(inc[0].preview.place, '8071 Nunspeet');
    const text = JSON.stringify(inc);
    for (const secret of ['Jansen', 'Dorpsstraat', 'jansen@', '0612345678', 'Sleutel', 'Kees']) assert.ok(!text.includes(secret), `${secret} lekt naar Groen vóór acceptatie`);
    // En niets van de werkorders van Aquatech zelf.
    assert.deepStrictEqual((await piet.get('/app/api/workorders')).body.items, []);
    assert.strictEqual((await piet.get(`/app/api/workorders/${wo.id}`)).status, 404);

    // Ontvangen uitzetten verbergt het aanbod en blokkeert aannemen.
    await piet.put('/app/api/admin/settings', { outsourcing: { receive: false } });
    assert.strictEqual((await piet.post(`/app/api/outsourcing/offers/${offer.body.id}/accept`)).body.error, 'outsourcing_off');
    await piet.put('/app/api/admin/settings', { outsourcing: { receive: true } });

    // Aannemen: Groen krijgt een eigen werkorder met de klantgegevens.
    assert.strictEqual((await piet.post('/app/api/stock/items', { code: 'PE25', name: 'PE-buis 25 mm', unit: 'm', onHand: 100 })).status, 201);
    const acc = await piet.post(`/app/api/outsourcing/offers/${offer.body.id}/accept`);
    assert.strictEqual(acc.status, 200, JSON.stringify(acc.body));
    const mine = acc.body.workOrder;
    // FU-34: het materiaal van de aangenomen werkorder is meteen gereserveerd.
    const reserved = (await piet.get(`/app/api/stock/workorders/${mine.id}`)).body;
    assert.ok(JSON.stringify(reserved).includes('PE25'), 'materiaal gereserveerd');
    assert.strictEqual((await piet.get('/app/api/stock')).body.items.find((item) => item.code === 'PE25').reserved, 50);
    assert.match(mine.number, /^WO-\d{4}-0001$/);
    assert.strictEqual(mine.customer, 'Fam. Jansen');
    assert.strictEqual(mine.data.customer.phone, '0612345678');
    assert.strictEqual(mine.data.plannedDate, '2027-04-12');
    assert.strictEqual(mine.data.quoteId, '', 'geen koppeling met de offerte van een ander');
    assert.strictEqual(mine.data.crew, '', 'de ploeg van de uitbesteder gaat niet mee');
    assert.ok(mine.data.steps.length > 0 && mine.data.steps.every((step) => !step.done));
    assert.ok(!JSON.stringify(mine).includes('price'));
    assert.strictEqual(mine.status, 'gepland');
    const got = (await piet.get(`/app/api/workorders/${mine.id}`)).body;
    assert.strictEqual(got.outsourcing.role, 'aangenomen');
    assert.strictEqual(got.outsourcing.partner, mainName);
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer.body.id}/accept`)).status, 404);
    assert.strictEqual((await baas.del(`/app/api/outsourcing/offers/${offer.body.id}`)).status, 409, 'aangenomen: niet meer in te trekken');

    // De uitbesteder ziet de voortgang bij Groen, niet de werkorder zelf.
    const steps = got.data.steps.map((step, i) => ({ ...step, done: i === 0 }));
    await piet.put(`/app/api/workorders/${mine.id}`, { status: 'bezig', data: { ...got.data, steps } });
    const out = (await baas.get('/app/api/outsourcing')).body.outgoing[0];
    assert.strictEqual(out.status, 'geaccepteerd');
    assert.strictEqual(out.execution.status, 'bezig');
    assert.strictEqual(out.execution.progress.done, 1);
    assert.ok(!JSON.stringify(out).includes(mine.id), 'geen id van de werkorder bij Groen');
    const mark = (await baas.get(`/app/api/workorders/${wo.id}`)).body.outsourcing;
    assert.strictEqual(mark.role, 'uitbesteed');
    assert.strictEqual(mark.partner, 'Groen BV');
    assert.strictEqual(mark.execution.status, 'bezig');
  } finally {
    server.close();
  }
});

test('uitbesteden: open aanbod, afwijzen, intrekken en alleen tussen live-omgevingen', async () => {
  const { db, server, as, baas, orgs } = await setup();
  try {
    const piet = await as('piet', 'groen');
    const bram = await as('bram', 'blauw');
    await baas.put('/app/api/admin/settings', { outsourcing: { send: true } });
    await piet.put('/app/api/admin/settings', { outsourcing: { receive: true } });
    await bram.put('/app/api/admin/settings', { outsourcing: { receive: true } });

    // Werk in uitvoering kan niet meer worden uitbesteed.
    const busy = await acceptedWorkOrder(baas);
    await baas.put(`/app/api/workorders/${busy.id}`, { status: 'bezig' });
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: busy.id })).body.error, 'status');

    // Open aanbod: Groen wijst af, Blauw ziet het nog wel en neemt het aan.
    const wo = await acceptedWorkOrder(baas);
    const offer = (await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id })).body;
    assert.strictEqual(offer.direct, false);
    assert.strictEqual((await piet.post(`/app/api/outsourcing/offers/${offer.id}/decline`, { reason: 'Vol' })).status, 200);
    assert.strictEqual((await piet.get('/app/api/outsourcing')).body.incoming[0].myStatus, 'afgewezen');
    assert.strictEqual((await piet.post(`/app/api/outsourcing/offers/${offer.id}/accept`)).status, 404, 'na afwijzen niet meer aan te nemen');
    assert.strictEqual((await bram.get('/app/api/outsourcing')).body.incoming[0].myStatus, 'aangeboden');
    // Aannemen van een open aanbod is een aanvraag: nog geen werkorder en geen klantgegevens.
    const asked = await bram.post(`/app/api/outsourcing/offers/${offer.id}/accept`);
    assert.strictEqual(asked.status, 200, JSON.stringify(asked.body));
    assert.strictEqual(asked.body.requested, true);
    assert.strictEqual(asked.body.offer.myStatus, 'aangevraagd');
    assert.ok(!JSON.stringify(asked.body).includes('Jansen'));
    assert.deepStrictEqual((await bram.get('/app/api/workorders')).body.items, [], 'nog geen werkorder bij de aanvrager');
    assert.strictEqual(offer.preview.title, 'Werkorder', 'open aanbod: neutrale titel');
    // Vastgehouden: andere organisaties zien het open aanbod niet meer.
    assert.deepStrictEqual((await piet.get('/app/api/outsourcing')).body.incoming, []);
    let pendingRow = (await baas.get('/app/api/outsourcing')).body.outgoing.find((row) => row.id === offer.id);
    assert.deepStrictEqual([pendingRow.status, pendingRow.pending, pendingRow.receiverName], ['aangeboden', true, 'Blauw BV']);
    // Alleen de uitbesteder bevestigt.
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer.id}/approve`)).status, 404);
    // De aanvrager trekt in en iemand anders... Groen heeft afgewezen, dus alleen Blauw kan opnieuw aanvragen.
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer.id}/decline`, {})).status, 200);
    pendingRow = (await baas.get('/app/api/outsourcing')).body.outgoing.find((row) => row.id === offer.id);
    assert.deepStrictEqual([pendingRow.pending, pendingRow.receiverName], [false, '']);
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer.id}/accept`)).status, 404, 'zelf ingetrokken: niet opnieuw');
    // Trekt de uitbesteder een openstaande aanvraag in, dan toont de aanvrager 'ingetrokken' (geen aanvraag meer).
    const offer5 = (await baas.post('/app/api/outsourcing/offers', { workOrderId: (await acceptedWorkOrder(baas)).id })).body;
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer5.id}/accept`)).status, 200);
    assert.strictEqual((await baas.del(`/app/api/outsourcing/offers/${offer5.id}`)).status, 200);
    assert.strictEqual((await bram.get('/app/api/outsourcing')).body.incoming.find((row) => row.id === offer5.id).myStatus, 'ingetrokken');
    // Afwijzen door de uitbesteder zet het aanbod terug bij anderen.
    const offer4 = (await baas.post('/app/api/outsourcing/offers', { workOrderId: (await acceptedWorkOrder(baas)).id })).body;
    assert.strictEqual((await piet.post(`/app/api/outsourcing/offers/${offer4.id}/accept`)).status, 200);
    assert.strictEqual((await baas.post(`/app/api/outsourcing/offers/${offer4.id}/reject`, { reason: 'Liever een ander' })).status, 200);
    assert.strictEqual((await piet.get('/app/api/outsourcing')).body.incoming.find((row) => row.id === offer4.id).myStatus, 'afgewezen');
    assert.strictEqual((await bram.get('/app/api/outsourcing')).body.incoming.find((row) => row.id === offer4.id).myStatus, 'aangeboden');
    assert.strictEqual((await baas.post(`/app/api/outsourcing/offers/${offer4.id}/reject`, {})).status, 409, 'geen aanvraag meer');
    // Bevestigen: nu krijgt de aanvrager de werkorder met klantgegevens.
    assert.strictEqual((await bram.post(`/app/api/outsourcing/offers/${offer4.id}/accept`)).status, 200);
    // De aanvraag legt het account van de aanvrager vast (id), niet alleen de naam (FU-34).
    const bramId = (await bram.get('/app/api/me')).body.user.id;
    assert.strictEqual(db.prepare('SELECT responded_by_id FROM work_order_offers WHERE id = ?').get(offer4.id).responded_by_id, bramId);
    const approved = await baas.post(`/app/api/outsourcing/offers/${offer4.id}/approve`, {});
    assert.strictEqual(approved.status, 200, JSON.stringify(approved.body));
    assert.strictEqual(approved.body.status, 'geaccepteerd');
    const received = (await bram.get('/app/api/workorders')).body.items;
    assert.strictEqual(received.length, 1);
    assert.strictEqual(received[0].customer, 'Fam. Jansen');
    assert.strictEqual(db.prepare('SELECT owner_id FROM work_orders WHERE tenant_id = ?').get(orgs.blauw.id).owner_id, bramId, 'de aanvrager is eigenaar van de werkorder');
    assert.strictEqual((await bram.get('/app/api/outsourcing')).body.incoming.find((row) => row.id === offer4.id).myStatus, 'geaccepteerd');
    assert.strictEqual((await baas.post(`/app/api/outsourcing/offers/${offer4.id}/approve`, {})).status, 409, 'al bevestigd');

    // Gericht aanbod afwijzen en intrekken.
    const wo2 = await acceptedWorkOrder(baas);
    const o2 = (await baas.post('/app/api/outsourcing/offers', { workOrderId: wo2.id, toTenantId: orgs.groen.id })).body;
    await piet.post(`/app/api/outsourcing/offers/${o2.id}/decline`, { reason: 'Geen tijd in april' });
    const back = (await baas.get('/app/api/outsourcing')).body.outgoing.find((offer) => offer.id === o2.id);
    assert.deepStrictEqual([back.status, back.reason], ['afgewezen', 'Geen tijd in april']);
    const o3 = (await baas.post('/app/api/outsourcing/offers', { workOrderId: wo2.id, toTenantId: orgs.blauw.id })).body;
    assert.strictEqual((await bram.del(`/app/api/outsourcing/offers/${o3.id}`)).status, 404, 'alleen de uitbesteder trekt in');
    assert.strictEqual((await baas.del(`/app/api/outsourcing/offers/${o3.id}`)).body.status, 'ingetrokken');
    assert.deepStrictEqual((await bram.get('/app/api/outsourcing')).body.incoming.filter((offer) => offer.id === o3.id), []);

    // Een testomgeving ziet live-organisaties niet (en andersom).
    const env = await baas.post(`/app/api/platform/tenants/${orgs.groen.id}/environments`, { name: 'Groen test', slug: 'groen-test' });
    assert.strictEqual(env.status, 201, JSON.stringify(env.body));
    await piet.post('/app/api/environment', { tenantId: env.body.tenant.id });
    await piet.put('/app/api/admin/settings', { outsourcing: { send: true, receive: true } });
    const overview = (await piet.get('/app/api/outsourcing')).body;
    assert.strictEqual(overview.environment, 'test');
    assert.deepStrictEqual(overview.partners, []);
    assert.deepStrictEqual(overview.incoming, []);
    assert.ok(!(await baas.get('/app/api/outsourcing')).body.partners.some((partner) => partner.id === env.body.tenant.id));

    // Een uitgeschakelde organisatie is geen partner meer.
    await baas.patch(`/app/api/platform/tenants/${orgs.blauw.id}`, { disabled: true });
    assert.deepStrictEqual((await baas.get('/app/api/outsourcing')).body.partners.map((partner) => partner.name), ['Groen BV']);
  } finally {
    server.close();
  }
});

test('uitbesteden: aanbiedingen per uur begrensd en per ontvanger één mail per werkorder', async () => {
  const sent = [];
  const { server, as, baas, orgs, db } = await setup({ mailerFor: () => ({ configured: () => true, send: async (message) => { sent.push(message); } }) });
  try {
    const piet = await as('piet', 'groen');
    await baas.put('/app/api/admin/settings', { outsourcing: { send: true } });
    await piet.put('/app/api/admin/settings', { outsourcing: { receive: true }, quoteProfile: { email: 'groen@voorbeeld.nl' } });
    const wo = await acceptedWorkOrder(baas);
    // Intrekken en opnieuw aanbieden mag, maar na 20 aanbiedingen in een uur is het genoeg.
    for (let round = 0; round < 20; round += 1) {
      const made = await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id, toTenantId: orgs.groen.id });
      assert.strictEqual(made.status, 201, `ronde ${round}: ${JSON.stringify(made.body)}`);
      assert.strictEqual((await baas.del(`/app/api/outsourcing/offers/${made.body.id}`)).status, 200);
    }
    const blocked = await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id, toTenantId: orgs.groen.id });
    assert.strictEqual(blocked.status, 429);
    assert.strictEqual(blocked.body.error, 'rate_limited');
    assert.strictEqual(sent.filter((message) => message.to === 'groen@voorbeeld.nl').length, 1, 'één mail per ontvanger per werkorder, ook na intrekken en opnieuw aanbieden');
    // Eerst gericht aan Groen (al gemaild), daarna open aanbod voor een andere werkorder-aanbieding: Groen krijgt geen tweede mail.
    await db.prepare("UPDATE work_order_offers SET created_at = created_at - interval '2 hours'").run();
    sent.length = 0;
    const woOther = await acceptedWorkOrder(baas);
    const first = await baas.post('/app/api/outsourcing/offers', { workOrderId: woOther.id, toTenantId: orgs.groen.id });
    assert.strictEqual((await baas.del(`/app/api/outsourcing/offers/${first.body.id}`)).status, 200);
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: woOther.id })).status, 201);
    assert.strictEqual(sent.filter((message) => message.to === 'groen@voorbeeld.nl').length, 1, 'gericht en daarna open aanbod: één mail');
    // Een ander uur: oude aanbiedingen tellen niet meer mee.
    await db.prepare("UPDATE work_order_offers SET created_at = created_at - interval '2 hours'").run();
    assert.strictEqual((await baas.post('/app/api/outsourcing/offers', { workOrderId: wo.id, toTenantId: orgs.groen.id })).status, 201);
  } finally {
    server.close();
  }
});
