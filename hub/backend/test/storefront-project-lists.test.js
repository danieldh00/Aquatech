// Test van de projectlijsten in de eigen webshop (TAK-0044): de koppeling met de API en de pagina's.
const test = require('node:test');
const assert = require('node:assert');
const { createProjectLists } = require('../src/webshop/storefront-project-lists');
const { projectListsPage, projectListPage, saveFormHtml, quoteFormPage } = require('../src/webshop/storefront-project-list-pages');

const LIST = '22222222-2222-4222-8222-222222222222';

test('overview leest de lijsten met de shopsessie en vertaalt 403 naar business_only', async () => {
  const calls = [];
  const api = { request: async (method, path, options) => { calls.push([method, path, options.session]); return { status: 200, data: { data: [{ id: LIST, name: 'Tuin Jansen' }] } }; } };
  const lists = createProjectLists({ api });
  assert.deepStrictEqual(await lists.overview({ shopSession: 's1' }), { lists: [{ id: LIST, name: 'Tuin Jansen' }] });
  assert.deepStrictEqual(calls[0], ['GET', 'shop/account/project-lists', 's1']);
  assert.deepStrictEqual(await lists.overview({ headers: {} }), { error: 'failed' });
  const forbidden = createProjectLists({ api: { request: async () => ({ status: 403, data: {} }) } });
  assert.deepStrictEqual(await forbidden.overview({ shopSession: 's1' }), { error: 'business_only' });
});

test('save stuurt naam en regels, en geeft het id of een vaste foutcode', async () => {
  let sent = null;
  const ok = createProjectLists({ api: { request: async (method, path, options) => { sent = { method, path, body: options.body }; return { status: 201, data: { list: { id: LIST } } }; } } });
  assert.deepStrictEqual(await ok.save({ shopSession: 's1' }, { name: 'Tuin', note: '', lines: [{ code: 'A1', qty: 2 }] }), { id: LIST });
  assert.strictEqual(sent.method, 'POST');
  assert.deepStrictEqual(sent.body, { name: 'Tuin', lines: [{ code: 'A1', qty: 2 }] });
  const limit = createProjectLists({ api: { request: async () => ({ status: 409, data: { code: 'project_list_limit' } }) } });
  assert.deepStrictEqual(await limit.save({ shopSession: 's1' }, { name: 'x', note: '', lines: [] }), { error: 'limit' });
  const invalid = createProjectLists({ api: { request: async () => ({ status: 422, data: {} }) } });
  assert.deepStrictEqual(await invalid.save({ shopSession: 's1' }, { name: 'x', note: '', lines: [] }), { error: 'invalid' });
});

test('show en remove weigeren een id dat geen uuid is zonder de API te bellen', async () => {
  let called = 0;
  const lists = createProjectLists({ api: { request: async () => { called += 1; return { status: 404, data: {} }; } } });
  assert.deepStrictEqual(await lists.show({ shopSession: 's1' }, '../x'), { error: 'not_found' });
  assert.deepStrictEqual(await lists.remove({ shopSession: 's1' }, 'nope'), { error: 'not_found' });
  assert.strictEqual(called, 0);
  assert.deepStrictEqual(await lists.show({ shopSession: 's1' }, LIST), { error: 'not_found' });
  assert.deepStrictEqual(await lists.remove({ shopSession: 's1' }, LIST), { error: 'not_found' });
});

test('de pagina\'s escapen namen, tonen niet-leverbare regels en bevatten de acties', () => {
  const overview = projectListsPage({ lists: [{ id: LIST, name: '<b>Tuin</b>', note: null, line_count: 2, value_excl_cents: 12345 }] }, [], 'opgeslagen');
  assert.ok(overview.includes('&lt;b&gt;Tuin&lt;/b&gt;'));
  assert.ok(!overview.includes('<b>Tuin</b>'));
  assert.ok(overview.includes('Je projectlijst is opgeslagen.'));
  assert.ok(projectListsPage({ lists: [] }, []).includes('nog geen projectlijsten'));
  assert.ok(projectListsPage({ error: 'business_only' }, []).includes('zakelijke klanten'));
  const detail = projectListPage({ name: 'Tuin', note: 'n', total_excl_cents: 1000, lines: [
    { code: 'A1', qty: 2, available: true, name: 'Slang', unit_excl_cents: 500, line_excl_cents: 1000 },
    { code: 'B2', qty: 1, available: false, name: 'B2', unit_excl_cents: null, line_excl_cents: null },
  ] }, []);
  assert.ok(detail.includes('Niet meer leverbaar'));
  assert.ok(detail.includes('value="replace"') && detail.includes('value="add"') && detail.includes('verwijderen/'));
  assert.ok(saveFormHtml().includes('name="name"'));
});

test('requestQuote stuurt regels met alleen ingevulde projectvelden en vertaalt de uitkomst', async () => {
  let sent = null;
  const ok = createProjectLists({ api: { request: async (method, path, options) => { sent = { method, path, body: options.body }; return { status: 201, data: { quote: { id: 'q1', number: 'OF2026-0001' }, duplicate: false } }; } } });
  const made = await ok.requestQuote({ shopSession: 's1' }, { lines: [{ code: 'A1', qty: 2 }], project: { name: ' Tuin ', remark: '  ', wish_date: '' } });
  assert.deepStrictEqual(made, { quote: { id: 'q1', number: 'OF2026-0001' }, duplicate: false });
  assert.strictEqual(sent.path, 'shop/account/quote-requests');
  assert.deepStrictEqual(sent.body, { lines: [{ code: 'A1', qty: 2 }], project: { name: 'Tuin' } });
  for (const [status, error] of [[409, 'not_possible'], [429, 'limit'], [422, 'invalid'], [404, 'not_found'], [500, 'failed']]) {
    const failing = createProjectLists({ api: { request: async () => ({ status, data: {} }) } });
    assert.deepStrictEqual(await failing.requestQuote({ shopSession: 's1' }, { lines: [], project: {} }), { error });
  }
  assert.deepStrictEqual(await createProjectLists({ api: { request: async () => ({ status: 201, data: {} }) } }).requestQuote({ headers: {} }, { lines: [], project: {} }), { error: 'failed' });
});

test('het offerteformulier escapet ingevulde waarden en toont de lijstkeuze en foutmelding', () => {
  const page = quoteFormPage({ lists: [{ id: LIST, name: '<i>Tuin</i>' }], values: { name: '"><script>', project_list_id: LIST }, error: 'ongeldig' }, []);
  assert.ok(!page.includes('<script>'));
  assert.ok(page.includes('&lt;i&gt;Tuin&lt;/i&gt;') && page.includes(`value="${LIST}" selected`));
  assert.ok(page.includes('niet in het verleden'));
  assert.ok(!quoteFormPage({ lists: [] }, []).includes('name="project_list_id"'));
});
