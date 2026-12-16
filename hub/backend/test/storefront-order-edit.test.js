// Test van de wijzig-koppeling van de shop met de webshop-API (TAK-0041): regel-id's en wijzigrechten lezen, wijziging sturen.
const test = require('node:test');
const assert = require('node:assert');
const { createOrderEdit } = require('../src/webshop/storefront-order-edit');

const ORDER = '11111111-1111-4111-8111-111111111111';

test('details geeft de regel-id\'s in volgorde en de wijzigrechten, en niets zonder rechten of zonder klant', async () => {
  const calls = [];
  const api = { request: async (method, path) => { calls.push([method, path]); return { status: 200, data: { order: { lines: [{ id: 'a' }, { id: 'b' }], edit: { allowed: true, paid: false, full: true } } } }; } };
  const edit = createOrderEdit({ api });
  const details = await edit.details({}, ORDER, { id: 'cust-1' });
  assert.deepStrictEqual(details, { lineIds: ['a', 'b'], edit: { allowed: true, paid: false, full: true } });
  assert.strictEqual(calls[0][1], `shop/orders/${ORDER}?customer_id=cust-1`);
  assert.strictEqual(await edit.details({}, ORDER, null), null);
  assert.strictEqual(await edit.details({}, 'geen-uuid', { id: 'cust-1' }), null);
  const noEdit = createOrderEdit({ api: { request: async () => ({ status: 200, data: { order: { lines: [] } } }) } });
  assert.strictEqual(await noEdit.details({}, ORDER, { id: 'cust-1' }), null);
});

test('change stuurt de wijziging met de shopsessie en geeft de foutcode van de API terug', async () => {
  let sent = null;
  const api = { request: async (method, path, options) => { sent = { method, path, options }; return { status: 403, data: { code: 'customer_edit_locked' } }; } };
  const edit = createOrderEdit({ api });
  assert.deepStrictEqual(await edit.change({ shopSession: 's1' }, ORDER, [{ op: 'qty', line_id: 'a', qty: 2 }]), { error: 'customer_edit_locked' });
  assert.strictEqual(sent.method, 'POST');
  assert.strictEqual(sent.path, `shop/account/orders/${ORDER}/changes`);
  assert.deepStrictEqual(sent.options.body, { changes: [{ op: 'qty', line_id: 'a', qty: 2 }] });
  assert.deepStrictEqual(await edit.change({}, ORDER, []), { error: 'order_not_found' });
  const ok = createOrderEdit({ api: { request: async () => ({ status: 200, data: { order: {} } }) } });
  assert.deepStrictEqual(await ok.change({ shopSession: 's1' }, ORDER, []), { ok: true });
});
