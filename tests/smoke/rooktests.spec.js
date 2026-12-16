/**
 * Rooktests na een uitrol: controleren alleen of de sleutelpagina's van de live omgeving laden.
 * Alles is alleen lezen; het enige wat wordt aangemaakt is een inlogsessie van het testaccount.
 * Ingelogde tests worden overgeslagen zonder SMOKE_USERNAME en SMOKE_PASSWORD.
 */
const { test, expect } = require('@playwright/test');

const username = process.env.SMOKE_USERNAME || '';
const password = process.env.SMOKE_PASSWORD || '';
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
 * Logt in via het inlogscherm van de Vue-app en wacht tot het dashboard er is.
 * @param {import('@playwright/test').Page} page De pagina om mee in te loggen.
 * @returns {Promise<void>} Klaar zodra de sessie bestaat.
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
  // The login route is /app/inloggen (/app/login redirects to it), so both must count as "still on the login page".
  await page.waitForURL(/\/app\/(?!inloggen|login)/, { timeout: 20000 }).catch(async () => {
    const alert = page.locator('[role="alert"], .field-error, .form-error');
    const message = (await alert.count()) ? (await alert.allInnerTexts()).join(' | ') : 'geen foutmelding';
    const codeStep = await page.locator('#code').isVisible().catch(() => false);
    throw new Error(`Inloggen mislukt: ${message}. API: ${apiAnswers.join(' ; ') || 'geen aanroep'}${codeStep ? ' (account vraagt tweestapscode: testaccount moet zonder 2FA zijn)' : ''}`);
  });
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

    const me = await page.request.get('app/api/me');
    expect(me.status()).toBe(200);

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
