// Accounts in de webshop: registreren en inloggen vanuit winkel/ gebruiken
// dezelfde accounts (rol klant) als de planner, met dezelfde sessie.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { createLogin, createClient, listen, storeCookies } = require('./helpers/http-client');

const SECRET = 'e'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Hoofdtenant met beheerder en de webshop aan.
 * @returns {Promise<object>} base (adres), db, store, main (tenant-id) en admin (ingelogd).
 */
async function setup() {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db, loginDelayMs: 0 }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true })).status, 200);
  return { base, db, store, main, admin };
}

/**
 * Verstuurt een formulier zoals een browser (urlencoded) met de cookies van een client.
 * @param {string} base Adres van de testserver.
 * @param {object} client De client (cookiepot).
 * @param {string} urlPath Pad van het formulier.
 * @param {object} fields De velden.
 * @param {object} [headers] Extra koppen.
 * @returns {Promise<{ status: number, location: string, text: string }>} Het antwoord.
 */
async function postForm(base, client, urlPath, fields, headers = {}) {
  const cookie = [...client.jar].map(([name, value]) => `${name}=${value}`).join('; ');
  const response = await fetch(base + urlPath, { method: 'POST', redirect: 'manual', body: new URLSearchParams(fields),
    headers: { 'content-type': 'application/x-www-form-urlencoded', ...(cookie ? { cookie } : {}), ...headers } });
  storeCookies(client.jar, response.headers.getSetCookie());
  return { status: response.status, location: response.headers.get('location') || '', text: await response.text() };
}

test('registreren in de shop maakt een klantaccount en logt in', async () => {
  const { base, store, main, admin } = await setup();
  const visitor = createClient(base);
  const page = await visitor.get('/registreren/');
  assert.strictEqual(page.status, 200);
  assert.ok(!/<script(?![^>]*src=)/i.test(page.text), 'geen inline script (alleen bestanden van de shop zelf)');
  const done = await postForm(base, visitor, '/registreren/', { displayName: 'Piet Tuin', email: 'Piet@Voorbeeld.nl', password: PW, password2: PW, website: '' });
  assert.strictEqual(done.status, 303);
  const me = await visitor.get('/app/api/me');
  assert.strictEqual(me.body.user.role, 'klant');
  assert.strictEqual(me.body.user.tenantId, main);
  assert.strictEqual(store.accountIdsByEmail(main, 'piet@voorbeeld.nl').length, 1);
  const account = await visitor.get('/account/');
  assert.match(account.text, /Piet Tuin/);
  // A customer has no access to the app (Melding: TAK-0170): no buttons to the planner, portal or profile there.
  assert.doesNotMatch(account.text, /href="\.\.\/app\/(beregening|portaal|profiel)\/"/, 'geen knoppen naar de app voor een klant');
  const users = (await admin.get('/app/api/admin/users')).body;
  assert.ok(JSON.stringify(users).includes('piet'));
});

test('registreren: dubbel e-mailadres, zwak of ongelijk wachtwoord, valstrik en andere site', async () => {
  const { base, store, main } = await setup();
  const fields = { displayName: 'Anna', email: 'anna@voorbeeld.nl', password: PW, password2: PW, website: '' };
  assert.strictEqual((await postForm(base, createClient(base), '/registreren/', fields)).status, 303);
  const twice = await postForm(base, createClient(base), '/registreren/', fields);
  assert.strictEqual(twice.status, 400);
  assert.match(twice.text, /al een account met dit e-mailadres/);
  assert.strictEqual((await postForm(base, createClient(base), '/registreren/', { ...fields, email: 'b@voorbeeld.nl', password: 'kort', password2: 'kort' })).status, 400);
  const different = await postForm(base, createClient(base), '/registreren/', { ...fields, email: 'c@voorbeeld.nl', password2: 'anders' });
  assert.match(different.text, /niet gelijk/);
  const trap = await postForm(base, createClient(base), '/registreren/', { ...fields, email: 'bot@voorbeeld.nl', website: 'http://spam' });
  assert.strictEqual(trap.status, 303);
  assert.strictEqual(store.accountIdsByEmail(main, 'bot@voorbeeld.nl').length, 0);
  const foreign = await postForm(base, createClient(base), '/registreren/', { ...fields, email: 'd@voorbeeld.nl' }, { 'sec-fetch-site': 'cross-site' });
  assert.strictEqual(foreign.status, 403);
  assert.strictEqual(store.accountIdsByEmail(main, 'd@voorbeeld.nl').length, 0);
});

