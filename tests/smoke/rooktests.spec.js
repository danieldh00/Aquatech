/**
 * Smoke tests after a rollout: they only check that the key pages of the live environment load.
 * Everything is read-only; the only thing created is a sign-in session of the test account.
 * Signed-in tests are skipped without SMOKE_USERNAME and SMOKE_PASSWORD.
 */
const crypto = require('node:crypto');
const { test, expect } = require('@playwright/test');
const { liveIsAtLeast } = require('./version-compare');

const username = process.env.SMOKE_USERNAME || '';
const password = process.env.SMOKE_PASSWORD || '';
const totpSecret = (process.env.SMOKE_TOTP_SECRET || '').replace(/[\s=-]/g, '').toUpperCase();
const expectedVersion = process.env.EXPECTED_VERSION || '';

/**
 * Collects script errors of the page so a test can reject them.
 * @param {import('@playwright/test').Page} page The page to follow.
 * @returns {string[]} List that fills with error messages.
 */
function collectPageErrors(page) {
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  return errors;
}

/**
 * Computes the current authenticator code (RFC 6238: HMAC-SHA1, 30 s steps, 6 digits) from a base32 setup key.
 * @param {string} base32Secret The setup key of the smoke account (SMOKE_TOTP_SECRET).
 * @param {number} [step] The 30-second step to compute; defaults to the current one.
 * @returns {string} The six-digit code.
 */
function totpCode(base32Secret, step = Math.floor(Date.now() / 30000)) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const char of base32Secret) bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
  const bytes = Buffer.from((bits.match(/.{8}/g) || []).map((byte) => parseInt(byte, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const digest = crypto.createHmac('sha1', bytes).update(counter).digest();
  const offset = digest[digest.length - 1] & 0xf;
  const value = digest.readUInt32BE(offset) & 0x7fffffff;
  return String(value % 1000000).padStart(6, '0');
}

/**
 * Answers the authenticator step of the sign-in with a code from SMOKE_TOTP_SECRET.
 * A code is accepted once per step, so a rejected code is retried once in the next step.
 * @param {import('@playwright/test').Page} page The page that shows the code field.
 * @returns {Promise<void>} Resolves when the code step is done or gave up.
 */
async function answerCodeStep(page) {
  for (let attempt = 0; attempt < 2; attempt += 1) {
    const step = Math.floor(Date.now() / 30000) + attempt;
    if (attempt > 0) await page.waitForTimeout(31000 - (Date.now() % 30000));
    await page.locator('#code').fill(totpCode(totpSecret, step));
    await page.getByRole('button', { name: 'Bevestigen' }).click();
    const left = await page.waitForURL(/\/app\/(?!inloggen|login)/, { timeout: 8000 }).then(() => true, () => false);
    if (left) return;
  }
}

/**
 * Signs in through the sign-in screen of the Vue app and waits for the dashboard.
 * @param {import('@playwright/test').Page} page The page to sign in with.
 * @returns {Promise<void>} Resolves once the session exists.
 */
async function logIn(page) {
  await page.goto('app/login');
  await page.locator('#email').fill(username);
  await page.locator('#password').fill(password);
  // Remember the answers of the sign-in API calls so a failed run shows the cause (status + short error text only).
  const apiAnswers = [];
  page.on('response', async (response) => {
    if (!response.url().includes('/api/') || response.request().method() === 'GET') return;
    // Public CI log: only status plus a short error message/code, never the raw body (it may hold tokens or session data).
    const json = await response.json().catch(() => ({}));
    const pick = (value) => (typeof value === 'string' ? value.replace(/[^\p{L}\p{N} .,:_-]/gu, '').slice(0, 120) : '');
    const detail = [json.code, json.error, json.message].map(pick).filter(Boolean).join(' / ');
    apiAnswers.push(`${response.request().method()} ${new URL(response.url()).pathname} -> ${response.status()}${detail ? ` ${detail}` : ''}`);
  });
  await page.getByRole('button', { name: 'Inloggen' }).click();
  // With a TOTP secret the account may ask for the authenticator code after the password.
  if (totpSecret && (await page.locator('#code').waitFor({ state: 'visible', timeout: 5000 }).then(() => true, () => false))) {
    await answerCodeStep(page);
  }
  // The login route is /app/inloggen (/app/login redirects to it), so both must count as "still on the login page".
  await page.waitForURL(/\/app\/(?!inloggen|login)/, { timeout: 20000 }).catch(async () => {
    const alert = page.locator('[role="alert"], .field-error, .form-error');
    const message = (await alert.count()) ? (await alert.allInnerTexts()).join(' | ') : 'geen foutmelding';
    const codeStep = await page.locator('#code').isVisible().catch(() => false);
    throw new Error(`Inloggen mislukt: ${message}. API: ${apiAnswers.join(' ; ') || 'geen aanroep'}${codeStep ? ' (account vraagt tweestapscode: zet SMOKE_TOTP_SECRET)' : ''}`);
  });
}

test.describe('Openbaar', () => {
  test('health-API meldt de verwachte versie', async ({ request }) => {
    // Secured health API (Melding: TAK-0314); skipped without the secret HEALTH_API_TOKEN.
    const token = process.env.HEALTH_API_TOKEN || '';
    test.skip(!token, 'HEALTH_API_TOKEN ontbreekt');
    expect((await request.get('health')).status()).toBe(401);
    const response = await request.get('health', { headers: { Authorization: `Bearer ${token}` } });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.contract).toBe(1);
    expect(body.status).not.toBe('down');
    if (expectedVersion) expect(liveIsAtLeast(body.version, expectedVersion)).toBe(true);
  });

  test('webshop-startpagina laadt zonder scriptfouten', async ({ page }) => {
    const errors = collectPageErrors(page);
    const response = await page.goto('./');
    expect(response.status()).toBeLessThan(400);
    // With the webshop off, `/` redirects to the app; that is a working page too.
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
    await expect(page.getByRole('heading', { name: 'Inloggen' })).toBeVisible();
    await expect(page.locator('#email')).toBeVisible();
    await expect(page.locator('#password')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Inloggen' })).toBeEnabled();
  });
});

test.describe('Ingelogd (testaccount)', () => {
  test.skip(!username || !password, 'SMOKE_USERNAME en SMOKE_PASSWORD ontbreken: ingelogde rooktests overgeslagen.');

  test('dashboard laadt', async ({ page }) => {
    const errors = collectPageErrors(page);
    await logIn(page);

    // Fetch from inside the page: Sanctum only treats a request as stateful (session cookie) when it carries the
    // app's Origin/Referer, which page.request does not send.
    const meStatus = await page.evaluate(async () => (await fetch('/api/me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })).status);
    expect(meStatus).toBe(200);

    const dashboard = await page.goto('app/');
    expect(dashboard.status()).toBe(200);
    await expect(page).not.toHaveURL(/login|wachtwoord/);
    const heading = page.locator('.dash h1');
    await heading.waitFor({ state: 'visible', timeout: 10000 }).catch(async () => {
      // Report where the browser ended up, so a failed run shows the cause (redirect, 2FA step, error page).
      const text = (await page.locator('body').innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 300);
      throw new Error(`Dashboard niet zichtbaar. URL: ${page.url()}. Pagina: ${text}. Scriptfouten: ${errors.join(' | ') || 'geen'}`);
    });
    expect(errors).toEqual([]);
  });
});
