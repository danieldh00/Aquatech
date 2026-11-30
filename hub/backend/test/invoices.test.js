// Facturen: uit een werkorder (offerteregels + meerwerk), losse verkoop met
// voorraad, definitief met doorlopend nummer, betaald, crediteren, export
// per omzetcategorie, en rechten/scheiding tussen organisaties.
const test = require('node:test');
const assert = require('node:assert');
const path = require('path');
const { createApp } = require('../src/server');
const { createPdokFake } = require('./helpers/pdok-fake');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');

const Core = require(path.join(__dirname, '..', '..', 'frontend', 'facturen', 'invoice-core.js'));
const { createLogin, listen } = require('./helpers/http-client');
const SECRET = 's'.repeat(64);
const PW = 'Tuin-Plan-2026!';

/**
 * Hoofdtenant met beheerder, installateur en klant, plus een testserver.
 * @returns {Promise<object>} db, server en as (inloggen).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'installateur', password: PW });
  await store.createAccount(main, { username: 'klant', displayName: 'Klant', role: 'klant', password: PW });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, addressFetch: createPdokFake().fetchImpl, secret: SECRET, db }));
  const as = createLogin(base, { password: PW });
  return { db, server, as };
}

test('factuurkern: totalen per btw-tarief en omzetcategorie, instellingen, credit', () => {
  const settings = Core.sanitizeSettings({ prefix: 'F/', paymentDays: 30, categories: { 'producten:21': { name: 'Omzet producten hoog', account: '8000' } } });
  assert.strictEqual(settings.prefix, 'F/');
  assert.strictEqual(settings.categories['producten:21'].account, '8000');
  assert.strictEqual(settings.categories['arbeid:9'].name, 'Omzet arbeid laag (9%)');
  assert.deepStrictEqual(Core.sanitizeSettings({}).categories['arbeid:21'], { name: 'Omzet diensten hoog tarief', account: '8140' });
  assert.strictEqual(Core.sanitizeSettings({ categories: { 'arbeid:21': { account: '' } } }).categories['arbeid:21'].account, '');
  assert.strictEqual(Core.sanitizeSettings({}).prefix, 'F');
  const inv = Core.sanitize({ date: '2026-10-01', discountPct: 10, lines: [
    { description: 'Sproeier', qty: 10, price: 10, vat: 21, group: 'producten' },
    { description: 'Arbeid', qty: 2, price: 50, vat: 21, group: 'arbeid' },
    { description: 'Plantenvoeding', qty: 1, price: 100, vat: 9, group: 'producten' },
  ] }, settings);
  assert.strictEqual(inv.dueDate, '2026-10-31');
  const totals = Core.totals(inv, settings);
  assert.strictEqual(totals.subtotal, 300);
  assert.strictEqual(totals.net, 270);
  assert.deepStrictEqual(totals.vat, [{ rate: 21, base: 180, amount: 37.8 }, { rate: 9, base: 90, amount: 8.1 }]);
  assert.strictEqual(totals.total, 315.9);
  const cat = Object.fromEntries(totals.categories.map((category) => [category.key, [category.name, category.account, category.base]]));
  assert.deepStrictEqual(cat['producten:21'], ['Omzet producten hoog', '8000', 90]);
  assert.deepStrictEqual(cat['arbeid:21'], ['Omzet diensten hoog tarief', '8140', 90]);
  const rows = Core.exportRows([{ number: 'F2026-0001', data: inv }], settings);
  assert.strictEqual(rows.length, 3);
  assert.strictEqual(Math.round(rows.reduce((sum, row) => sum + row.total, 0) * 100) / 100, 315.9);
  const cr = Core.sanitize(Core.creditOf({ number: 'F2026-0001', data: inv }), settings);
  assert.strictEqual(Core.totals(cr, settings).total, -315.9);
  assert.strictEqual(cr.creditOfNumber, 'F2026-0001');
  assert.match(Core.paymentText(settings, { number: 'F1', iban: 'NL00BANK0123456789' }), /30 dagen.*NL00BANK0123456789.*F1/);
});

test('facturen: een niet gekozen optie die toch is verbruikt komt als meerwerk op de factuur (FU-24)', () => {
  const quote = { data: { lines: [
    { code: 'PE-25', description: 'PE-buis', qty: 5, unit: 'm', price: 2, vat: 21, section: 'materiaal' },
    { code: 'X-OPT', description: 'Regensensor', qty: 1, unit: 'st', price: 80, vat: 21, section: 'materiaal', optional: true, selected: false }] } };
  const articles = { 'X-OPT': { name: 'Regensensor', unit: 'st', salePrice: 90, vatRate: 21, revenueGroup: 'producten' } };
  const built = Core.fromWorkOrder({ data: {} }, { quote, articles, logged: { hours: [], materials: [{ code: 'X-OPT', description: 'Regensensor', qty: 1, unit: 'st' }] } });
  assert.deepStrictEqual(built.data.lines.map((line) => [line.code, line.qty, line.price]), [['PE-25', 5, 2], ['X-OPT', 1, 90]]);
  assert.match(built.data.lines[1].description, /^Meerwerk/);
  // Een gekozen optie blijft één regel van de offerte, zonder meerwerk.
  quote.data.lines[1].selected = true;
  const chosen = Core.fromWorkOrder({ data: {} }, { quote, articles, logged: { hours: [], materials: [{ code: 'X-OPT', qty: 1 }] } });
  assert.deepStrictEqual(chosen.data.lines.map((line) => [line.code, line.price]), [['PE-25', 2], ['X-OPT', 80]]);
});

test('facturen: uit een werkorder, definitief met nummer, betaald, credit en export', async () => {
  const { server, as } = await setup();
  try {
    const baas = await as('baas');
    const kees = await as('kees');
    // Offerte met een optie die niet gekozen is, akkoord, werkorder.
    const quote = (await kees.post('/app/api/quotes', { data: { title: 'Aanleg', discountPct: 0, customer: { name: 'Fam. Jansen', address: 'Tuinstraat 1, 8071 AB Nunspeet', email: 'jansen@voorbeeld.test' },
      lines: [{ section: 'materiaal', code: 'PE-25', description: 'PE-buis', qty: 50, unit: 'm', price: 2, vat: 21 },
        { section: 'arbeid', description: 'Sleuven graven', qty: 4, unit: 'uur', price: 55, vat: 21 },
        { section: 'materiaal', code: 'X-OPT', description: 'Regensensor', qty: 1, unit: 'st', price: 80, vat: 21, optional: true, selected: false }] } })).body;
    assert.strictEqual((await kees.put(`/app/api/quotes/${quote.id}`, { status: 'akkoord' })).status, 200);
    const wo = (await kees.post('/app/api/workorders', { quoteId: quote.id })).body;
    // Meerwerk: een artikel dat niet in de offerte stond, met verkoopprijs uit de voorraad.
    assert.strictEqual((await baas.post('/app/api/stock/items', { code: 'VAL-24V', name: 'Magneetventiel', salePrice: 39.95, onHand: 10 })).status, 201);
    assert.strictEqual((await kees.post(`/app/api/workorders/${wo.id}/materials`, { code: 'VAL-24V', description: 'Magneetventiel', qty: 2, unit: 'st', usedOn: Core.today() })).status, 201);

    // Installateur heeft standaard geen recht op facturen.
    assert.strictEqual((await kees.get('/app/api/invoices')).status, 403);
    assert.strictEqual((await kees.post('/app/api/invoices', { workOrderId: wo.id })).status, 403);

    const made = await baas.post('/app/api/invoices', { workOrderId: wo.id });
    assert.strictEqual(made.status, 201, JSON.stringify(made.body));
    const inv = made.body;
    assert.strictEqual(inv.status, 'concept');
    assert.strictEqual(inv.number, '');
    assert.deepStrictEqual(inv.data.lines.map((line) => [line.code, line.qty, line.price, line.group]),
      [['PE-25', 50, 2, 'producten'], ['', 4, 55, 'arbeid'], ['VAL-24V', 2, 39.95, 'producten']]);
    assert.match(inv.data.lines[2].description, /^Meerwerk/);
    assert.strictEqual(inv.data.workOrderNumber, wo.number);
    assert.strictEqual(inv.total, Math.round((100 + 220 + 79.9) * 1.21 * 100) / 100);
    // Nog een factuur voor dezelfde werkorder: eerst bevestigen.
    const again = await baas.post('/app/api/invoices', { workOrderId: wo.id });
    assert.strictEqual(again.status, 409);
    assert.strictEqual(again.body.invoiceId, inv.id);

    // Concept aanpassen, daarna definitief: nummer en vergrendeld.
    const edited = await baas.put(`/app/api/invoices/${inv.id}`, { data: { ...inv.data, reference: 'Aanleg beregening' } });
    assert.strictEqual(edited.status, 200);
    const fin = await baas.post(`/app/api/invoices/${inv.id}/finalize`, {});
    assert.strictEqual(fin.status, 200, JSON.stringify(fin.body));
    assert.strictEqual(fin.body.number, `F${inv.data.date.slice(0, 4)}-0001`);
    assert.strictEqual((await baas.put(`/app/api/invoices/${inv.id}`, { data: inv.data })).status, 409);
    assert.strictEqual((await baas.del(`/app/api/invoices/${inv.id}`)).status, 409);
    assert.strictEqual((await baas.post(`/app/api/invoices/${inv.id}/finalize`, {})).status, 409);
    // Werkorder boekt zijn eigen voorraad: de factuur niet.
    assert.strictEqual(fin.body.stockBooked, false);

    // Betaald en weer open.
    assert.strictEqual((await baas.post(`/app/api/invoices/${inv.id}/paid`, { paid: true, date: '2026-10-05' })).body.status, 'betaald');

    // Credit: concept met negatieve regels, definitief krijgt het volgende nummer.
    const cr = await baas.post(`/app/api/invoices/${inv.id}/credit`, {});
    assert.strictEqual(cr.status, 201);
    assert.strictEqual(cr.body.kind, 'credit');
    assert.strictEqual(cr.body.total, -fin.body.total);
    assert.strictEqual((await baas.post(`/app/api/invoices/${inv.id}/credit`, {})).body.id, cr.body.id);
    const crFin = await baas.post(`/app/api/invoices/${cr.body.id}/finalize`, {});
    assert.strictEqual(crFin.body.number, `F${inv.data.date.slice(0, 4)}-0002`);
    assert.ok((await baas.get(`/app/api/invoices/${inv.id}`)).body.creditedAt);

    // Instellingen: omzetcategorie met grootboekrekening, export per categorie.
    const st = await baas.put('/app/api/invoices/settings', { prefix: 'VF', paymentDays: 30, categories: { 'producten:21': { name: 'Omzet producten hoog', account: '8000' } } });
    assert.strictEqual(st.status, 200);
    assert.strictEqual(st.body.settings.categories['producten:21'].account, '8000');
    const exp = await baas.get('/app/api/invoices/export?new=1');
    assert.strictEqual(exp.status, 200);
    assert.strictEqual(exp.body.items.length, 2);
    const rows = Core.exportRows(exp.body.items, exp.body.settings);
    assert.ok(rows.some((row) => row.category === 'Omzet producten hoog' && row.account === '8000' && row.base === 179.9));
    assert.strictEqual((await baas.post('/app/api/invoices/export/mark', { ids: exp.body.items.map((i) => i.id) })).body.marked, 2);
    assert.strictEqual((await baas.get('/app/api/invoices/export?new=1')).body.items.length, 0);
    assert.strictEqual((await baas.get('/app/api/invoices?status=betaald')).body.items.length, 1);
  } finally {
    server.close();
  }
});

test('facturen: losse verkoop boekt de voorraad af, credit boekt terug', async () => {
  const { server, as } = await setup();
  try {
    const baas = await as('baas');
    const item = (await baas.post('/app/api/stock/items', { code: 'ZAND', name: 'Straatzand', unit: 'zak', salePrice: 7.5, onHand: 10 })).body;
    const arts = (await baas.get('/app/api/invoices/articles')).body.articles;
    assert.strictEqual(arts.ZAND.salePrice, 7.5);
    assert.strictEqual((await baas.post('/app/api/invoices', { data: [] })).status, 400);
    const inv = (await baas.post('/app/api/invoices', { data: { customer: { name: '' }, lines: [{ code: 'ZAND', description: 'Straatzand', qty: 3, price: 7.5 }] } })).body;
    // Zonder klantnaam niet definitief.
    assert.strictEqual((await baas.post(`/app/api/invoices/${inv.id}/finalize`, {})).body.field, 'customer');
    await baas.put(`/app/api/invoices/${inv.id}`, { data: { ...inv.data, customer: { name: 'Balieklant' } } });
    const fin = (await baas.post(`/app/api/invoices/${inv.id}/finalize`, {})).body;
    assert.strictEqual(fin.stockBooked, true);
    assert.strictEqual((await baas.get(`/app/api/stock/items/${item.id}`)).body.onHand, 7);
    const cr = (await baas.post(`/app/api/invoices/${inv.id}/credit`, {})).body;
    await baas.post(`/app/api/invoices/${cr.id}/finalize`, {});
    assert.strictEqual((await baas.get(`/app/api/stock/items/${item.id}`)).body.onHand, 10);
    // Concept verwijderen kan wel.
    const c2 = (await baas.post('/app/api/invoices', {})).body;
    assert.strictEqual((await baas.del(`/app/api/invoices/${c2.id}`)).status, 200);
    assert.strictEqual((await baas.get(`/app/api/invoices/${c2.id}`)).status, 404);
  } finally {
    server.close();
  }
});

test('facturen: rechten en scheiding tussen organisaties', async () => {
  const { server, as } = await setup();
  try {
    const baas = await as('baas');
    const klant = await as('klant');
    const inv = (await baas.post('/app/api/invoices', { data: { customer: { name: 'X' }, lines: [{ description: 'Iets', qty: 1, price: 10 }] } })).body;
    for (const [method, urlPath] of [['get', '/app/api/invoices'], ['get', `/app/api/invoices/${inv.id}`], ['get', '/app/api/invoices/export'], ['get', '/app/api/invoices/settings'], ['post', '/app/api/invoices']]) {
      assert.strictEqual((await klant[method](urlPath)).status, 403, `${method} ${urlPath}`);
    }
    const made = await baas.post('/app/api/platform/tenants', { name: 'Groen BV', slug: 'groen', admin: { username: 'piet', displayName: 'Piet', password: PW, mustChangePassword: false } });
    assert.strictEqual(made.status, 201, JSON.stringify(made.body));
    const piet = await as('piet', 'groen');
    assert.deepStrictEqual((await piet.get('/app/api/invoices')).body.items, []);
    assert.strictEqual((await piet.get(`/app/api/invoices/${inv.id}`)).status, 404);
    assert.strictEqual((await piet.put(`/app/api/invoices/${inv.id}`, { data: {} })).status, 404);
    assert.strictEqual((await piet.post(`/app/api/invoices/${inv.id}/finalize`, {})).status, 404);
    assert.strictEqual((await piet.post(`/app/api/invoices/${inv.id}/credit`, {})).status, 404);
    assert.strictEqual((await piet.post(`/app/api/invoices/${inv.id}/paid`, {})).status, 404);
    assert.strictEqual((await piet.del(`/app/api/invoices/${inv.id}`)).status, 404);
    assert.strictEqual((await piet.post('/app/api/invoices/export/mark', { ids: [inv.id] })).body.marked, 0);
    // Eigen nummering per organisatie.
    const own = (await piet.post('/app/api/invoices', { data: { customer: { name: 'Y' }, lines: [{ description: 'Iets', qty: 1, price: 10 }] } })).body;
    await baas.post(`/app/api/invoices/${inv.id}/finalize`, {});
    assert.match((await piet.post(`/app/api/invoices/${own.id}/finalize`, {})).body.number, /-0001$/);
  } finally {
    server.close();
  }
});

test('facturen: crediteren kan nooit meer dan de factuur, de voorraad komt één keer terug (T-02)', async () => {
  const { db, server, as } = await setup();
  try {
    const baas = await as('baas');
    const item = (await baas.post('/app/api/stock/items', { code: 'ZAND', name: 'Straatzand', unit: 'zak', salePrice: 7.5, onHand: 10 })).body;
    /**
     * De voorraadstand van het artikel.
     * @returns {Promise<number>} De stand.
     */
    const onHand = async () => (await baas.get(`/app/api/stock/items/${item.id}`)).body.onHand;
    const draft = (await baas.post('/app/api/invoices', { data: { customer: { name: 'Balieklant' }, lines: [{ code: 'ZAND', description: 'Straatzand', qty: 3, price: 7.5 }] } })).body;
    const invoice = (await baas.post(`/app/api/invoices/${draft.id}/finalize`, {})).body;
    assert.strictEqual(await onHand(), 7);

    // Eerste credit: gedeeltelijk (1 van de 3).
    const first = (await baas.post(`/app/api/invoices/${invoice.id}/credit`, {})).body;
    assert.deepStrictEqual(first.data.lines.map((line) => line.qty), [-3]);
    await baas.put(`/app/api/invoices/${first.id}`, { data: { ...first.data, lines: [{ ...first.data.lines[0], qty: -1 }] } });
    assert.strictEqual((await baas.post(`/app/api/invoices/${first.id}/finalize`, {})).status, 200);
    assert.strictEqual(await onHand(), 8);
    // FU-05: een deelcredit laat de factuur openstaan (niet gecrediteerd).
    assert.strictEqual((await baas.get(`/app/api/invoices/${invoice.id}`)).body.creditedAt, null);

    // Tweede credit begint met wat er nog over is; verhogen boven het restant wordt geweigerd bij definitief maken.
    const second = (await baas.post(`/app/api/invoices/${invoice.id}/credit`, {})).body;
    assert.deepStrictEqual(second.data.lines.map((line) => line.qty), [-2]);
    await baas.put(`/app/api/invoices/${second.id}`, { data: { ...second.data, lines: [{ ...second.data.lines[0], qty: -3 }] } });
    const tooMuch = await baas.post(`/app/api/invoices/${second.id}/finalize`, {});
    assert.strictEqual(tooMuch.status, 409, JSON.stringify(tooMuch.body));
    assert.match(tooMuch.body.message, /nog te crediteren/);
    assert.strictEqual(await onHand(), 8, 'een geweigerde credit boekt niets terug');
    // Zelfde bedrag maar meer stuks van het artikel (lagere prijs): ook geweigerd, anders komt er te veel voorraad terug.
    await baas.put(`/app/api/invoices/${second.id}`, { data: { ...second.data, lines: [{ ...second.data.lines[0], qty: -5, price: 1 }] } });
    const tooMany = await baas.post(`/app/api/invoices/${second.id}/finalize`, {});
    assert.strictEqual(tooMany.status, 409);
    assert.match(tooMany.body.message, /artikel ZAND/);
    await baas.put(`/app/api/invoices/${second.id}`, { data: { ...second.data, lines: [{ ...second.data.lines[0], qty: -2 }] } });
    assert.strictEqual((await baas.post(`/app/api/invoices/${second.id}/finalize`, {})).status, 200);
    assert.strictEqual(await onHand(), 10);
    assert.ok((await baas.get(`/app/api/invoices/${invoice.id}`)).body.creditedAt, 'na de volledige credit is de factuur gecrediteerd');

    // Alles is gecrediteerd: geen nieuwe creditfactuur en de voorraad blijft staan.
    const third = await baas.post(`/app/api/invoices/${invoice.id}/credit`, {});
    assert.strictEqual(third.status, 409);
    assert.match(third.body.message, /al volledig gecrediteerd/);
    assert.strictEqual(await onHand(), 10);
    assert.strictEqual(Number(db.prepare("SELECT COUNT(*) AS n FROM invoices WHERE credit_of = ?").get(invoice.id).n), 2);
  } finally {
    server.close();
  }
});

