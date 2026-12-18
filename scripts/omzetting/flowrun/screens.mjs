// Screen click-through of the new SPA on the sandbox data (parity run part 3).
// Opens every route of frontend/src/router/routes.ts as each seeded role, clicks every tab on the screen, and records
// API errors (4xx/5xx), page errors, console errors, where the router ended up and how much data the screen shows.
// Needs the sandbox of setup.sh and the Vite dev server on :5173 (proxy to the new app):
//   (cd frontend && VITE_BACKEND_URL=http://127.0.0.1:8000 npx vite --port 5173 --strictPort &)
//   node scripts/omzetting/flowrun/screens.mjs [role ...]   (default: beheerder installateur planner picker klant1)
// Output: $FLOWRUN_WORK/screens.json, one entry per role + route.
import fs from 'fs';
import path from 'path';
import { createRequire } from 'module';
import { HERE, WORK, SPA_ORIGIN } from './lib/env.mjs';
import { newAs } from './lib/login.mjs';
import { one, close } from './lib/db.mjs';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const ROOT = path.resolve(HERE, '../../..');
const PACE_MS = Number(process.env.FLOWRUN_SCREEN_PACE_MS || 5000);
const ROLES = process.argv.slice(2).length ? process.argv.slice(2) : ['beheerder', 'installateur', 'planner', 'picker', 'klant1'];

/**
 * Reads every route path from the router source: the screen tables ([path, name ...]) and the `path:` entries.
 * Redirect-only routes are skipped: they have no screen of their own.
 * @returns {string[]} Route paths as written in routes.ts (with :params).
 */
function routePaths() {
  const source = fs.readFileSync(path.join(ROOT, 'frontend/src/router/routes.ts'), 'utf8');
  const paths = new Set();
  for (const match of source.matchAll(/\[\s*'(\/[^']*)'\s*,\s*'[^']+'/g)) paths.add(match[1]);
  for (const line of source.split('\n')) {
    const match = line.match(/\{\s*path:\s*'(\/[^']*)'/);
    if (match && !line.includes('redirect') && !match[1].includes('*')) paths.add(match[1]);
  }
  return [...paths];
}

/** SQL (or an async lookup) per route parameter: one record that exists in the new schema (first by creation, so the run is repeatable). */
const PARAM_SQL = {
  '/klanten/:id': 'select id from hub.customers order by created_at limit 1',
  '/offertes/:id': "select id from hub.quotes order by (status = 'akkoord') desc, created_at limit 1",
  '/facturen/:id': 'select id from hub.invoices order by created_at limit 1',
  '/werkorders/:id': 'select id from hub.work_orders order by created_at limit 1',
  // A dossier key is a hash of the address (l-<hex>): ask the location list for the first one.
  '/klantdossiers/:key': async () => (await (await newAs('beheerder')).call('GET', '/api/locations')).json?.items?.[0]?.key,
  '/portaal/offertes/:id': "select q.id from hub.quotes q join hub.customers c on c.id = q.customer_id join hub.users u on u.email = c.email where u.email like '%klant1@%' and q.status <> 'concept' limit 1",
  '/artikelen/artikel/:id': 'select id from hub.articles order by created_at limit 1',
  '/artikelen/telling/:id': 'select id from hub.stock_counts order by created_at limit 1',
  '/inkooporders/:id': 'select id from hub.purchase_orders order by created_at limit 1',
  '/zendingen/:id': 'select id from hub.shipments order by created_at limit 1',
  '/bestellingen/:id': 'select id from hub.web_orders order by created_at limit 1',
  '/retouren/:id': 'select id from hub.web_returns order by created_at limit 1',
  '/orderpick/:id': 'select id from hub.web_orders order by created_at limit 1',
  '/orderpick/ontvangen/:id': "select id from hub.purchase_orders where status in ('besteld','deels_ontvangen') order by created_at limit 1",
  '/ai-rapport/:token': null,
};

/** Routes that are public pages with a token in the hash, or only reachable from an outside callback: not a screen to click through here. */
const SKIP = new Set(['/offerte', '/afspraak', '/wachtwoord-instellen', '/beheer/koppelingen/google-drive/terug', '/beheer/koppelingen/visma/terug', '/ai-rapport/:token', '/koppelen', '/eerste-start']);

/**
 * Fills the :params of a route with an existing record.
 * @param {string} route Route path.
 * @returns {Promise<string|null>} Concrete path, or null when no record exists.
 */
