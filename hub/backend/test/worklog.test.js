// Werkregistratie: uren en materiaalverbruik op een werkorder (worklog.js).
const test = require('node:test');
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createWorkLogStore, Core } = require('../src/uitvoering/worklog');
const { listen, createLogin } = require('./helpers/http-client');

const SECRET = 'w'.repeat(64);
const PW = 'Tuin-Plan-2026!';
/**
 * Datum van vandaag in Nederland.
 * @returns {string} JJJJ-MM-DD.
 */
const today = () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' });
/**
 * Telt dagen op bij een datum.
 * @param {string} iso Datum als JJJJ-MM-DD.
 * @param {number} days Aantal dagen (negatief = terug).
 * @returns {string} De nieuwe datum als JJJJ-MM-DD.
 */
const addDays = (iso, days) => new Date(Date.parse(`${iso}T12:00:00Z`) + days * 86400000).toISOString().slice(0, 10);

test('kern: uren uit begin/eind/pauze of direct, materiaal met retour, totalen tegenover de planning', () => {
  assert.strictEqual(Core.minutesBetween('07:30', '16:00', 30), 480);
  assert.strictEqual(Core.minutesBetween('22:00', '02:00'), 240, 'over middernacht');
  assert.strictEqual(Core.hoursText(485), '8:05');
  const cleaned = Core.cleanHours({ workDate: '2026-05-01', startTime: '08:00', endTime: '12:15', breakMinutes: 15, kind: 'onzin' });
  assert.deepStrictEqual([cleaned.entry.minutes, cleaned.entry.kind], [240, 'werk']);
  const fromHours = Core.cleanHours({ workDate: '2026-05-01', hours: '1,5', kind: 'reistijd', startTime: '08:00' });
  assert.deepStrictEqual([fromHours.entry.minutes, fromHours.entry.startTime, fromHours.entry.endTime], [90, '', ''], 'zonder eindtijd tellen de uren');
  assert.ok(Core.cleanHours({ workDate: '2026-05-01' }).error);
  assert.ok(Core.cleanHours({ workDate: '2026-13-01', hours: 1 }).error);
  assert.ok(Core.cleanHours({ workDate: '2026-05-01', hours: 25 }).error);
  assert.strictEqual(Core.cleanMaterial({ usedOn: '2026-05-01', description: 'Sproeier', qty: '-2,5' }).entry.qty, -2.5);
  assert.ok(Core.cleanMaterial({ usedOn: '2026-05-01', description: 'Sproeier', qty: 0 }).error);
  assert.ok(Core.cleanMaterial({ usedOn: '2026-05-01', qty: 1 }).error);

  const data = { steps: [{ hours: 4 }, { hours: 2.5 }], materials: [{ code: 'SPR', description: 'Sproeier', unit: 'st', qty: 4 }, { code: '', description: 'Tape', unit: 'rol', qty: 1 }] };
  const totals = Core.totals(data, [
    { minutes: 240, kind: 'werk', user: { displayName: 'Kees' } }, { minutes: 30, kind: 'reistijd', user: { displayName: 'Kees' } },
    { minutes: 120, kind: 'werk', user: { displayName: 'Piet' } },
  ], [
    { code: 'spr', description: 'Sproeier', qty: 5 }, { code: 'SPR', description: 'Sproeier', qty: -1 },
    { code: '', description: ' tape', qty: 1 }, { code: 'KOP', description: 'Koppeling', unit: 'st', qty: 2 },
  ]);
  assert.deepStrictEqual([totals.hours, totals.plannedHours, totals.byKind.werk, totals.byUser.Kees], [6.5, 6.5, 360, 270]);
  assert.deepStrictEqual(totals.materials.map((material) => [material.description, material.planned, material.used, material.diff, material.extra]),
    [['Sproeier', 4, 4, 0, false], ['Tape', 1, 1, 0, false], ['Koppeling', 0, 2, 2, true]]);
  assert.strictEqual(totals.extraMaterials, 1);
});

/**
 * Hoofdtenant met beheerder, installateurs, planner en klant, een andere organisatie, plus een testserver.
 * @returns {Promise<object>} db, server en as (inloggen).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const tid = store.ensureTenant().id;
  const other = store.createTenant({ slug: 'ander', name: 'Ander BV' }).tenant;
  /**
   * Maakt een account zonder verplichte wachtwoordwijziging.
   * @param {string} tenantId Tenant van het account.
   * @param {string} username Gebruikersnaam (weergavenaam = met hoofdletter).
   * @param {string} role Rol.
   * @returns {Promise<object>} Het resultaat van createAccount.
   */
  const createUser = (tenantId, username, role) => store.createAccount(tenantId, { username, displayName: username[0].toUpperCase() + username.slice(1), role, password: PW, mustChangePassword: false });
  await createUser(tid, 'baas', 'beheerder');
  await createUser(tid, 'kees', 'installateur');
  await createUser(tid, 'piet', 'installateur');
  await createUser(tid, 'pim', 'planner');
  await createUser(tid, 'klaas', 'klant');
  await createUser(other.id, 'vreemd', 'beheerder');
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1', AUTO_WORK_ORDER: '0' }, secret: SECRET, db }));
  const as = createLogin(base, { password: PW });
  return { db, server, as };
}