test('inloggen in de shop: e-mailadres of gebruikersnaam, bestaand planneraccount, uitloggen', async () => {
  const { base, store, main } = await setup();
  await store.createAccount(main, { username: 'jan.klant', displayName: 'Jan', role: 'klant', password: PW });
  const viaName = createClient(base);
  assert.strictEqual((await postForm(base, viaName, '/inloggen/', { login: 'jan.klant', password: PW })).location, '../account/');
  assert.strictEqual((await viaName.get('/app/api/me')).body.user.username, 'jan.klant');
  const noFollow = createClient(base, { jar: viaName.jar, followRedirects: false });
  const loginPage = await noFollow.get('/inloggen/');
  assert.strictEqual(loginPage.status, 302);
  assert.strictEqual(loginPage.location, '../account/');
  assert.strictEqual((await viaName.get('/account/')).headers.get('cache-control'), 'no-store');
  await postForm(base, viaName, '/uitloggen/', {});
  assert.strictEqual((await viaName.get('/account/')).status, 200, 'redirect gevolgd naar inlogpagina');
  assert.strictEqual((await viaName.get('/app/api/me')).body.user, null);

  const registered = createClient(base);
  await postForm(base, registered, '/registreren/', { displayName: 'Els', email: 'els@voorbeeld.nl', password: PW, password2: PW, website: '' });
  const viaEmail = createClient(base);
  assert.strictEqual((await postForm(base, viaEmail, '/inloggen/', { login: 'ELS@voorbeeld.nl', password: PW })).status, 303);
  assert.strictEqual((await viaEmail.get('/app/api/me')).body.user.role, 'klant');
});

test('e-mailadres van een ander account is niet te kiezen in het profiel; volgende blijft na een fout', async () => {
  const { base, store, main } = await setup();
  await store.createAccount(main, { username: 'eerste', displayName: 'Eerste', role: 'klant', password: PW });
  const first = await store.accountIdsByEmail(main, 'x@y.nl');
  assert.strictEqual(first.length, 0);
  await postForm(base, createClient(base), '/registreren/', { displayName: 'Een', email: 'een@voorbeeld.nl', password: PW, password2: PW, website: '' });
  const other = createClient(base);
  await postForm(base, other, '/registreren/', { displayName: 'Twee', email: 'twee@voorbeeld.nl', password: PW, password2: PW, website: '' });
  const clash = await other.put('/app/api/account/profile', { email: 'een@voorbeeld.nl', currentPassword: PW });
  assert.strictEqual(clash.status, 400);
  assert.strictEqual(clash.body.field, 'email');
  const failed = await postForm(base, createClient(base), '/inloggen/', { login: 'nobody', password: 'x', volgende: 'planner' });
  assert.match(failed.text, /name="volgende" value="planner"/);
});

test('gelijktijdige registraties met hetzelfde e-mailadres: één account', async () => {
  const { store, main } = await setup();
  const input = { displayName: 'Dubbel', email: 'dubbel@voorbeeld.nl', password: PW };
  const results = await Promise.all([store.createShopCustomer(main, input), store.createShopCustomer(main, input)]);
  assert.strictEqual(results.filter((result) => result.user).length, 1);
  assert.strictEqual(store.accountIdsByEmail(main, 'dubbel@voorbeeld.nl').length, 1);
});

test('profiel: ongewijzigd (gedeeld) e-mailadres blokkeert een andere wijziging niet', async () => {
  const { base, db, main } = await setup();
  const client = createClient(base);
  await postForm(base, client, '/registreren/', { displayName: 'Deel', email: 'deel@voorbeeld.nl', password: PW, password2: PW, website: '' });
  // Bestaande gegevens (bijv. uit de oude webshop) kunnen hetzelfde adres delen.
  db.prepare("INSERT INTO users (id, tenant_id, username, display_name, role, kind, password_hash, disabled, platform_admin, must_change_password, created_at, email) VALUES ('00000000-0000-4000-8000-0000000000c1', ?, 'dubbel1', 'Dubbel', 'klant', 'account', 'x', 0, 0, 0, '2026-01-01', 'deel@voorbeeld.nl')").run(main);
  const saved = await client.put('/app/api/account/profile', { email: 'Deel@Voorbeeld.nl ', phone: '0612345678', currentPassword: PW });
  assert.strictEqual(saved.status, 200);
  assert.strictEqual(saved.body.user.phone, '0612345678');
});

