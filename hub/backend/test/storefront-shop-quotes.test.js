// Test van Mijn account > Offertes in de eigen webshop (TAK-0044): de koppeling met de API en de pagina's.
const test = require('node:test');
const assert = require('node:assert');
const { createProjectLists } = require('../src/webshop/storefront-project-lists');
const { shopQuotesPage, shopQuotePage } = require('../src/webshop/storefront-shop-quote-pages');

const QUOTE = '33333333-3333-4333-8333-333333333333';

test('overview en show lezen met de shopsessie en vertalen de uitkomst', async () => {
  const calls = [];
  const api = { request: async (method, path, options) => { calls.push([method, path, options.session]); return path.endsWith(QUOTE) ? { status: 200, data: { quote: { number: 'OF2026-0001' } } } : { status: 200, data: { data: [{ id: QUOTE }] } }; } };
  const { quotes } = createProjectLists({ api });
  assert.deepStrictEqual(await quotes.overview({ shopSession: 's1' }), { quotes: [{ id: QUOTE }] });
  assert.deepStrictEqual(await quotes.show({ shopSession: 's1' }, QUOTE), { quote: { number: 'OF2026-0001' } });
  assert.deepStrictEqual(calls.map((call) => call[1]), ['shop/account/quotes', `shop/account/quotes/${QUOTE}`]);
  assert.deepStrictEqual(await quotes.show({ shopSession: 's1' }, '../x'), { error: 'not_found' });
  assert.deepStrictEqual(await quotes.overview({ headers: {} }), { error: 'failed' });
  const forbidden = createProjectLists({ api: { request: async () => ({ status: 403, data: {} }) } }).quotes;
  assert.deepStrictEqual(await forbidden.overview({ shopSession: 's1' }), { error: 'business_only' });
});

test('accept stuurt versie, akkoord en alleen ingevulde velden, en vertaalt de foutcodes', async () => {
  let sent = null;
  const ok = createProjectLists({ api: { request: async (method, path, options) => { sent = { method, path, body: options.body }; return { status: 200, data: {} }; } } }).quotes;
  assert.deepStrictEqual(await ok.accept({ shopSession: 's1' }, QUOTE, { version: 'v1', terms: true, deliveryAddress: '', projectNote: 'Villa' }), { ok: true });
  assert.strictEqual(sent.path, `shop/account/quotes/${QUOTE}/accept`);
  assert.deepStrictEqual(sent.body, { version: 'v1', terms: true, project_note: 'Villa' });
  // Zonder aangevinkte voorwaarden gaat er geen verzoek naar de API.
  sent = null;
  assert.deepStrictEqual(await ok.accept({ shopSession: 's1' }, QUOTE, { version: 'v1', terms: false, deliveryAddress: '', projectNote: '' }), { error: 'invalid' });
  assert.strictEqual(sent, null);
  for (const [status, data, error] of [[409, { code: 'changed' }, 'changed'], [409, { code: 'expired' }, 'expired'], [409, { code: 'answered' }, 'answered'], [422, {}, 'invalid'], [404, {}, 'not_found'], [500, {}, 'failed']]) {
    const failing = createProjectLists({ api: { request: async () => ({ status, data }) } }).quotes;
    assert.deepStrictEqual(await failing.accept({ shopSession: 's1' }, QUOTE, { version: 'v', terms: true, deliveryAddress: '', projectNote: '' }), { error });
  }
});

test('de pagina\'s escapen teksten, tonen de status en het akkoordformulier alleen bij een open offerte', () => {
  const overview = shopQuotesPage({ quotes: [
    { id: QUOTE, number: 'OF2026-0001', title: '<b>Villa</b>', status: 'ontvangen', valid_until: '2026-12-31', excl_cents: 12345 },
    { id: 'x', number: 'OF2026-0002', title: null, status: 'aangevraagd', valid_until: '2026-12-31', excl_cents: 100 },
  ] }, [], 'akkoord');
  assert.ok(overview.includes('&lt;b&gt;Villa&lt;/b&gt;') && !overview.includes('<b>Villa</b>'));
  assert.ok(overview.includes('Ontvangen') && overview.includes('Aangevraagd') && overview.includes('31-12-2026'));
  assert.ok(overview.includes(`href="${QUOTE}/"`) && !overview.includes('href="x/"'));
  assert.ok(overview.includes('je akkoord is vastgelegd'));
  assert.ok(shopQuotesPage({ quotes: [] }, []).includes('nog geen offertes'));
  assert.ok(shopQuotesPage({ error: 'business_only' }, []).includes('zakelijke klanten'));
  const quote = { number: 'OF2026-0001', title: 'Villa', shop_status: 'ontvangen', can_respond: true, version: 'abc', valid_until: '2026-12-31', excl_cents: 1000, vat_cents: 210, total_cents: 1210,
    lines: [{ description: 'Slang <x>', code: 'A1', quantity: '2', unit: 'st', unit_price_cents: 500, amount_cents: 1000 }] };
  const open = shopQuotePage(quote, []);
  assert.ok(open.includes('Slang &lt;x&gt;') && open.includes('action="akkoord/"') && open.includes('name="delivery_address"') && open.includes('name="project_note"') && open.includes('value="abc"'));
  const done = shopQuotePage({ ...quote, can_respond: false, shop_status: 'geaccepteerd' }, []);
  assert.ok(done.includes('Geaccepteerd') && !done.includes('action="akkoord/"'));
});

test('pdf: levert alleen een echte PDF uit de API en vertaalt de foutcodes', async () => {
  const pdf = Buffer.from('%PDF-1.4 test').toString('base64');
  const ok = createProjectLists({ api: { request: async () => ({ status: 200, data: { file_name: 'offerte-OF1.pdf', pdf_base64: pdf } }) } }).quotes;
  const file = await ok.pdf({ shopSession: 's1' }, QUOTE);
  assert.strictEqual(file.name, 'offerte-OF1.pdf');
  assert.strictEqual(file.body.toString(), '%PDF-1.4 test');
  assert.deepStrictEqual(await ok.pdf({ shopSession: 's1' }, '../x'), { error: 'not_found' });
  const fake = createProjectLists({ api: { request: async () => ({ status: 200, data: { pdf_base64: Buffer.from('<html>').toString('base64') } }) } }).quotes;
  assert.deepStrictEqual(await fake.pdf({ shopSession: 's1' }, QUOTE), { error: 'failed' });
  for (const [status, error] of [[404, 'not_found'], [403, 'business_only'], [500, 'failed']]) {
    const failing = createProjectLists({ api: { request: async () => ({ status, data: {} }) } }).quotes;
    assert.deepStrictEqual(await failing.pdf({ shopSession: 's1' }, QUOTE), { error });
  }
  assert.ok(shopQuotePage({ number: 'OF1', shop_status: 'ontvangen', lines: [] }, []).includes('href="offerte.pdf"'));
});
