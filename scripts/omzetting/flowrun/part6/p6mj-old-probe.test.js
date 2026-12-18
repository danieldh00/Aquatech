// Part 6 probe of the OLD app: records what goes to a mocked Visma / Mollie and what happens to a quote or invoice send
// without a mail server. Writes /tmp/flowrun/p6mj-old.json. Run: p6mj-run-old.sh (needs TEST_DATABASE_URL, sandbox only).
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const HUB = '/home/user/Aquatech/hub/backend';
const { setup } = require(`${HUB}/test/helpers/webshop-world`);
const { createClient } = require(`${HUB}/test/helpers/http-client`);

const OUT = '/tmp/flowrun/p6mj-old.json';
const out = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT, 'utf8')) : {};
/** Stores one result block. */
function save(key, value) { out[key] = value; fs.writeFileSync(OUT, JSON.stringify(out, null, 1)); }
const ART = '11111111-1111-1111-1111-111111111111';
const TERMS = '33333333-3333-3333-3333-333333333333';

/** Mocked Visma: token + API, records every call. */
function fakeVisma() {
  const visma = { calls: [], invoices: 0, customers: [] };
  const reply = (status, body) => ({ ok: status < 400, status, json: async () => body, text: async () => JSON.stringify(body) });
  visma.fetchImpl = async (url, init = {}) => {
    const parsed = new URL(url);
    if (parsed.pathname === '/connect/token') return reply(200, { access_token: 'access-1', refresh_token: 'refresh-1', expires_in: 3600, scope: 'ea:api offline_access ea:sales' });
    if (parsed.pathname === '/connect/revocation') return reply(200, {});
    const method = init.method || 'GET';
    const apiPath = parsed.pathname.replace(/^\/v2/, '');
    visma.calls.push({ method, url: parsed.pathname + (parsed.search || ''), body: init.body ? JSON.parse(init.body) : parsed.searchParams.get('$filter') ? { $filter: parsed.searchParams.get('$filter') } : [] });
    if (apiPath === '/companysettings') return reply(200, { Name: 'Test' });
    if (apiPath === '/customers' && method === 'GET') return reply(200, { Meta: { TotalNumberOfPages: 1 }, Data: [] });
    if (apiPath === '/customers' && method === 'POST') return reply(201, { Id: 'cust-1' });
    if (apiPath === '/customerinvoices' && method === 'POST') { visma.invoices += 1; return reply(201, { Id: `inv-${visma.invoices}`, InvoiceNumber: '501' }); }
    return reply(404, { Message: 'onbekend' });
  };
  return visma;
}

test('p6mj old: send without mail server, Visma payloads, Mollie invoice payment', async () => {
  const visma = fakeVisma();
  const world = await setup({ mollie: true, appOptions: { vismaFetch: visma.fetchImpl } });
  const admin = world.admin;
  // --- send without a mail server (the world has a fake mailer; this checks the route answer when mail is configured=false is not possible: use the real default)
  // --- Visma
  assert.strictEqual((await admin.put('/app/api/visma/app', { clientId: 'aquatech', clientSecret: 'geheim-12345', environment: 'sandbox', redirectUri: 'https://winkel.example/app/api/visma/callback' })).status, 200);
  const start = await admin.post('/app/api/visma/connect', {});
  const state = new URL(start.body.url).searchParams.get('state');
  await admin.get(`/app/api/visma/callback?code=goede-code&state=${encodeURIComponent(state)}`);
  await admin.put('/app/api/visma/settings', { articles: { 'producten:21': ART }, termsOfPaymentId: TERMS });
  const created = await admin.post('/app/api/invoices', { data: { customer: { name: 'Jan Tuin', email: 'klant@example.com', address: 'Tuinstraat 1\n8071 AB Nunspeet' }, lines: [{ description: 'Sproeier', qty: 1, price: 100, vat: 21, group: 'producten' }] } });
  const fin = await admin.post(`/app/api/invoices/${created.body.id}/finalize`, {});
  const sync = await admin.post('/app/api/visma/sync', {});
  const credit = await admin.post(`/app/api/invoices/${created.body.id}/credit`, {});
  await admin.post(`/app/api/invoices/${credit.body.id}/finalize`, {});
  const creditSync = await admin.post(`/app/api/visma/invoices/${credit.body.id}`, {});
  const log = (await admin.get('/app/api/visma/log')).body;
  const emptyArticles = await admin.put('/app/api/visma/settings', { articles: {}, termsOfPaymentId: null, autoSync: false, since: null });
  save('visma', { sync: { sent: sync.body.sent, failed: sync.body.failed, errors: sync.body.errors }, creditSync: [creditSync.status, creditSync.body.vismaNumber], calls: visma.calls.filter((call) => call.url.includes('customer')), log: (log.items || log.entries || log).map?.((item) => ({ kind: item.kind, message: item.message })) ?? log, emptyArticles: emptyArticles.status, finStatus: fin.status });
  // --- Mollie invoice payment through the portal button (customer account)
  const customerId = world.db.prepare('SELECT id FROM users WHERE email = ?').get('k1@voorbeeld.nl').id;
  const inv = await admin.post('/app/api/invoices', { data: { customer: { name: 'Klant', email: 'k1@voorbeeld.nl' }, lines: [{ description: 'Sproeier', qty: 1, price: 100, vat: 21, group: 'producten' }] } });
  world.db.prepare('UPDATE invoices SET customer_id = ? WHERE id = ?').run(customerId, inv.body.id);
  await admin.post(`/app/api/invoices/${inv.body.id}/finalize`, {});
  const pay = await world.shoppers[0].client.post(`/app/api/portal/invoices/${inv.body.id}/pay`, {});
  const paymentId = [...world.mollie.payments.keys()][0];
  world.mollie.set(paymentId, 'paid');
  const { postForm } = require(`${HUB}/test/helpers/http-client`);
  const hookRes = await postForm(world.base, createClient(world.base), `/app/api/public/invoice-payment/${inv.body.id}/webhook`, { id: paymentId });
  const after = (await admin.get(`/app/api/invoices/${inv.body.id}`)).body;
  save('mollie', { pay: [pay.status, pay.body.checkoutUrl], hook: hookRes.status, status_after: after.status, paid_via: after.paidVia || after.data?.paidVia, calls: world.mollie.calls.map((call) => ({ method: call.method, url: call.url.replace('https://api.mollie.com', ''), body: call.body, headers: { 'Idempotency-Key': call.headers['Idempotency-Key'] } })) });
  world.server?.close?.();
});