const lines = [{ id: 'a', section: 'materiaal', code: 'SPR-1', description: 'Sproeier', qty: 4, unit: 'st', price: 10 },
  { id: 'b', section: 'arbeid', description: 'Sproeiers plaatsen', qty: 3, unit: 'uur', price: 50 }];

test('API: uren en materiaal boeken, eigen regels, collega alleen met planning, afgerond = vast, andere tenant 404', async () => {
  const { db, server, as } = await setup();
  try {
    const kees = await as('kees'), piet = await as('piet'), pim = await as('pim'), baas = await as('baas'), klaas = await as('klaas');
    const vreemd = await as('vreemd', 'ander');
    // Installateurs zonder het recht planning (monteurs): alleen eigen regels.
    const noPlanning = ['plannen', 'plannen.alle', 'plannen.goedkeuren', 'offertes', 'offertes.alle', 'werkorders', 'uitvoerder'];
    assert.strictEqual((await baas.patch('/app/api/admin/roles/installateur', { rights: noPlanning })).status, 200);
    const pietId = (await piet.get('/app/api/me')).body.user.id;
    const quote = (await kees.post('/app/api/quotes', { data: { title: 'Aanleg', customer: { name: 'Fam. Klaassen' }, lines } })).body;
    await kees.put(`/app/api/quotes/${quote.id}`, { status: 'akkoord' });
    const wo = (await kees.post('/app/api/workorders', { quoteId: quote.id })).body;
    const url = `/app/api/workorders/${wo.id}`;
    const workDate = today();

    // Rechten.
    assert.strictEqual((await klaas.get(`${url}/worklog`)).status, 403, 'klant');
    assert.strictEqual((await klaas.post(`${url}/hours`, { workDate, hours: 1 })).status, 403);
    assert.strictEqual((await vreemd.get(`${url}/worklog`)).status, 404, 'andere organisatie');
    assert.strictEqual((await vreemd.post(`${url}/hours`, { workDate, hours: 1 })).status, 404);
    assert.strictEqual((await kees.post('/app/api/workorders/bestaat-niet/hours', { workDate, hours: 1 })).status, 404);

    // Uren boeken (eigen), met clientId: opnieuw versturen telt één keer.
    const clientId = '0b8f8c1e-7a1d-4a7e-9d3a-1c2b3d4e5f60';
    const h1 = await kees.post(`${url}/hours`, { workDate, startTime: '07:30', endTime: '16:00', breakMinutes: 30, kind: 'werk', note: 'Leidingen', clientId });
    assert.strictEqual(h1.status, 201);
    assert.deepStrictEqual([h1.body.minutes, h1.body.user.displayName, h1.body.clientId], [480, 'Kees', clientId]);
    const again = await kees.post(`${url}/hours`, { workDate, hours: 9, clientId });
    assert.deepStrictEqual([again.status, again.body.id, again.body.minutes], [200, h1.body.id, 480]);
    assert.strictEqual((await kees.post(`${url}/hours`, { workDate: addDays(workDate, 5), hours: 1 })).status, 400, 'toekomst');
    assert.strictEqual((await kees.post(`${url}/hours`, { workDate })).status, 400, 'geen uren');
    const travel = (await kees.post(`${url}/hours`, { workDate, hours: '0,5', kind: 'reistijd' })).body;
    assert.strictEqual(travel.minutes, 30);

    // Voor een collega boeken: installateur niet, planner wel.
    assert.strictEqual((await kees.post(`${url}/hours`, { workDate, hours: 2, userId: pietId })).status, 403);
    const forPiet = await pim.post(`${url}/hours`, { workDate, hours: 2, userId: pietId });
    assert.deepStrictEqual([forPiet.status, forPiet.body.user.displayName], [201, 'Piet']);
    assert.strictEqual((await pim.post(`${url}/hours`, { workDate, hours: 2, userId: 'onbekend' })).status, 400);

    // Wijzigen en verwijderen: alleen eigen regels (planner alles).
    assert.strictEqual((await piet.put(`${url}/hours/${h1.body.id}`, { hours: 1 })).status, 403);
    const ch = await kees.put(`${url}/hours/${h1.body.id}`, { startTime: '', endTime: '', hours: 7.5 });
    assert.deepStrictEqual([ch.status, ch.body.minutes, ch.body.note], [200, 450, 'Leidingen']);
    assert.strictEqual((await piet.del(`${url}/hours/${travel.id}`)).status, 403);
    assert.strictEqual((await kees.put(`/app/api/workorders/bestaat-niet/hours/${h1.body.id}`, { hours: 1 })).status, 404);

    // Materiaal: verbruik en retour, extra artikel.
    const m1 = await kees.post(`${url}/materials`, { usedOn: workDate, code: 'SPR-1', description: 'Sproeier', unit: 'st', qty: 5, materialId: wo.data.materials[0].id });
    assert.strictEqual(m1.status, 201);
    assert.strictEqual(m1.body.stockMovementId, null);
    assert.strictEqual((await kees.post(`${url}/materials`, { usedOn: workDate, code: 'SPR-1', description: 'Sproeier', unit: 'st', qty: -1 })).status, 201);
    assert.strictEqual((await kees.post(`${url}/materials`, { usedOn: workDate, description: 'Koppelstuk', unit: 'st', qty: 2 })).status, 201);
    assert.strictEqual((await kees.post(`${url}/materials`, { usedOn: workDate, description: 'Niets', qty: 0 })).status, 400);
    assert.strictEqual((await vreemd.post(`${url}/materials`, { usedOn: workDate, description: 'X', qty: 1 })).status, 404);

    const log = (await kees.get(`${url}/worklog`)).body;
    assert.strictEqual(log.hours.length, 3);
    assert.strictEqual(log.materials.length, 3);
    assert.strictEqual(log.canManage, false);
    const tot = Core.totals(wo.data, log.hours, log.materials);
    assert.strictEqual(tot.minutes, 450 + 30 + 120);
    assert.deepStrictEqual(tot.materials.find((material) => material.code === 'SPR-1').used, 4);
    assert.ok((await pim.get(`${url}/worklog`)).body.canManage);

    // Overzicht toont de geboekte uren.
    const listed = (await kees.get('/app/api/workorders')).body.items.find((workOrder) => workOrder.id === wo.id);
    assert.deepStrictEqual(listed.logged, { minutes: 600, materials: 3 });

    // Urenstaat over een periode: eigen uren, planner ziet iedereen.
    const mine = (await kees.get(`/app/api/worklog?from=${workDate}&to=${workDate}`)).body;
    assert.deepStrictEqual(mine.hours.map((entry) => entry.user.displayName), ['Kees', 'Kees']);
    assert.strictEqual(mine.hours[0].workOrder.number, wo.number);
    assert.strictEqual((await kees.get(`/app/api/worklog?from=${workDate}&to=${workDate}&user=${pietId}`)).status, 403);
    assert.strictEqual((await pim.get(`/app/api/worklog?from=${workDate}&to=${workDate}`)).body.hours.length, 3);
    assert.strictEqual((await pim.get(`/app/api/worklog?from=${workDate}&to=${workDate}&user=${pietId}`)).body.hours.length, 1);
    assert.strictEqual((await kees.get('/app/api/worklog?from=2026-01-01&to=2028-01-01')).status, 400);
    assert.strictEqual((await vreemd.get(`/app/api/worklog?from=${workDate}&to=${workDate}`)).body.hours.length, 0, 'andere organisatie ziet niets');

    // Afgerond: installateur kan niet meer boeken, planner wel.
    await kees.put(url, { status: 'gereed' });
    assert.strictEqual((await kees.post(`${url}/hours`, { workDate, hours: 1 })).status, 409);
    assert.strictEqual((await kees.del(`${url}/materials/${m1.body.id}`)).status, 409);
    assert.ok((await kees.get(`${url}/worklog`)).body.locked);
    assert.strictEqual((await pim.put(`${url}/materials/${m1.body.id}`, { qty: 6 })).body.qty, 6);
    assert.strictEqual((await baas.del(`${url}/hours/${travel.id}`)).status, 200);

    const audit = db.prepare("SELECT action FROM audit WHERE action IN ('uren_geboekt', 'materiaal_geboekt', 'uren_verwijderd')").all().map((row) => row.action);
    assert.strictEqual(audit.filter((action) => action === 'uren_geboekt').length, 3, 'dubbel verstuurde regel niet opnieuw');
    assert.ok(audit.includes('materiaal_geboekt') && audit.includes('uren_verwijderd'));

    // Verwijderen met uren, materiaal en status Gereed (FU-14): installateur 403, planner alleen met het werkordernummer, andere organisatie 404.
    assert.strictEqual((await kees.del(url)).status, 403);
    const unconfirmed = await pim.del(url);
    assert.strictEqual(unconfirmed.status, 409);
    assert.strictEqual(unconfirmed.body.error, 'confirm_required');
    assert.strictEqual((await pim.del(`${url}?confirm=WO-FOUT`)).status, 409);
    assert.strictEqual((await vreemd.del(url)).status, 404);
    assert.strictEqual((await pim.del(`${url}?confirm=${encodeURIComponent(unconfirmed.body.number)}`)).status, 200);
    assert.strictEqual((await pim.get(url)).status, 404);

    // Prullenbak: alleen planner of beheerder ziet en herstelt; andere organisatie 404.
    assert.strictEqual((await kees.get('/app/api/workorders-deleted')).status, 403);
    const trash = (await pim.get('/app/api/workorders-deleted')).body.items;
    assert.deepStrictEqual(trash.map((item) => item.id), [wo.id]);
    assert.strictEqual((await kees.post(`${url}/restore`, {})).status, 403);
    assert.strictEqual((await vreemd.post(`${url}/restore`, {})).status, 404);
    const restored = await pim.post(`${url}/restore`, {}); assert.deepStrictEqual([restored.status, restored.body.error], [200, undefined]);
    assert.strictEqual((await pim.get(url)).status, 200, 'hersteld');
    assert.deepStrictEqual((await pim.get('/app/api/workorders-deleted')).body.items, []);
    assert.strictEqual((await pim.post(`${url}/restore`, {})).status, 404, 'niet verwijderd = niets te herstellen');
    assert.strictEqual((await pim.del(`${url}?confirm=${encodeURIComponent(unconfirmed.body.number)}`)).status, 200);

    // Definitief wissen van de werkorder neemt de registratie mee.
    assert.strictEqual((await baas.del(`/app/api/admin/workorders/${wo.id}`)).status, 200);
    assert.strictEqual(db.prepare('SELECT COUNT(*) AS n FROM work_order_hours').get().n, 0);
    assert.strictEqual(db.prepare('SELECT COUNT(*) AS n FROM work_order_materials').get().n, 0);
  } finally {
    server.close();
  }
});

