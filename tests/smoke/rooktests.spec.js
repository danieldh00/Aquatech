/**
 * Rooktests na een uitrol: controleren alleen of de sleutelpagina's van de live omgeving laden.
 * Alles is alleen lezen; het enige wat wordt aangemaakt is een inlogsessie van het testaccount.
 * Ingelogde tests worden overgeslagen zonder SMOKE_USERNAME en SMOKE_PASSWORD. Een beheeraccount heeft verplicht
 * tweestapsverificatie: de code wordt dan berekend uit SMOKE_TOTP_SECRET.
 */
const crypto = require('node:crypto');
const { test, expect } = require('@playwright/test');

const username = process.env.SMOKE_USERNAME || '';
const password = process.env.SMOKE_PASSWORD || '';
const organization = process.env.SMOKE_ORG || '';
const totpSecret = process.env.SMOKE_TOTP_SECRET || '';
const expectedVersion = process.env.EXPECTED_VERSION || '';

/**
 * Verzamelt scriptfouten van de pagina zodat een test ze kan afkeuren.
 * @param {import('@playwright/test').Page} page De pagina om te volgen.
 * @returns {string[]} Lijst die zich vult met foutmeldingen.
 */
function collectPageErrors(page) {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  return errors;
}

/**
 * Zet een base32-geheim (zoals Mijn profiel het toont) om naar bytes; spaties en kleine letters mogen.
 * @param {string} text Het geheim in base32.
 * @returns {Buffer} De bytes van het geheim.
 */
function fromBase32(text) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const char of text.toUpperCase().replace(/[^A-Z2-7]/g, '')) bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
  const bytes = [];
  for (let index = 0; index + 8 <= bits.length; index += 8) bytes.push(parseInt(bits.slice(index, index + 8), 2));
  return Buffer.from(bytes);
}

/**
 * Berekent de huidige zescijferige code van de authenticator (RFC 6238: HMAC-SHA1, stappen van 30 seconden).
 * @param {string} secret Het geheim in base32.
 * @param {number} step Het tijdvak (seconden sinds 1970 gedeeld door 30).
 * @returns {string} De code van zes cijfers.
 */
function totpCode(secret, step) {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const digest = crypto.createHmac('sha1', fromBase32(secret)).update(counter).digest();
  const offset = digest[digest.length - 1] & 0x0f;
  return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0');
}

/**
 * Vult de tweestapscode in als het inlogscherm erom vraagt. Elke code werkt maar één keer, dus een herhaalde poging
 * (bijvoorbeeld een nieuwe testronde) wacht op het volgende tijdvak.
 * @param {import('@playwright/test').Page} page De pagina met het inlogscherm.
 * @returns {Promise<boolean>} true als er een code nodig was en het inloggen daarmee lukte, false zonder code.
 */
async function answerTotp(page) {
  const totpField = page.locator('#totp');
  const asked = await page.locator('#totp-wrap').waitFor({ state: 'visible', timeout: 5000 }).then(() => true, () => false);
  if (!asked) return false;
  if (!totpSecret) throw new Error('Het testaccount vraagt om tweestapsverificatie, maar SMOKE_TOTP_SECRET ontbreekt.');
  for (let attempt = 0; attempt < 2; attempt += 1) {
    const step = Math.floor(Date.now() / 30000);
    await totpField.fill(totpCode(totpSecret, step));
    await page.locator('#b').click();
    const stillAsked = await page.waitForURL(/\/app\/(?!login)/, { timeout: 8000 }).then(() => false, () => true);
    if (!stillAsked) return true;
    // Code al gebruikt of net verlopen: wacht tot het volgende tijdvak en probeer nog één keer.
    await page.waitForTimeout(Math.max((step + 1) * 30000 - Date.now(), 0) + 1000);
  }
  throw new Error(`Inloggen met tweestapscode mislukt: ${await page.locator('#e').innerText()}`);
}

/**
 * Logt in via het inlogscherm (zo werkt ook de onzichtbare captcha) en wacht tot het dashboard er is.
 * @param {import('@playwright/test').Page} page De pagina om mee in te loggen.
 * @returns {Promise<void>} Klaar zodra de sessie bestaat.
 */
async function logIn(page) {
  await page.goto('app/login');
  if (organization && (await page.locator('#org').isVisible())) await page.locator('#org').fill(organization);
  await page.locator('#user').fill(username);
  await page.locator('#code').fill(password);
  await page.locator('#b').click();
  if (await answerTotp(page)) return;
  await expect(page.locator('#e')).toHaveText('', { timeout: 15000 }).catch(async () => {
    throw new Error(`Inloggen mislukt: ${await page.locator('#e').innerText()}`);
  });
  await page.waitForURL(/\/app\/(?!login)/, { timeout: 20000 });
}

test.describe('Openbaar', () => {
  test('gezondheidscontrole meldt de verwachte versie', async ({ request }) => {
    const response = await request.get('api/health');
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.ok).toBe(true);
    expect(body.maintenance).toBe(false);
    if (expectedVersion) expect(body.version).toBe(expectedVersion);
  });

  test('webshop-startpagina laadt zonder scriptfouten', async ({ page }) => {
    const errors = collectPageErrors(page);
    const response = await page.goto('./');
    expect(response.status()).toBeLessThan(400);
    // Staat de webshop uit, dan stuurt `/` door naar de app; ook dat is een werkende pagina.
    await expect(page.locator('body')).not.toBeEmpty();
    expect(await page.title()).not.toBe('');
    expect(errors).toEqual([]);
  });

  test('een productpagina laadt', async ({ page }) => {
    await page.goto('./');
    const href = await page.locator('a[href*="/product/"]').first().getAttribute('href', { timeout: 5000 }).catch(() => null);
    test.skip(!href, 'Geen productlink op de startpagina (webshop uit of leeg).');
    const errors = collectPageErrors(page);
    const response = await page.goto(href);
    expect(response.status()).toBe(200);
    await expect(page.locator('h1').first()).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('inlogpagina toont het formulier', async ({ page }) => {
    const response = await page.goto('app/login');
    expect(response.status()).toBe(200);
    await expect(page.locator('#user')).toBeVisible();
    await expect(page.locator('#code')).toBeVisible();
    await expect(page.locator('#b')).toBeEnabled();
  });
});

test.describe('Ingelogd (testaccount)', () => {
  test.skip(!username || !password, 'SMOKE_USERNAME en SMOKE_PASSWORD ontbreken: ingelogde rooktests overgeslagen.');

  test('dashboard en Beheer laden', async ({ page }) => {
    const errors = collectPageErrors(page);
    await logIn(page);

    const me = await page.request.get('app/api/me');
    expect(me.status()).toBe(200);

    const dashboard = await page.goto('app/');
    expect(dashboard.status()).toBe(200);
    await expect(page).not.toHaveURL(/login|wachtwoord/);
    await expect(page.locator('body')).not.toBeEmpty();

    const beheer = await page.goto('app/beheer/');
    expect(beheer.status()).toBe(200);
    await expect(page).toHaveURL(/\/app\/beheer\//);
    await expect(page.locator('body')).not.toBeEmpty();
    expect(errors).toEqual([]);
  });
});
