// Past bij en Vaak samen besteld uit de catalogus van de API (Melding: TAK-0134): relatedFor zet de artikel-ids van de feed om in codes.
const test = require('node:test');
const assert = require('node:assert');
const { createApiStorefrontData } = require('../src/webshop/api-storefront-data');

const PUMP = '0193a1c2-0000-7000-8000-000000000001';
const HOSE = '0193a1c2-0000-7000-8000-000000000002';
const NOZZLE = '0193a1c2-0000-7000-8000-000000000003';

/**
 * Een minimale API-client die één catalogus teruggeeft.
 * @param {Array<object>} articles De artikelen van de feed.
 * @returns {{ request: Function }} De client.
 */
function fakeApi(articles) {
  return { request: async () => ({ status: 200, data: { categories: [], groups: [], articles, payments: { online: false } } }) };
}

test('relatedFor: het artikel staat bij de artikelen die het in hun lijst hebben, plus de eigen lijst en samen besteld', async () => {
  const data = createApiStorefrontData({ api: fakeApi([
    { id: PUMP, code: 'PMP.1', related: [HOSE], fitted_by: [], bought_together: [] },
    { id: HOSE, code: 'SLG.1', related: [], fitted_by: [PUMP, NOZZLE], bought_together: [NOZZLE] },
    { id: NOZZLE, code: 'SPR.1', related: [HOSE], fitted_by: [], bought_together: [] },
  ]) });
  await data.warm('t1');
  const related = data.relatedFor('t1');
  assert.deepStrictEqual(related.get('SLG.1'), { fits: ['PMP.1', 'SPR.1'], together: ['SPR.1'] });
  assert.deepStrictEqual(related.get('PMP.1'), { fits: ['SLG.1'], together: [] });
  assert.strictEqual(related.get('onbekend'), undefined);
});

test('relatedFor: zonder gerelateerde artikelen een lege lijst', async () => {
  const data = createApiStorefrontData({ api: fakeApi([{ id: PUMP, code: 'PMP.1' }]) });
  await data.warm('t1');
  assert.strictEqual(data.relatedFor('t1').size, 0);
});