test('facturen: een concept-credit dat blijft liggen kan niet meer definitief als de factuur intussen volledig gecrediteerd is', async () => {
  const { db, server, as } = await setup();
  try {
    const baas = await as('baas');
    const draft = (await baas.post('/app/api/invoices', { data: { customer: { name: 'Klant' }, lines: [{ description: 'Advies', qty: 2, price: 50 }] } })).body;
    const invoice = (await baas.post(`/app/api/invoices/${draft.id}/finalize`, {})).body;
    const credit = (await baas.post(`/app/api/invoices/${invoice.id}/credit`, {})).body;
    // Een tweede concept-credit (zoals de webshop er een maakt bij een retour) naast het open concept.
    const tenantId = db.prepare('SELECT tenant_id FROM invoices WHERE id = ?').get(invoice.id).tenant_id;
    const copyId = require('node:crypto').randomUUID();
    db.prepare(`INSERT INTO invoices (id, tenant_id, kind, credit_of, customer_name, invoice_date, due_date, subtotal, vat_total, total, data, status, created_at, updated_at)
      SELECT ?, tenant_id, kind, credit_of, customer_name, invoice_date, due_date, subtotal, vat_total, total, data, status, created_at, updated_at FROM invoices WHERE tenant_id = ? AND id = ?`).run(copyId, tenantId, credit.id);
    assert.strictEqual((await baas.post(`/app/api/invoices/${credit.id}/finalize`, {})).status, 200);
    const late = await baas.post(`/app/api/invoices/${copyId}/finalize`, {});
    assert.strictEqual(late.status, 409, JSON.stringify(late.body));
    assert.match(late.body.message, /al volledig gecrediteerd/);
  } finally {
    server.close();
  }
});