test('inloggen in de shop: fout wachtwoord en blokkering', async () => {
  const { base, store, main } = await setup();
  await store.createAccount(main, { username: 'kees', displayName: 'Kees', role: 'klant', password: PW });
  const visitor = createClient(base);
  const wrong = await postForm(base, visitor, '/inloggen/', { login: 'kees', password: 'fout-wachtwoord-123' });
  assert.strictEqual(wrong.status, 401);
  assert.match(wrong.text, /Onjuist/);
  assert.strictEqual((await visitor.get('/app/api/me')).body.user, null);
  for (let attempt = 0; attempt < 10; attempt += 1) await postForm(base, createClient(base), '/inloggen/', { login: 'kees', password: 'fout-wachtwoord-123' });
  assert.strictEqual((await postForm(base, createClient(base), '/inloggen/', { login: 'kees', password: PW })).status, 429);
});

test('shop-accounts: uit als de webshop uit staat en alleen GET op de overige paden', async () => {
  const { base, admin } = await setup();
  await admin.put('/app/api/admin/settings', { storefront: false });
  assert.strictEqual((await postForm(base, createClient(base), '/registreren/', { displayName: 'X', email: 'x@y.nl', password: PW, password2: PW })).status, 404);
  await admin.put('/app/api/admin/settings', { storefront: true });
  assert.strictEqual((await postForm(base, createClient(base), '/zoeken/', {})).status, 405);
});