async function concrete(route) {
  if (!route.includes(':')) return route;
  const sql = PARAM_SQL[route];
  if (!sql) return null;
  const value = typeof sql === 'function' ? await sql() : await one(sql);
  return value ? route.replace(/:[a-z]+/i, value) : null;
}

/**
 * Opens one screen, clicks its tabs and returns what happened.
 * @param {import('playwright').Page} page Browser page with the role's session.
 * @param {string} target Concrete path.
 * @returns {Promise<object>} Result of the screen.
 */
async function visit(page, target) {
  const apiErrors = [];
  const pageErrors = [];
  const consoleErrors = [];
  const onResponse = (response) => {
    const url = new URL(response.url());
    if (url.pathname.startsWith('/api/') && response.status() >= 400) apiErrors.push(`${response.request().method()} ${url.pathname}${url.search} ${response.status()}`);
  };
  const onPageError = (error) => pageErrors.push(String(error.message).slice(0, 200));
  const onConsole = (message) => { if (message.type() === 'error' && !/Failed to load resource/.test(message.text())) consoleErrors.push(message.text().slice(0, 200)); };
  page.on('response', onResponse);
  page.on('pageerror', onPageError);
  page.on('console', onConsole);
  try {
    await page.goto(`${SPA_ORIGIN}/app${target}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(500);
    const landed = new URL(page.url()).pathname.replace(/^\/app/, '') || '/';
    const tabs = await page.locator('[role=tab]').all();
    const tabNames = [];
    for (const tab of tabs.slice(0, 15)) {
      const name = (await tab.innerText().catch(() => '')).trim().slice(0, 40);
      if (!(await tab.isVisible().catch(() => false))) continue;
      await tab.click({ timeout: 3000 }).catch(() => {});
      await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
      tabNames.push(name);
    }
    const facts = await page.evaluate(() => ({
      heading: document.querySelector('main h1, h1')?.textContent?.trim().slice(0, 80) || '',
      textLength: (document.querySelector('main') || document.body).innerText.length,
      rows: document.querySelectorAll('tbody tr').length,
      alerts: [...document.querySelectorAll('[role=alert], .alert-error, .error')].map((node) => node.textContent.trim().slice(0, 120)).filter(Boolean),
    }));
    return { landed, tabs: tabNames, apiErrors: [...new Set(apiErrors)], pageErrors, consoleErrors: [...new Set(consoleErrors)], ...facts };
  } finally {
    page.off('response', onResponse);
    page.off('pageerror', onPageError);
    page.off('console', onConsole);
  }
}

/**
 * Verdict of one screen visit.
 * @param {string} target Path that was opened.
 * @param {object} result Result of visit().
 * @returns {string} ok | refused | review.
 */
function verdict(target, result) {
  if (result.landed !== target.split('?')[0]) return result.landed === '/' || result.landed === '/inloggen' ? 'refused' : 'review';
  const serverErrors = result.apiErrors.filter((line) => / 5\d\d$/.test(line));
  if (result.pageErrors.length || serverErrors.length || result.apiErrors.length) return 'review';
  return 'ok';
}

const browser = await chromium.launch();
const out = [];
const routes = routePaths().filter((route) => !SKIP.has(route));
for (const role of ROLES) {
  const api = await newAs(role);
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await context.addCookies([...api.jar].map(([name, value]) => ({ name, value, domain: 'localhost', path: '/' })));
  const page = await context.newPage();
  for (const route of routes) {
    const target = await concrete(route);
    if (!target) { out.push({ role, route, target: null, verdict: 'no record' }); continue; }
    // The new API allows 60 requests per minute per user (throttle:60,1): pace the screens, retry once after a 429.
    await new Promise((resolve) => setTimeout(resolve, PACE_MS));
    let result = await visit(page, target);
    if (result.apiErrors.some((line) => line.endsWith(' 429'))) {
      await new Promise((resolve) => setTimeout(resolve, 61000));
      result = await visit(page, target);
    }
    out.push({ role, route, target, verdict: verdict(target, result), ...result });
    process.stderr.write(`${role} ${target} ${out.at(-1).verdict}\n`);
  }
  await context.close();
}
await browser.close();
await close();
fs.writeFileSync(path.join(WORK, 'screens.json'), JSON.stringify(out, null, 1));
console.log(JSON.stringify(out.reduce((counts, row) => ({ ...counts, [row.verdict]: (counts[row.verdict] || 0) + 1 }), {})));
