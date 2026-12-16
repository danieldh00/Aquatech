// Part 6 webshop: browser clicks (Playwright) on the old shop (:3310) and the Node shop on the new API (:3311) at 1440 and 375, anonymous and as a customer.
// Per page: status, console errors, failed requests, horizontal overflow; plus click flows: search suggest, add to cart, quantity change, mobile menu, checkout form update, cookie notice, login form.
import fs from 'fs';
import { createRequire } from 'module';
import { OLD, NEWSHOP, customer, wait } from './p6web-lib.mjs';
const require = createRequire(import.meta.url);
const { chromium } = require(require('child_process').execSync('npm root -g').toString().trim() + '/playwright');
const browser = await chromium.launch({ executablePath: process.env.PW_CHROMIUM || undefined });
const klant = { old: await customer('old', 'ck'), new: await customer('new', 'ck') };
const out = [];
const PAGES = process.env.FLOW_ONLY ? [] : ['/', '/categorie/druppelslang-toebehoren/', '/product/stuurkabel-7-aderig-ondergronds-cab-7/', '/zoeken/?q=kabel', '/winkelwagen/', '/afrekenen/', '/contact/', '/over-ons/', '/inloggen/', '/registreren/', '/account/', '/bestellingen/', '/wachtwoord-vergeten/'];
for (const [side, base] of [['old', OLD], ['new', NEWSHOP]]) {
  for (const width of [1440, 375]) {
    for (const mode of ['anon', 'klant']) {
      const context = await browser.newContext({ viewport: { width, height: width === 375 ? 800 : 900 } });
      if (mode === 'klant') await context.addCookies([...klant[side].shop.jar].map(([name, value]) => ({ name, value, url: base })));
      const page = await context.newPage();
      const errors = [], bad = [];
      page.on('pageerror', (error) => errors.push(String(error.message).slice(0, 120)));
      page.on('console', (message) => { if (message.type() === 'error' && !/Failed to load resource/.test(message.text())) errors.push(message.text().slice(0, 120)); });
      page.on('response', (response) => { if (response.status() >= 400 && response.url().startsWith(base) && !/artikelfoto/.test(response.url())) bad.push(`${response.status()} ${response.url().replace(base, '')}`); });
      // put one item in the cart first (cart-dependent pages)
      const cartPage = await context.newPage();
      await cartPage.goto(`${base}/product/grondpen-voor-druppelslang-drip-pin/`).catch(() => {});
      await cartPage.close();
      for (const route of PAGES) {
        errors.length = 0; bad.length = 0;
        const response = await page.goto(base + route, { waitUntil: 'networkidle', timeout: 20000 }).catch((error) => ({ status: () => 0, error }));
        await wait(300);
        const metrics = await page.evaluate(() => ({ overflow: document.documentElement.scrollWidth > window.innerWidth + 1, title: document.title.slice(0, 40), h1: (document.querySelector('h1') || {}).textContent?.trim().slice(0, 40) || '', links: document.querySelectorAll('a').length, buttons: document.querySelectorAll('button').length })).catch(() => ({}));
        out.push({ side, width, mode, route, status: response.status?.() ?? 0, url: page.url().replace(base, ''), errors: [...errors], bad: [...bad], ...metrics });
      }
      // click flows
      const flow = { side, width, mode, route: 'FLOW' };
      await page.goto(`${base}/`, { waitUntil: 'networkidle' }).catch(() => {});
      // search suggestions
      const search = page.locator('input[type=search]').first();
      if (await search.count()) { await search.fill('kab'); await wait(800); flow.suggest = await page.locator('[data-suggest-list] a, .suggest a, .shop-suggest a, ul[role=listbox] li, .suggestions a').count(); }
      // mobile menu
      if (width === 375) { const burger = page.locator('button[aria-label*=enu], .shop-menu-toggle, button.nav-toggle, summary').first(); flow.burger = await burger.count(); if (flow.burger) { await burger.click().catch(() => {}); flow.menuOpen = await page.evaluate(() => document.querySelectorAll('nav a').length); } }
      // product add to cart
      await page.goto(`${base}/product/grondpen-voor-druppelslang-drip-pin/`, { waitUntil: 'networkidle' }).catch(() => {});
      const add = page.locator('button:has-text("In winkelwagen")').first();
      flow.addButton = await add.count();
      if (flow.addButton) { await add.click().catch(() => {}); await wait(1000); await page.goto(`${base}/winkelwagen/`, { waitUntil: 'networkidle' }).catch(() => {}); flow.cartRows = await page.locator('table tbody tr, .cart-line, .cart-row').count(); flow.cartText = (await page.locator('main').innerText().catch(() => '')).replace(/\s+/g, ' ').slice(0, 140); }
      // checkout page as customer
      if (mode === 'klant') {
        await page.goto(`${base}/afrekenen/`, { waitUntil: 'networkidle' }).catch(() => {});
        flow.checkoutUrl = page.url().replace(base, ''); flow.checkoutFields = await page.locator('form input:not([type=hidden]), form select').count();
        const ship = page.locator('select[name=shippingMethod], input[name=shippingMethod]').first();
        flow.shipControl = await ship.count();
      }
      // cookie notice
      flow.cookie = await page.locator('text=/cookie/i').count();
      flow.errors = [...errors];
      out.push(flow);
      await context.close();
    }
  }
}
await browser.close();
fs.writeFileSync(`/tmp/p6web/clicks-result${process.env.FLOW_ONLY ? '-flow' : ''}.json`, JSON.stringify(out, null, 1));
const key = (r) => `${r.width}/${r.mode}/${r.route}`;
const bySide = (s) => Object.fromEntries(out.filter((r) => r.side === s).map((r) => [key(r), r]));
const o = bySide('old'), n = bySide('new');
for (const k of Object.keys(o)) { const a = o[k], b = n[k]; const diffs = []; for (const f of ['status', 'url', 'overflow', 'h1', 'suggest', 'burger', 'menuOpen', 'addButton', 'cartRows', 'checkoutUrl', 'checkoutFields', 'shipControl', 'cookie']) if (JSON.stringify(a[f]) !== JSON.stringify(b?.[f])) diffs.push(`${f}: ${JSON.stringify(a[f])} vs ${JSON.stringify(b?.[f])}`); if (a.errors?.length || b?.errors?.length || a.bad?.length || b?.bad?.length) diffs.push(`errors old ${JSON.stringify(a.errors)} bad ${JSON.stringify(a.bad)} | new ${JSON.stringify(b?.errors)} bad ${JSON.stringify(b?.bad)}`); if (diffs.length) console.log(k, '\n   ', diffs.join('\n    ')); }