test('kopje Planner: aanmelden met drie velden, doorsturen naar de planner, uit te zetten in Beheer', async () => {
  const { base, store, main, admin } = await setup();
  const visitor = createClient(base);
  const home = await visitor.get('/');
  assert.match(home.text, /href="planner\/">Planner</, 'kopje in de navigatie');
  const page = await visitor.get('/planner/');
  assert.strictEqual(page.status, 200);
  assert.ok(!/password2/.test(page.text), 'geen herhaalveld');
  const done = await postForm(base, visitor, '/planner/', { displayName: 'Lotte', email: 'lotte@voorbeeld.nl', password: PW, website: '' });
  assert.strictEqual(done.location, '../app/beregening/');
  assert.strictEqual((await visitor.get('/app/api/me')).body.user.role, 'klant');
  assert.strictEqual(store.accountIdsByEmail(main, 'lotte@voorbeeld.nl').length, 1);
  assert.strictEqual((await visitor.request('GET', '/planner/')).status, 200, 'ingelogd: doorverwezen naar de planner');
  const login = createClient(base);
  assert.strictEqual((await postForm(base, login, '/inloggen/', { login: 'lotte@voorbeeld.nl', password: PW, volgende: 'planner' })).location, '../app/beregening/');

  assert.strictEqual((await admin.put('/app/api/admin/settings', { shopPlanner: false })).status, 200);
  assert.ok(!/planner\/"/.test((await createClient(base).get('/')).text), 'kopje verborgen');
  assert.strictEqual((await createClient(base).get('/planner/')).status, 404);
  assert.strictEqual((await postForm(base, createClient(base), '/planner/', { displayName: 'Z', email: 'z@voorbeeld.nl', password: PW })).status, 404);
  assert.strictEqual(store.accountIdsByEmail(main, 'z@voorbeeld.nl').length, 0);
});

test('tijdelijk wachtwoord: de shop stuurt door naar het wachtwoordscherm, uitloggen blijft werken', async () => {
  const { base, store, main } = await setup();
  await store.createAccount(main, { username: 'tijdelijk', displayName: 'Tijdelijk', role: 'klant', password: PW }, { mustChangePassword: true });
  const client = createClient(base, { followRedirects: false });
  assert.strictEqual((await postForm(base, client, '/inloggen/', { login: 'tijdelijk', password: PW })).location, '../app/wachtwoord');
  assert.deepStrictEqual([(await client.get('/')).status, (await client.get('/')).location], [302, 'app/wachtwoord']);
  assert.strictEqual((await client.get('/account/')).location, '../app/wachtwoord');
  assert.strictEqual((await postForm(base, client, '/winkelwagen/planner', { 'q:X': '1' })).location, '../app/wachtwoord');
  // Bestanden van de shop en uitloggen blijven bereikbaar.
  assert.strictEqual((await client.get('/assets/winkel.css')).status, 200);
  assert.strictEqual((await postForm(base, client, '/uitloggen/', {})).location, '../');
  assert.strictEqual((await client.get('/')).status, 200);
});

test('wachtwoord vergeten, herstellen en e-mailadres bevestigen (A-02)', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const sent = [];
  /**
   * Nep-mailserver die de berichten bewaart.
   * @returns {{ configured: Function, send: Function }} De mailfuncties.
   */
  const mailerFor = () => ({ configured: () => true, send: async (message) => { sent.push(message); } });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db, mailerFor, loginDelayMs: 0 }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopPayment: { online: false, publicUrl: `${base}/` } })).status, 200);
  /**
   * Haalt het token uit de laatste mail met dit onderwerp.
   * @param {string} subject Het onderwerp.
   * @returns {string} Het token uit de link (#t=…).
   */
  const tokenFrom = (subject) => {
    const message = [...sent].reverse().find((item) => item.subject === subject);
    assert.ok(message, `geen mail "${subject}"`);
    return /#t=([A-Za-z0-9_-]+)/.exec(message.text)[1];
  };
  const visitor = createClient(base);
  assert.strictEqual((await postForm(base, visitor, '/registreren/', { displayName: 'Els', email: 'els@voorbeeld.nl', password: PW, password2: PW, website: '' })).status, 303);
  await new Promise((resolve) => setTimeout(resolve, 50));
  assert.match((await visitor.get('/account/')).text, /nog niet bevestigd/);
  // Bevestigen met de link: daarna bevestigd; de link werkt maar één keer.
  const verifyToken = tokenFrom('Bevestig je e-mailadres');
  assert.match((await postForm(base, visitor, '/e-mail-bevestigen/', { token: verifyToken })).text, /is bevestigd/);
  assert.strictEqual((await postForm(base, visitor, '/e-mail-bevestigen/', { token: verifyToken })).status, 400);
  assert.match((await visitor.get('/account/')).text, /e-mailadres is bevestigd/);

  // Wachtwoord vergeten: hetzelfde antwoord voor een onbekend adres, geen mail.
  const before = sent.length;
  const unknown = await postForm(base, createClient(base), '/wachtwoord-vergeten/', { email: 'niemand@voorbeeld.nl' });
  assert.strictEqual(unknown.status, 200);
  assert.match(unknown.text, /Als er een account met dit e-mailadres is/);
  assert.strictEqual(sent.length, before);
  const asked = await postForm(base, createClient(base), '/wachtwoord-vergeten/', { email: 'ELS@voorbeeld.nl' });
  assert.match(asked.text, /Als er een account met dit e-mailadres is/);
  const resetToken = tokenFrom('Nieuw wachtwoord kiezen');
  assert.strictEqual((await postForm(base, createClient(base), '/wachtwoord-herstellen/', { token: resetToken, password: 'kort', password2: 'kort' })).status, 400);
  const NEW_PW = 'Nieuw-Tuin-Plan-2027!';
  const reset = await postForm(base, createClient(base), '/wachtwoord-herstellen/', { token: resetToken, password: NEW_PW, password2: NEW_PW });
  assert.strictEqual(reset.status, 200);
  assert.match(reset.text, /wachtwoord is gewijzigd/);
  assert.strictEqual((await postForm(base, createClient(base), '/wachtwoord-herstellen/', { token: resetToken, password: NEW_PW, password2: NEW_PW })).status, 400, 'link werkt één keer');
  assert.strictEqual((await visitor.get('/app/api/me')).body.user, null, 'oude sessie vervallen');
  assert.strictEqual((await postForm(base, createClient(base), '/inloggen/', { login: 'els@voorbeeld.nl', password: PW })).status, 401);
  assert.strictEqual((await postForm(base, createClient(base), '/inloggen/', { login: 'els@voorbeeld.nl', password: NEW_PW })).status, 303);
  // Alleen de hash staat in de database.
  assert.strictEqual(db.prepare('SELECT COUNT(*) AS n FROM account_tokens WHERE token_hash = ?').get(resetToken).n, 0);
});

