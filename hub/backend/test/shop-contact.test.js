// Contactpagina van de webshop (ADR 0124): tegels met bellen, mailen en veelgestelde vragen, het formulier, de mail aan het bedrijf met de
// bezoeker als antwoordadres, en de lagen tegen spam (lokveld, invultijd, limiet, andere site). Ook de koppeling met de API.
const test = require('node:test');
const { after } = test;
const assert = require('node:assert');
const { createApp } = require('../src/server');
const { openDb } = require('../src/database/db');
const { createStore } = require('../src/platform/store');
const { cleanContact } = require('../src/webshop/contact');
const { createApiContact } = require('../src/webshop/api-contact');
const { createClient, createLogin, listen, postForm } = require('./helpers/http-client');

const SECRET = 'f'.repeat(64);
const PW = 'Tuin-Plan-2026!';
const servers = [];
after(() => { for (const server of servers) server.close(); });

/**
 * Hoofdtenant met beheerder, shop aan, nep-mailserver en bedrijfsprofiel met e-mailadres.
 * @param {{ companyEmail?: string }} [options] Het e-mailadres van het bedrijf (leeg = geen).
 * @returns {Promise<{ base: string, sent: object[], db: object, main: string }>} Adres, verstuurde mails, database en tenant.
 */
async function setup({ companyEmail = 'info@bedrijf.nl' } = {}) {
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
  const { server, base } = await listen(createApp({ secret: SECRET, db, mailerFor }));
  servers.push(server);
  const admin = await createLogin(base, { password: PW })('baas');
  assert.strictEqual((await admin.put('/app/api/admin/settings', { storefront: true })).status, 200);
  assert.strictEqual((await admin.put('/app/api/quote-profile', { profile: { email: companyEmail, name: 'Bedrijf' } })).status, 200);
  return { base, sent, db, main };
}

/**
 * Een ingevuld formulier dat een mens rustig invulde.
 * @param {object} [extra] Velden die anders moeten.
 * @returns {Record<string, string>} De velden.
 */
const filled = (extra = {}) => ({
  name: 'Jan Tuin', email: 'Jan@Tuin.example', phone: '0612345678', orderNumber: '', subject: 'advies',
  message: 'Hoeveel sproeiers heb ik nodig voor 200 m2?', website: '', opened: String(Date.now() - 10000), ...extra,
});

test('contactpagina: tegels met bellen, mailen en veelgestelde vragen, formulier, voetlink en in de sitemapgegevens', async () => {
  const { base } = await setup();
  const response = await fetch(`${base}/contact/`);
  const html = await response.text();
  assert.strictEqual(response.status, 200);
  assert.strictEqual(response.headers.get('cache-control'), 'no-store', 'het invulmoment mag niet uit een cache komen');
  assert.match(html, /class="contact-tiles"/);
  assert.match(html, /<b>Bellen<\/b><a href="tel:[^"]+">[^<]+<\/a>/, 'bellen met het nummer uit de shopgegevens');
  assert.match(html, /<b>Mailen<\/b><p>Antwoord binnen één werkdag<\/p><a href="mailto:[^"]+">[^<]+<\/a>/);
  assert.match(html, /<a href="\.\.\/pagina\/veelgestelde-vragen\/">Bekijk de antwoorden/);
  assert.match(html, /<form method="post" action="\.\/" class="account-form contact-form">/);
  assert.match(html, /name="website" tabindex="-1"/);
  assert.match(html, /name="opened" value="\d+"/);
  assert.match(html, /<input type="radio" name="subject" id="contact-subject-retour" value="retour"[^>]*><label class="contact-chip" for="contact-subject-retour">Retour of klacht<\/label>/);
  assert.doesNotMatch(html, /<select name="subject"/);
  assert.match(html, /<a href="\.\.\/contact\/">Contact<\/a>/, 'de voet linkt naar de contactpagina');
  const redirect = await fetch(`${base}/contact`, { redirect: 'manual' });
  assert.strictEqual(redirect.status, 302);
});

test('contactpagina: een bericht gaat naar het bedrijf met de bezoeker als antwoordadres en daarna de bevestiging', async () => {
  const { base, sent } = await setup();
  const out = await postForm(base, createClient(base), '/contact/', filled());
  assert.strictEqual(out.status, 303, out.text);
  assert.strictEqual(out.location, './?verstuurd=1');
  assert.strictEqual(sent.length, 1);
  assert.strictEqual(sent[0].to, 'info@bedrijf.nl');
  assert.strictEqual(sent[0].replyTo, 'jan@tuin.example');
  assert.match(sent[0].subject, /Advies voor een project/);
  assert.match(sent[0].text, /Hoeveel sproeiers heb ik nodig/);
  assert.doesNotMatch(sent[0].text, /Bestelnummer/, 'een leeg veld staat niet in de mail');
  const thanks = await (await fetch(`${base}/contact/?verstuurd=1`)).text();
  assert.match(thanks, /Bedankt voor je bericht/);
});

