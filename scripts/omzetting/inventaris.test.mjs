// Tests van de omzetlijst (inventaris.mjs). Draaien met `node --test scripts/omzetting/`.
import assert from 'node:assert/strict';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { extractRoutes, extractTables, merge, routeDomain, run, tableDomain } from './inventaris.mjs';

const FILE = 'hub/backend/src/verkoop/x.js';

test('herkent alle methodes en aanhalingstekens', () => {
  const source = `
    app.get('/a', h);
    router.post("/b", h);
    shop.put(\`/c\`, h);
    api.patch('/d', h);
    app.delete('/e/:id', h);
    app.all('/f', h);
    app.use('/g', mw);
    app.get(
      '/h', h);`;
  const found = extractRoutes(source, FILE).map((route) => `${route.methode} ${route.pad}`);
  assert.deepEqual(found, ['GET /a', 'POST /b', 'PUT /c', 'PATCH /d', 'DELETE /e/:id', 'ALL /f', 'USE /g', 'GET /h']);
});

test('slaat dynamische en padloze aanroepen over', () => {
  const source = `
    app.use(express.json());
    app.post(\`\${BASE}/:id\`, h);
    app.get(\`/x/\${id}\`, h);
    settings.get('sleutel');
    map.get('/niet-vergeten-geen', 1)
    db.async.get(sql, 1);`;
  const found = extractRoutes(source, FILE).map((route) => route.pad);
  assert.deepEqual(found, ['/niet-vergeten-geen']);
});

test('leest een lijst met paden', () => {
  const found = extractRoutes(`app.get(['/a', "/b", dyn, '/c'], h);`, FILE);
  assert.deepEqual(found.map((route) => route.pad), ['/a', '/b', '/c']);
});

test('tabellen: aangemaakt min later verwijderd', () => {
  const source = `
    CREATE TABLE users (id uuid);
    CREATE TABLE IF NOT EXISTS Quotes (id uuid);
    CREATE TABLE tijdelijk (id uuid);
    DROP TABLE IF EXISTS tijdelijk;`;
  assert.deepEqual(extractTables(source), ['users', 'quotes']);
});

test('domeinen', () => {
  assert.equal(routeDomain('hub/backend/src/webshop/a.js'), 'webshop');
  assert.equal(routeDomain('hub/backend/src/server.js'), 'kern');
  assert.equal(routeDomain('hub/backend/src/database/a.js'), 'kern');
  assert.equal(tableDomain('stock_items'), 'artikelen');
  assert.equal(tableDomain('web_orders'), 'webshop');
  assert.equal(tableDomain('iets_nieuws'), 'onbekend');
});

test('merge: status blijft, nieuw is open, verdwenen valt weg, uitsluitingen alleen voor nieuw', () => {
  const existing = {
    routes: [
      { methode: 'GET', pad: '/a', bestand: FILE, domein: 'fout', status: 'omgezet' },
      { methode: 'GET', pad: '/weg', bestand: FILE, domein: 'verkoop', status: 'open' },
    ],
    tabellen: [{ naam: 'quotes', domein: 'x', status: 'vervalt' }, { naam: 'oud', domein: 'x', status: 'open' }],
  };
  const found = {
    routes: [
      { methode: 'GET', pad: '/a', bestand: FILE },
      { methode: 'GET', pad: '/a', bestand: 'hub/backend/src/webshop/y.js' },
      { methode: 'GET', pad: '/api/platform/tenants', bestand: FILE },
    ],
    tabellen: ['quotes', 'shop_sync', 'nieuw_ding'],
  };
  const { inventaris, bijgekomen, verdwenen } = merge(existing, found);
  const statusOf = (pad, bestand) => inventaris.routes.find((route) => route.pad === pad && route.bestand === bestand).status;
  assert.equal(statusOf('/a', FILE), 'omgezet');
  assert.equal(inventaris.routes.find((route) => route.pad === '/a' && route.bestand === FILE).domein, 'verkoop');
  assert.equal(statusOf('/a', 'hub/backend/src/webshop/y.js'), 'open');
  assert.equal(statusOf('/api/platform/tenants', FILE), 'vervalt');
  assert.equal(inventaris.tabellen.find((table) => table.naam === 'quotes').status, 'vervalt');
  assert.equal(inventaris.tabellen.find((table) => table.naam === 'shop_sync').status, 'vervalt');
  assert.equal(inventaris.tabellen.find((table) => table.naam === 'nieuw_ding').status, 'open');
  assert.equal(bijgekomen.length, 4);
  assert.deepEqual(verdwenen, [`route GET /weg (${FILE})`, 'tabel oud']);
});