test('herstelmail en bevestigingsmail: per adres en per account begrensd, zonder te verraden of een adres bestaat', async () => {
  const db = openDb();
  const store = createStore(db);
  const main = store.ensureTenant().id;
  await store.createAccount(main, { username: 'baas', displayName: 'Baas', role: 'beheerder', password: PW }, { platformAdmin: true });
  const sent = [];
  /**
   * Nep-mailserver die de berichten bewaart.
   * @returns {{ configured: Function, send: Function }} De mailfuncties.
   */
  const mailerFor = () => ({ configured: () => true, send: async (message) => { sent.push(message); } });
  const { server, base } = await listen(createApp({ env: { MULTITENANCY: '1' }, secret: SECRET, db, mailerFor, loginDelayMs: 0 }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true, shopPayment: { online: false, publicUrl: `${base}/` } })).status, 200);
  const visitor = createClient(base);
  assert.strictEqual((await postForm(base, visitor, '/registreren/', { displayName: 'Els', email: 'els@voorbeeld.nl', password: PW, password2: PW, website: '' })).status, 303);
  await new Promise((resolve) => setTimeout(resolve, 50));
  sent.length = 0;
  // De limiet van drie tokens per account zou het aantal mails al afkappen: wis de tokens na elke poging, zodat alleen de nieuwe limieten overblijven.
  // Zeven aanvragen voor hetzelfde adres (steeds een andere bezoeker): altijd hetzelfde antwoord, maar precies vijf mails.
  for (let round = 0; round < 7; round += 1) {
    const out = await postForm(base, createClient(base), '/wachtwoord-vergeten/', { email: 'els@voorbeeld.nl' });
    assert.strictEqual(out.status, 200);
    assert.match(out.text, /Als er een account met dit e-mailadres is/);
    db.prepare('DELETE FROM account_tokens WHERE tenant_id = ?').run(main);
  }
  assert.strictEqual(sent.filter((message) => message.subject === 'Nieuw wachtwoord kiezen').length, 5);
  // Opnieuw bevestigen aanvragen: zeven pogingen van hetzelfde account, steeds een redirect, maar precies vijf mails.
  sent.length = 0;
  for (let round = 0; round < 7; round += 1) {
    const out = await postForm(base, visitor, '/account/bevestigen/', {});
    assert.strictEqual(out.status, 303);
    db.prepare('DELETE FROM account_tokens WHERE tenant_id = ?').run(main);
  }
  assert.strictEqual(sent.filter((message) => message.subject === 'Bevestig je e-mailadres').length, 5);
});

test('knop naar het beheer in de shopkop: alleen voor medewerkers en beheerders, niet voor klanten of bezoekers', async () => {
  const { base, db, store, main, admin } = await setup();
  await store.createAccount(main, { username: 'jan.klant', displayName: 'Jan', role: 'klant', password: PW });
  await store.createAccount(main, { username: 'ina.installateur', displayName: 'Ina', role: 'installateur', password: PW });
  await store.createAccount(main, { username: 'oud.rol', displayName: 'Oud', role: 'klant', password: PW });
  db.prepare("UPDATE users SET role = 'bestaat-niet' WHERE username = 'oud.rol' AND tenant_id = ?").run(main);
  const adminLink = /<a class="shop-action shop-admin" href="app\/" title="Naar het beheer">/;
  const mobileLink = /<li><a href="app\/">Naar het beheer<\/a><\/li>/;

  const asAdmin = await admin.get('/');
  assert.match(asAdmin.text, adminLink, 'beheerder ziet de knop in de kop');
  assert.match(asAdmin.text, mobileLink, 'en in het menu op de telefoon');
  assert.strictEqual(asAdmin.headers.get('cache-control'), 'private, no-store');
  const deeper = await admin.get('/account/');
  assert.match((await admin.get('/over-ons/')).text, /href="\.\.\/app\/" title="Naar het beheer"/, 'relatief adres ook op een diepere pagina');
  assert.strictEqual(deeper.status, 200);

  const installer = createClient(base);
  await postForm(base, installer, '/inloggen/', { login: 'ina.installateur', password: PW });
  assert.match((await installer.get('/')).text, adminLink, 'installateur (medewerker) ziet de knop');

  const customer = createClient(base);
  await postForm(base, customer, '/inloggen/', { login: 'jan.klant', password: PW });
  const asCustomer = await customer.get('/');
  assert.strictEqual(asCustomer.status, 200);
  assert.doesNotMatch(asCustomer.text, /shop-admin|Naar het beheer/, 'klant ziet de knop niet');

  const unknown = createClient(base);
  await postForm(base, unknown, '/inloggen/', { login: 'oud.rol', password: PW });
  assert.doesNotMatch((await unknown.get('/')).text, /shop-admin|Naar het beheer/, 'onbekende rol is geen medewerker');

  const visitor = await createClient(base).get('/');
  assert.doesNotMatch(visitor.text, /shop-admin|Naar het beheer/, 'bezoeker ziet de knop niet');
  assert.notStrictEqual(visitor.headers.get('cache-control'), 'private, no-store');
});
