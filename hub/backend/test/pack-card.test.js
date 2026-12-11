// Verpakkingskeuze op de productkaart en productpagina (TAK-0010): prijs per stuk en voordeel, alleen zichtbare verpakkingen
// per klantgroep, en een verpakkingscode zo lang als een artikelcode.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { savingOf, noteOf } = require('../src/webshop/pack-price');
const { sanitizePackagings } = require('../src/artikelen/packagings');
const { createLogin, createClient, listen, postForm } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Maakt een bedrag op zoals de winkel (euroteken, komma).
 * @param {number} amount Het bedrag.
 * @returns {string} De tekst.
 */
const euro = (amount) => `€ ${amount.toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

test('prijs per stuk en voordeel volgens de voorbeelden van de melding', () => {
  const pressflow = savingOf({ unitPrice: 100.33, packPrice: 1143.74, factor: 12 });
  assert.deepStrictEqual([pressflow.perUnit, pressflow.percent, pressflow.perUnitSaving, pressflow.totalSaving, pressflow.advantage], [95.31, 5, 5.02, 60.22, true]);
  assert.deepStrictEqual(noteOf({ unitPrice: 100.33, packPrice: 1143.74, factor: 12 }, 'st', euro), { per: '€ 95,31 per stuk', benefit: '(−5% · € 5,02 p/st · € 60,22 totaal)' });
});

test('geen voordeel (0% of duurder of stuksprijs onbekend): alleen de prijs per stuk', () => {
  assert.strictEqual(noteOf({ unitPrice: 10, packPrice: 100, factor: 10 }, 'st', euro).benefit, '');
  assert.strictEqual(noteOf({ unitPrice: 10, packPrice: 120, factor: 10 }, 'st', euro).benefit, '');
  assert.strictEqual(noteOf({ unitPrice: 10, packPrice: 99.9, factor: 10 }, 'st', euro).benefit, '', 'minder dan een half procent telt als 0%');
  const unknown = noteOf({ unitPrice: null, packPrice: 50, factor: 10 }, 'st', euro);
  assert.deepStrictEqual(unknown, { per: '€ 5,00 per stuk', benefit: '' });
});

test('de code van een verpakking is zo lang als een artikelcode en mag punt en streepje bevatten', () => {
  const ok = sanitizePackagings([{ code: 'atn.pf230v13a-d12', name: 'Doos', factor: 12 }]);
  assert.strictEqual(ok.error, undefined);
  assert.strictEqual(ok.value[0].code, 'ATN.PF230V13A-D12');
  assert.strictEqual(sanitizePackagings([{ code: 'A'.repeat(40), name: 'Doos', factor: 12 }]).error, undefined);
  assert.strictEqual(sanitizePackagings([{ code: 'A'.repeat(41), name: 'Doos', factor: 12 }]).value[0].code.length, 40, 'te lang wordt afgekapt op 40');
  assert.strictEqual(sanitizePackagings([{ code: 'A@B', name: 'Doos', factor: 12 }]).field, 'code', 'een @ blijft verboden (scheiding in de winkelwagencode)');
});

/**
 * Winkel met een artikel met een doos (iedereen), een pallet (zakelijk), een inactieve doos en een groothandelsverpakking.
 * @returns {Promise<{ base: string, admin: object }>} Adres en beheerder.
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ secret: SECRET, db }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  await admin.put('/app/api/admin/settings', { storefront: true, shopOrdering: true });
  const item = (await admin.post('/app/api/stock/items', { code: 'ATN.PF230V13A', name: 'Pressflow', unit: 'st', onHand: 500, salePrice: 10, businessPrice: 9, vatRate: 21 })).body;
  db.prepare('UPDATE stock_items SET shop_sync = 1 WHERE tenant_id = ?').run(main);
  const saved = await admin.put(`/app/api/stock/items/${item.id}/packagings`, { packagings: [
    { code: 'ATN.PF230V13A-D12', name: 'Doos', factor: 10, salePrice: 80, audience: 'iedereen' },
    { code: 'PAL', name: 'Pallet', factor: 100, businessPrice: 700, audience: 'zakelijk' },
    { code: 'GROOT', name: 'Grootverpakking', factor: 200, salePrice: 1000, audience: 'groothandel' },
    { code: 'UIT', name: 'Uitgezet', factor: 5, salePrice: 45, audience: 'iedereen', active: false },
  ] });
  assert.strictEqual(saved.status, 200, JSON.stringify(saved.body));
  return { base, admin };
}

test('zoeklijst: kaart met keuzelijst Verpakking, alleen actieve en zichtbare verpakkingen, totaalprijs en voordeel', async () => {
  const { base } = await setup();
  const anonymous = createClient(base);
  const html = (await anonymous.get('/zoeken/?q=Pressflow')).text;
  assert.match(html, /data-pack-row/);
  assert.match(html, /<label>Verpakking<select name="p" data-pack-select>/);
  assert.match(html, /Doos \(10 st\) – € 96,80/, 'totaalprijs incl. btw voor een particulier');
  assert.match(html, /data-per="€ 9,68 per stuk"/);
  assert.match(html, /data-benefit="\(−20% · € 2,42 p\/st · € 24,20 totaal\)"/);
  assert.match(html, /data-code="ATN\.PF230V13A@ATN\.PF230V13A-D12"/, 'winkelwagencode = artikel@verpakking');
  assert.doesNotMatch(html, /Pallet/, 'zakelijk');
  assert.doesNotMatch(html, /Grootverpakking/, 'groothandel');
  assert.doesNotMatch(html, /Uitgezet/, 'inactief');
  assert.match(html, /storefront-sub-items|subartikelen\.js/, 'het script voor de keuzelijst is geladen');
});

test('productpagina: na het kiezen staat de prijs per stuk met voordeel onder de hoofdprijs; "Per st" heeft geen extra regel', async () => {
  const { base } = await setup();
  const anonymous = createClient(base);
  const link = /href="((?:\.\.\/)*product\/[^"/]+\/)"/.exec((await anonymous.get('/zoeken/?q=Pressflow')).text)[1].replace(/^(\.\.\/)+/, '');
  const chosen = (await anonymous.get(`/${link}?p=ATN.PF230V13A-D12`)).text;
  assert.match(chosen, /<p class="pack-note">€ 9,68 per stuk <span class="pack-benefit">\(−20% · € 2,42 p\/st · € 24,20 totaal\)<\/span><\/p>/);
  assert.doesNotMatch((await anonymous.get(`/${link}`)).text, /class="pack-note"/);
});

test('zakelijke klant ziet de pallet met de prijs van de zakelijke prijslijst (excl. btw) en berekend voordeel', async () => {
  const { base, admin } = await setup();
  const client = createClient(base);
  await postForm(base, client, '/registreren/', { displayName: 'Klant Zakelijk', email: 'zakelijk@voorbeeld.nl', password: PW, password2: PW, website: '' });
  const user = (await admin.get('/app/api/admin/users')).body.items.find((candidate) => candidate.email === 'zakelijk@voorbeeld.nl');
  await admin.patch(`/app/api/admin/users/${user.id}`, { customerGroup: 'zakelijk', companyName: 'Bouwbedrijf Vos BV', kvkNumber: '12345678', vatNumber: 'NL123456789B01' });
  const html = (await client.get('/zoeken/?q=Pressflow')).text;
  assert.match(html, /Pallet \(100 st\) – € 700,00/);
  assert.match(html, /data-per="€ 7,00 per stuk"/);
  assert.match(html, /data-benefit="\(−22% · € 2,00 p\/st · € 200,00 totaal\)"/, 'zakelijke stuksprijs € 9,00: 100 x 9 - 700');
  assert.doesNotMatch(html, /Grootverpakking/, 'groothandel alleen voor groothandelsklanten');
});
