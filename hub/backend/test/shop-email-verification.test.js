// E-mailbevestiging van webshopaccounts (aanvalsanalyse 1.50.4, AV-02): wie zich registreert is pas klant met een sessie
// nadat het e-mailadres bevestigd is, zolang de shop mail en een webadres heeft (anders meteen ingelogd, shop nog niet live). De testhulp zet de regel standaard
// uit (test/helpers/fast-scrypt.js); dit bestand zet hem expres aan.

const test = require('node:test');
const assert = require('node:assert');
process.env.SHOP_EMAIL_VERIFICATION = '1';
const { setup, until } = require('./helpers/webshop-world');
const { createClient, postForm } = require('./helpers/http-client');

const PW = 'Tuin-Plan-2026!';

/**
 * Heeft de client een sessiecookie?
 * @param {object} client De client.
 * @returns {boolean} true als er een sessiecookie in de cookiepot zit.
 */
const hasSession = (client) => [...client.jar.keys()].some((name) => /aquatech_session/.test(name));

/**
 * Het token uit de laatste bevestigingsmail aan een adres.
 * @param {object[]} sent De onderschepte mails.
 * @param {string} email Het adres.
 * @returns {Promise<string>} Het token uit de link (#t=…).
 */
async function verifyTokenFor(sent, email) {
  const message = await until(() => [...sent].reverse().find((mail) => mail.to === email && /e-mail-bevestigen/.test(mail.text)));
  return /#t=([A-Za-z0-9_-]+)/.exec(message.text)[1];
}

test('registreren geeft pas na het bevestigen van het e-mailadres een sessie, in de winkel en in de app', async () => {
  const world = await setup({ mollie: true });
  const { base, sent } = world;
  const visitor = createClient(base);
  const email = 'nieuw@klant.example';
  const registered = await postForm(base, visitor, '/registreren/', { displayName: 'Nieuwe Klant', email, password: PW, password2: PW, website: '' });
  assert.strictEqual(registered.status, 200);
  assert.match(registered.text, /Bevestig je e-mailadres/);
  assert.ok(!hasSession(visitor), 'geen sessie na het registreren');

  // Inloggen vóór het bevestigen: geweigerd, met een nieuwe link.
  const shopLogin = await postForm(base, visitor, '/inloggen/', { login: email, password: PW });
  assert.strictEqual(shopLogin.status, 403);
  assert.match(shopLogin.text, /Bevestig eerst je e-mailadres/);
  const appLogin = await visitor.post('/app/api/auth/login', { username: 'nieuw', password: PW });
  assert.strictEqual(appLogin.status, 403);
  assert.strictEqual(appLogin.body.error, 'email_unverified');
  assert.ok(!hasSession(visitor));

  const token = await verifyTokenFor(sent, email);
  assert.match((await postForm(base, visitor, '/e-mail-bevestigen/', { token })).text, /is bevestigd/);
  const after = await postForm(base, visitor, '/inloggen/', { login: email, password: PW });
  assert.strictEqual(after.status, 303, (after.text.match(/role="alert">[^<]*/) || [''])[0]);
  assert.ok(hasSession(visitor));
  assert.strictEqual((await visitor.get('/app/api/me')).body.user.username !== undefined, true);
});

test('zonder webadres (shop nog niet live) blijft registreren werken zoals voorheen: meteen ingelogd', async () => {
  const world = await setup();
  const visitor = createClient(world.base);
  const out = await postForm(world.base, visitor, '/registreren/', { displayName: 'Iemand', email: 'iemand@klant.example', password: PW, password2: PW, website: '' });
  assert.strictEqual(out.status, 303);
  assert.ok(hasSession(visitor));
});
