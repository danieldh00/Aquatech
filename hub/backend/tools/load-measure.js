// @ts-check
// Lastmeting van de leesroutes (structureel hiaat H-08, voorbereiding op H-01): start de app tegen een testschema met
// testdata en meet per route de antwoordtijd en hoe lang de hoofdthread (event loop) stilstaat terwijl de route
// gelijktijdig wordt opgevraagd. Een route met een hoge vertraging van de hoofdthread draait zware synchrone queries
// en is een kandidaat voor db.async. Het resultaat komt als tabel in de console en als Excel-bestand.
//
// Gebruik (TEST_DATABASE_URL verplicht, de testwachtwoord-hash gaat sneller met de import):
//   TEST_DATABASE_URL=postgres://… node --import ./test/helpers/fast-scrypt.js tools/load-measure.js [--pool 0|5] [--schaal klein|middel|groot] [--rounds 30] [--concurrency 8] [--out bestand.xlsx]
//   Met PG_POOL_SIZE=0 draait db.async synchroon (de situatie vóór de pool), handig om beide te vergelijken.
const fs = require('fs');
const { monitorEventLoopDelay } = require('perf_hooks');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createClient, listen } = require('../test/helpers/http-client');
const { buildWorkbook } = require('../src/mcp/xlsx-writer');
const { inflate, SCALES } = require('./load-scale');

/** Leesroutes van de beheerder die gemeten worden (alleen GET, zonder id's in het pad). */
const ROUTES = [
  '/app/api/me', '/app/api/config', '/app/api/tasks', '/app/api/kpis', '/app/api/news', '/app/api/my-day',
  '/app/api/plans', '/app/api/admin/plans', '/app/api/quotes', '/app/api/quote-customers?q=a', '/app/api/quote-costs',
  '/app/api/workorders', '/app/api/workorders-deleted', '/app/api/worklog', '/app/api/invoices', '/app/api/debtors',
  '/app/api/customers', '/app/api/dossiers', '/app/api/locations', '/app/api/service-requests', '/app/api/outsourcing',
  '/app/api/stock', '/app/api/stock/articles', '/app/api/stock/movements', '/app/api/stock/reservations', '/app/api/stock/reorder',
  '/app/api/stock/shop-products', '/app/api/stock/related', '/app/api/stock/merge-suggestions', '/app/api/stock/code-conversion',
  '/app/api/stock-counts', '/app/api/suppliers', '/app/api/purchase-orders', '/app/api/purchase-orders/proposals',
  '/app/api/admin/users', '/app/api/admin/audit', '/app/api/admin/history', '/app/api/admin/web-orders',
  '/app/api/admin/web-orders/to-pick', '/app/api/admin/web-orders/backorders', '/app/api/admin/web-returns',
  '/app/api/admin/webshop-report', '/app/api/admin/shop-funnel', '/app/api/admin/ai-usage', '/app/api/admin/backups',
  '/app/api/orderpick/orders', '/app/api/orderpick/receipts', '/app/api/search?q=jansen', '/app/api/catalog',
];

/**
 * Leest een optie van de opdrachtregel.
 * @param {string} name Naam zonder streepjes.
 * @param {string} fallback Standaardwaarde.
 * @returns {string} De waarde.
 */
function option(name, fallback) {
  const index = process.argv.indexOf(`--${name}`);
  return index >= 0 && process.argv[index + 1] ? process.argv[index + 1] : fallback;
}

/**
 * Geeft een percentiel van een gesorteerde lijst.
 * @param {number[]} sorted Oplopend gesorteerde waarden.
 * @param {number} fraction Fractie tussen 0 en 1.
 * @returns {number} De waarde op die plek.
 */
function percentile(sorted, fraction) {
  if (!sorted.length) return 0;
  return sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * fraction))];
}

/**
 * Meet één route: `rounds` verzoeken met `concurrency` tegelijk, met een vertragingsmeter op de hoofdthread.
 * @param {object} client De ingelogde client.
 * @param {string} route Het pad.
 * @param {number} rounds Aantal verzoeken.
 * @param {number} concurrency Aantal gelijktijdige verzoeken.
 * @returns {Promise<object>} De meting (status, p50/p95 in ms, vertraging van de hoofdthread in ms, grootte).
 */