test('facturen: betaald en weer openstaand zetten komt in het auditlogboek (B-19)', async () => {
  const { db, server, as } = await setup();
  try {
    const baas = await as('baas');
    const draft = (await baas.post('/app/api/invoices', { data: { customer: { name: 'Klant' }, lines: [{ description: 'Advies', qty: 1, price: 50 }] } })).body;
    const invoice = (await baas.post(`/app/api/invoices/${draft.id}/finalize`, {})).body;
    assert.strictEqual((await baas.post(`/app/api/invoices/${invoice.id}/paid`, { paid: true, date: '2026-11-01' })).body.status, 'betaald');
    // Zonder online betaling hoeft terugzetten geen bevestiging.
    assert.strictEqual((await baas.post(`/app/api/invoices/${invoice.id}/paid`, { paid: false })).body.status, 'definitief');
    // Nogmaals openstaand zetten verandert niets en geeft geen tweede regel.
    await baas.post(`/app/api/invoices/${invoice.id}/paid`, { paid: false });
    const rows = db.prepare("SELECT action, detail FROM audit WHERE action IN ('factuur_betaald', 'factuur_onbetaald') ORDER BY created_at").all();
    assert.deepStrictEqual(rows.map((row) => row.action), ['factuur_betaald', 'factuur_onbetaald']);
    const detail = typeof rows[0].detail === 'string' ? JSON.parse(rows[0].detail) : rows[0].detail;
    assert.deepStrictEqual([detail.number, detail.date], [invoice.number, '2026-11-01']);
  } finally {
    server.close();
  }
});