test('check en update op een tijdelijke map', () => {
  const root = mkdtempSync(join(tmpdir(), 'inventaris-'));
  const silence = (fn) => {
    const log = console.log, error = console.error;
    console.log = console.error = () => {};
    try { return fn(); } finally { console.log = log; console.error = error; }
  };
  try {
    mkdirSync(join(root, 'hub/backend/src/verkoop'), { recursive: true });
    mkdirSync(join(root, 'hub/backend/src/database'), { recursive: true });
    mkdirSync(join(root, 'docs/omzetting'), { recursive: true });
    writeFileSync(join(root, 'hub/backend/src/verkoop/x.js'), `app.get('/api/a', h);\n`);
    writeFileSync(join(root, 'hub/backend/src/database/pgschema.js'), 'CREATE TABLE quotes (id uuid);\n');

    assert.equal(silence(() => run(['--check'], root)), 1, 'zonder bestand wijkt het af');
    assert.equal(silence(() => run(['--update'], root)), 0);
    assert.equal(silence(() => run(['--check'], root)), 0);
    const text = readFileSync(join(root, 'docs/omzetting/inventaris.json'), 'utf8');
    assert.ok(text.endsWith('}\n'));
    assert.equal(JSON.parse(text).routes[0].status, 'open');

    writeFileSync(join(root, 'hub/backend/src/verkoop/y.js'), `router.post('/api/b', h);\n`);
    assert.equal(silence(() => run(['--check'], root)), 1, 'nieuwe route breekt de check');
    assert.equal(silence(() => run(['--update'], root)), 0);
    assert.equal(silence(() => run(['--check'], root)), 0);
  } finally {
    rmSync(root, { recursive: true, force: true });
  }
});

test('instellingen: elke sleutel van de oude app staat in de overnamelijst', async () => {
  const { checkSettings, mappedKeys, oldSettingKeys } = await import('./instellingen.mjs');
  assert.deepEqual(oldSettingKeys("const FIELDS = {\n  aiModel: { type: 'enum' },\n  // x\n  theme: { type: 'object',\n  },\n};\n"), ['aiModel', 'theme']);
  assert.deepEqual(mappedKeys("    public const array MAP = [\n        'aiModel' => ['status' => self::X, 'note' => ''],\n    ];\n"), ['aiModel']);
  const root = mkdtempSync(join(tmpdir(), 'instellingen-'));
  try {
    mkdirSync(join(root, 'hub/backend/src/platform'), { recursive: true });
    mkdirSync(join(root, 'backend/app/Domains/Settings/Legacy'), { recursive: true });
    writeFileSync(join(root, 'hub/backend/src/platform/settings.js'), "const FIELDS = {\n  aiModel: { type: 'enum' },\n  nieuw: { type: 'bool' },\n};\n");
    writeFileSync(join(root, 'backend/app/Domains/Settings/Legacy/LegacySettingsMap.php'), "    public const array MAP = [\n        'aiModel' => ['status' => 'x'],\n        'weg' => ['status' => 'x'],\n    ];\n");
    const problems = checkSettings(root);
    assert.equal(problems.length, 2);
    assert.match(problems[0], /"nieuw"/);
    assert.match(problems[1], /"weg"/);
  } finally {
    rmSync(root, { recursive: true, force: true });
  }
  // De echte repo klopt.
  assert.deepEqual(checkSettings(join(import.meta.dirname, '..', '..')), []);
});
