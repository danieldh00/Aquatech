// De variant-keuze van de shop volgt de volgorde van het blok Subartikelen in Artikelen (Melding: TAK-0167).
const test = require('node:test');
const assert = require('node:assert');
const { createApiStorefrontData } = require('../src/webshop/api-storefront-data');

const GROUP = '0193a1c2-0000-7000-8000-0000000000a0';

/**
 * Een artikel uit de catalogus van de API: een subartikel van de groep met een lengte en een ingestelde volgorde.
 * @param {number} meters De lengte in meter (ook in de code).
 * @param {number} subSort De ingestelde volgorde (0 = niet ingesteld).
 * @returns {object} Het artikel.
 */
function cable(meters, subSort) {
  return {
    id: `0193a1c2-0000-7000-8000-0000000001${String(meters).padStart(2, '0')}`, code: `WC-${meters}`, name: `Kabel ${meters} meter`, unit: 'st', group_id: GROUP,
    sub_values: { Lengte: `${meters} meter` }, sub_sort: subSort, vat_rate: 21, category_id: null, price: { excl_cents: 1000, incl_cents: 1210 }, business: { excl_cents: 1000, list_excl_cents: 1000 },
    stock: { managed: false, available: null, display: 'auto', display_days: null }, wholesale: { pack_size: 1, minimum: 1, tiers: [] }, packagings: [],
  };
}

/**
 * De subartikelen van de groep zoals de shop ze toont.
 * @param {object[]} articles De artikelen van de feed.
 * @returns {Promise<string[]>} De codes in volgorde.
 */
async function shownOrder(articles) {
  const api = { request: async () => ({ status: 200, data: { categories: [], payments: { online: false }, groups: [{ id: GROUP, code: 'WC-651', name: 'Kabel', unit: 'st', options: [{ name: 'Lengte', values: [] }] }], articles } }) };
  const data = createApiStorefrontData({ api });
  await data.warm('t1');
  const product = data.catalogOf('t1').products.find((candidate) => candidate.code === 'WC-651');
  return product.subItems.map((subItem) => subItem.code);
}

test('subartikelen: de ingestelde volgorde gaat voor de sortering op waarde', async () => {
  // Waarde-sortering zou 10, 20, 30, 40, 50 geven; de eigenaar zette 30, 40, 50 eerst.
  assert.deepStrictEqual(await shownOrder([cable(10, 4), cable(20, 5), cable(30, 1), cable(40, 2), cable(50, 3)]), ['WC-30', 'WC-40', 'WC-50', 'WC-10', 'WC-20']);
});

test('subartikelen: zonder ingestelde volgorde blijft de sortering op waarde', async () => {
  assert.deepStrictEqual(await shownOrder([cable(30, 0), cable(10, 0), cable(20, 0)]), ['WC-10', 'WC-20', 'WC-30']);
});

test('subartikelen: een ingestelde volgorde staat voor de artikelen zonder', async () => {
  assert.deepStrictEqual(await shownOrder([cable(10, 0), cable(20, 2), cable(30, 1)]), ['WC-30', 'WC-20', 'WC-10']);
});