async function measure(client, route, rounds, concurrency) {
  const loop = monitorEventLoopDelay({ resolution: 5 });
  const times = [];
  let status = 0;
  let bytes = 0;
  let next = 0;
  loop.enable();
  const started = process.hrtime.bigint();
  await Promise.all(Array.from({ length: concurrency }, async () => {
    while (next < rounds) {
      next += 1;
      const begin = process.hrtime.bigint();
      const response = await client.get(route);
      times.push(Number(process.hrtime.bigint() - begin) / 1e6);
      status = response.status;
      bytes = JSON.stringify(response.body || '').length;
    }
  }));
  const seconds = Number(process.hrtime.bigint() - started) / 1e9;
  loop.disable();
  times.sort((left, right) => left - right);
  return {
    route,
    status,
    p50: Math.round(percentile(times, 0.5)),
    p95: Math.round(percentile(times, 0.95)),
    loopP99: Math.round(loop.percentile(99) / 1e6),
    loopMax: Math.round(loop.max / 1e6),
    perSecond: Math.round(rounds / seconds),
    kilobytes: Math.round(bytes / 1024),
  };
}

/**
 * Start de app, vult een testomgeving, meet alle routes en schrijft de uitkomst.
 * @returns {Promise<void>} Klaar als alles is gemeten.
 */
async function main() {
  if (!process.env.TEST_DATABASE_URL) throw new Error('TEST_DATABASE_URL is verplicht.');
  process.env.PG_POOL_SIZE = option('pool', process.env.PG_POOL_SIZE || '5');
  const rounds = Number(option('rounds', '30'));
  const concurrency = Number(option('concurrency', '8'));
  const out = option('out', '');
  // Alleen een naam uit de vaste lijst gaat verder (en in het log): geen invoer van de opdrachtregel in de uitvoer.
  const scale = Object.keys(SCALES).find((name) => name === option('schaal', 'klein'));
  if (!scale) throw new Error('Onbekende schaal (kies klein, middel of groot).');
  const db = openDb();
  const store = createStore(db);
  await store.createAccount(store.ensureTenant().id, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: 'Tuin-Plan-2026!' }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ secret: 'z'.repeat(64), db, env: { MULTITENANCY: '1', ADMIN_TOTP_REQUIRED: '0' } }));
  try {
    const baas = createClient(base);
    await baas.login('baas', 'Tuin-Plan-2026!');
    const tenant = (await baas.post('/app/api/platform/tenants', { name: 'Groen BV', slug: 'groen', admin: { username: 'piet', password: 'Gras-Pomp-2027!', mustChangePassword: false } })).body.tenant;
    const env = (await baas.post(`/app/api/platform/tenants/${tenant.id}/environments`, { name: 'Test' })).body.tenant;
    const seeded = await baas.post(`/app/api/platform/tenants/${env.id}/testdata`);
    const admin = createClient(base);
    const account = seeded.body.accounts.find((entry) => entry.username.endsWith('.beheerder'));
    const login = await admin.login(account.username, seeded.body.password, env.slug);
    if (login.status !== 200) throw new Error(`Inloggen mislukt (${login.status}).`);
    const added = inflate(db, env.id, scale);
    console.log('Schaal %s, extra rijen: %s', scale, JSON.stringify(added));
    const rows = [];
    for (const route of ROUTES) rows.push(await measure(admin, route, rounds, concurrency));
    rows.sort((left, right) => right.loopP99 - left.loopP99 || right.p95 - left.p95);
    console.log('Pool %d, %d verzoeken per route, %d tegelijk', Number(process.env.PG_POOL_SIZE) || 0, rounds, concurrency);
    console.table(rows);
    if (out) {
      const columns = [
        { header: 'Route', key: 'route', width: 48 }, { header: 'Status', key: 'status', type: 'number' },
        { header: 'p50 (ms)', key: 'p50', type: 'number' }, { header: 'p95 (ms)', key: 'p95', type: 'number' },
        { header: 'Hoofdthread p99 (ms)', key: 'loopP99', type: 'number' }, { header: 'Hoofdthread max (ms)', key: 'loopMax', type: 'number' },
        { header: 'Verzoeken/s', key: 'perSecond', type: 'number' }, { header: 'Antwoord (kB)', key: 'kilobytes', type: 'number' },
      ];
      fs.writeFileSync(out, buildWorkbook([{ name: 'Lastmeting', columns, rows }]));
      console.log('Excel geschreven naar het bestand van --out.');
    }
  } finally {
    server.close();
  }
  process.exit(0);
}

main().catch((error) => { console.error(error); process.exit(1); });