/** Vaste uuid's van de gebruiker en de werkorder in de voorraadkoppeling. */
const USER_ID = '00000000-0000-4000-8000-0000000000a1';
const WORK_ORDER_ID = '00000000-0000-4000-8000-0000000000a2';

test('voorraadkoppeling: hook bij boeken, wijzigen en verwijderen; afboeking in stock_movement_id', () => {
  const db = openDb();
  const store = createStore(db);
  const tid = store.ensureTenant().id;
  const ts = new Date().toISOString();
  db.prepare("INSERT INTO users (id, tenant_id, username, display_name, role, kind, password_hash, created_at) VALUES (?, ?, 'kees', 'Kees', 'installateur', 'account', '', ?)").run(USER_ID, tid, ts);
  db.prepare(`INSERT INTO work_orders (id, tenant_id, owner_id, number, status, title, customer, address, data, created_at, updated_at)
    VALUES (?, ?, ?, 'WO-2026-0001', 'bezig', 'Klus', 'Klant', '', '{}', ?, ?)`).run(WORK_ORDER_ID, tid, USER_ID, ts, ts);
  const calls = [];
  const movementIds = ['00000000-0000-4000-8000-0000000000b1', '00000000-0000-4000-8000-0000000000b2'];
  const log = createWorkLogStore(db);
  log.hook((tenantId, row, user) => { calls.push([row.code, row.qty, row.deleted, user.id]); return row.deleted ? null : movementIds[calls.length - 1]; });
  const who = { actor: { id: USER_ID }, forUser: { id: USER_ID, displayName: 'Kees' } };
  const out = log.addMaterial(tid, WORK_ORDER_ID, { usedOn: '2026-05-01', code: 'SPR-1', description: 'Sproeier', qty: 3 }, who);
  assert.strictEqual(out.entry.stockMovementId, movementIds[0]);
  assert.strictEqual(log.updateMaterial(tid, out.entry.id, { qty: 2 }, who).entry.stockMovementId, movementIds[1]);
  assert.deepStrictEqual(log.usedByCode(tid, WORK_ORDER_ID), { 'SPR-1': 2 });
  assert.ok(log.removeMaterial(tid, out.entry.id, { id: USER_ID }));
  assert.deepStrictEqual(calls, [['SPR-1', 3, false, USER_ID], ['SPR-1', 2, false, USER_ID], ['SPR-1', 2, true, USER_ID]]);
});