test('contactpagina: lokveld, te snel, ongeldige invoer, andere site en de limiet sturen geen mail', async () => {
  const { base, sent } = await setup();
  const trapped = await postForm(base, createClient(base), '/contact/', filled({ website: 'https://spam.example' }));
  assert.strictEqual(trapped.status, 303, 'de robot krijgt een nep-bevestiging');
  const fast = await postForm(base, createClient(base), '/contact/', filled({ opened: String(Date.now()) }));
  assert.strictEqual(fast.status, 422);
  assert.match(fast.text, /te snel verstuurd/);
  assert.match(fast.text, /value="Jan Tuin"/, 'wat is ingevuld blijft staan');
  const missing = await postForm(base, createClient(base), '/contact/', filled({ opened: '' }));
  assert.strictEqual(missing.status, 422, 'zonder invulmoment geldt het als te snel');
  const invalid = await postForm(base, createClient(base), '/contact/', filled({ email: 'geen-adres' }));
  assert.strictEqual(invalid.status, 422);
  assert.match(invalid.text, /geldig e-mailadres/);
  const otherSite = await postForm(base, createClient(base), '/contact/', filled(), { 'sec-fetch-site': 'cross-site' });
  assert.strictEqual(otherSite.status, 403);
  assert.strictEqual(sent.length, 0);
  const results = [];
  for (let attempt = 0; attempt < 3; attempt += 1) results.push((await postForm(base, createClient(base), '/contact/', filled())).status);
  assert.deepStrictEqual(results.slice(0, 1), [303]);
  assert.strictEqual(results.at(-1), 429, 'hoogstens 5 pogingen per bezoeker per uur');
});

test('contactpagina: zonder bedrijfsadres een duidelijke melding en geen mail', async () => {
  const { base, sent } = await setup({ companyEmail: '' });
  const out = await postForm(base, createClient(base), '/contact/', filled());
  assert.strictEqual(out.status, 503);
  assert.match(out.text, /Bel of mail ons rechtstreeks/);
  assert.strictEqual(sent.length, 0);
});

test('contactformulier: opschonen houdt regeleinden in het bericht en haalt ze uit regelvelden', () => {
  const { value } = cleanContact({ name: 'Jan\r\nBcc: x@example.nl', email: ' JAN@tuin.example ', subject: 'product', message: 'Regel een\r\nRegel twee\u0000' });
  assert.strictEqual(value.name, 'Jan Bcc: x@example.nl');
  assert.strictEqual(value.email, 'jan@tuin.example');
  assert.strictEqual(value.message, 'Regel een\nRegel twee');
  assert.strictEqual(cleanContact({ name: 'Jan', email: 'jan@tuin.example', subject: 'onbekend', message: 'lang genoeg bericht' }).error, 'Kies een onderwerp.');
});

test('contactformulier via de API: stuurt de velden en de invultijd, en geeft de melding van de API door', async () => {
  const calls = [];
  /**
   * Nep-API die het verzoek onthoudt en een vaste status teruggeeft.
   * @param {number} status De status van het antwoord.
   * @returns {{ request: Function }} De API.
   */
  const apiWith = (status) => ({ request: async (method, path, options) => { calls.push({ method, path, body: options.body }); return { status, data: status === 202 ? { message: 'ok' } : { message: 'Te veel pogingen.' } }; } });
  const contact = { name: 'Jan', email: 'jan@tuin.example', phone: '', orderNumber: 'W-1', subject: 'bestelling', message: 'Waar blijft mijn pakket?' };
  assert.deepStrictEqual(await createApiContact({ api: apiWith(202) }).send('t', contact, {}, 4321.7), { sent: true });
  assert.deepStrictEqual(calls[0], { method: 'POST', path: 'shop/contact', body: { name: 'Jan', email: 'jan@tuin.example', phone: null, order_number: 'W-1', subject: 'bestelling', message: 'Waar blijft mijn pakket?', website: '', form_ms: 4321 } });
  assert.deepStrictEqual(await createApiContact({ api: apiWith(429) }).send('t', contact, {}, 5000), { error: 'Te veel pogingen.', status: 429 });
  assert.strictEqual((await createApiContact({ api: apiWith(500) }).send('t', contact, {}, 5000)).status, 502);
});

test('view model van de contactpagina voor de Vue-pagina (TAK-0171): intern, tegels, formulier en uitkomst van een verzending', async () => {
  const { base } = await setup();
  const modelHeader = { 'X-Shop-View-Model': '1' };
  assert.strictEqual((await fetch(`${base}/__shop-vm/contact/`)).status, 404, 'zonder het interne kenmerk bestaat het adres niet');
  const response = await fetch(`${base}/__shop-vm/contact/`, { headers: modelHeader });
  const model = await response.json();
  assert.strictEqual(response.status, 200);
  assert.strictEqual(response.headers.get('x-shop-view-model'), '1');
  assert.strictEqual(response.headers.get('cache-control'), 'no-store');
  assert.strictEqual(model.page.formOn, true);
  assert.strictEqual(model.page.sent, false);
  assert.ok(model.page.phone.link.startsWith('tel:'));
  assert.strictEqual(model.page.subjects.length > 0, true);
  assert.ok(Number.isInteger(model.page.openedAt) && model.page.openedAt <= Date.now(), 'het invulmoment komt van de server');
  const sent = await (await fetch(`${base}/__shop-vm/contact/?verstuurd=1`, { headers: modelHeader })).json();
  assert.strictEqual(sent.page.sent, true);
  const noMail = await setup({ companyEmail: '' });
  assert.match((await fetch(`${noMail.base}/contact/`)).headers.get('content-type'), /html/, 'de gewone pagina blijft HTML');
});

test('zonder slash volgt een redirect naar het eigen adres met slash (contact en andere pagina\'s)', async () => {
  const { base } = await setup();
  for (const [from, to] of [['/contact', 'contact/'], ['/contact?verstuurd=1', 'contact/?verstuurd=1'], ['/over-ons', 'over-ons/']]) {
    const response = await fetch(`${base}${from}`, { redirect: 'manual' });
    assert.strictEqual(response.status, 302, from);
    assert.strictEqual(response.headers.get('location'), to, from);
  }
});
