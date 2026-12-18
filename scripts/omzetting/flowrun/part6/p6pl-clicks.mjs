// Part 6: Playwright clicks of the new SPA for a non-admin role: every sidebar item (real click), planner page, profile/security page,
// and (1440 only) a sweep of every parameter-free route to see which ones redirect home. Usage: node p6pl-clicks.mjs <role> <width> [sweep]
// Output: /tmp/flowrun/p6pl/clicks-<role>-<width>.json. Needs Vite on :5173 and the sandbox. Sandbox only.
import fs from 'fs';
import path from 'path';
import { createRequire } from 'module';
import { newAs } from '../lib/login.mjs';
import { SPA_ORIGIN } from '../lib/env.mjs';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const [role, widthArg, mode] = process.argv.slice(2);
const width = Number(widthArg || 1440);
const PACE = 2500;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const api = await newAs(role);
const me = (await api.call('GET', '/api/me')).json;
const rights = me.rights || [];
const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width, height: 900 } });
await ctx.addCookies([...api.jar].map(([name, value]) => ({ name, value, domain: 'localhost', path: '/' })));
const page = await ctx.newPage();
let events = { api: [], errors: [], console: [] };
page.on('response', (r) => { const u = new URL(r.url()); if (u.pathname.startsWith('/api/') && r.status() >= 400) events.api.push(`${r.request().method()} ${u.pathname} ${r.status()}`); });
page.on('pageerror', (e) => events.errors.push(String(e.message).slice(0, 160)));
page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) events.console.push(m.text().slice(0, 160)); });
const out = { role, width, rights, menu: [], sweep: [], profile: null, planner: null };
/** Facts of the current page. */
async function facts() {
  return page.evaluate(() => ({
    path: location.pathname.replace(/^\/app/, '') || '/',
    h1: document.querySelector('main h1, h1')?.textContent?.trim().slice(0, 60) || '',
    overflow: document.documentElement.scrollWidth - window.innerWidth,
    buttons: [...document.querySelectorAll('main button')].filter((b) => b.offsetParent).map((b) => b.textContent.trim()).filter(Boolean).slice(0, 12),
    alerts: [...document.querySelectorAll('[role=alert]')].map((n) => n.textContent.trim().slice(0, 100)).filter(Boolean).slice(0, 3),
  }));
}
/** Takes and resets the recorded errors. */
const take = () => { const e = { api: [...new Set(events.api)], pageErrors: events.errors, console: [...new Set(events.console)] }; events = { api: [], errors: [], console: [] }; return e; };
/** Opens the mobile menu when the sidebar is hidden. */
async function openMenu() {
  if (width > 900) return;
  const visible = await page.locator('nav a').first().isVisible().catch(() => false);
  if (!visible) { await page.locator('button[aria-label="Modules"]').first().click({ timeout: 3000 }).catch(() => {}); await page.waitForTimeout(300); }
}
await page.goto(`${SPA_ORIGIN}/app/`, { waitUntil: 'networkidle' }).catch(() => {});
await page.waitForTimeout(800);
const home = { ...(await facts()), ...take() };
out.home = home;
await openMenu();
const links = await page.locator('nav a').evaluateAll((els) => els.map((e) => ({ text: e.textContent.trim().replace(/^\d+ nieuw/, '').slice(0, 30), href: e.getAttribute('href') })));
const uniq = [...new Map(links.filter((l) => l.href && l.href.startsWith('/app/')).map((l) => [l.href, l])).values()];
out.menuLinks = links.map((l) => `${l.text}>${l.href}`);
for (const link of uniq) {
  await sleep(PACE);
  take();
  if (link.href.startsWith('/app/beregening')) {
    await page.goto(`${SPA_ORIGIN}${link.href}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(1200);
    out.planner = { ...(await facts()), canvas: await page.locator('canvas').count(), ...take(), landed: page.url().replace(SPA_ORIGIN, '') };
    out.menu.push({ ...link, ...out.planner });
    await page.goto(`${SPA_ORIGIN}/app/`, { waitUntil: 'networkidle' }).catch(() => {});
    await openMenu();
    continue;
  }
  await page.goto(`${SPA_ORIGIN}/app/`, { waitUntil: 'networkidle' }).catch(() => {});
  take();
  await openMenu();
  const sel = page.locator(`nav a[href="${link.href}"]`).first();
  await sel.scrollIntoViewIfNeeded().catch(() => {});
  const clicked = await sel.click({ timeout: 4000 }).then(() => true).catch(() => false);
  await page.waitForLoadState('networkidle', { timeout: 12000 }).catch(() => {});
  await page.waitForTimeout(400);
  const f = await facts();
  const tabs = await page.locator('[role=tab]').count();
  out.menu.push({ ...link, clicked, ...f, tabs, ...take() });
  process.stderr.write(`${role}@${width} ${link.text} -> ${f.path} ${clicked ? '' : 'NOCLICK'}\n`);
}
// profile
await sleep(PACE);
await page.goto(`${SPA_ORIGIN}/app/beveiliging`, { waitUntil: 'networkidle' }).catch(() => {});
await page.waitForTimeout(500);
const prof = await page.evaluate(() => ({ headings: [...document.querySelectorAll('main h1, main h2, main h3')].map((h) => h.textContent.trim().slice(0, 40)).slice(0, 12), fields: [...document.querySelectorAll('main input, main select')].filter((i) => i.offsetParent).map((i) => i.name || i.id || i.type).slice(0, 15) }));
out.profile = { ...(await facts()), ...prof, ...take() };
if (mode === 'sweep') {
  const source = fs.readFileSync(path.resolve(import.meta.dirname, '../../../../frontend/src/router/routes.ts'), 'utf8');
  const paths = new Set();
  for (const m of source.matchAll(/\[\s*'(\/[^']*)'\s*,\s*'[^']+'/g)) paths.add(m[1]);
  for (const line of source.split('\n')) { const m = line.match(/\{\s*path:\s*'(\/[^']*)'/); if (m && !line.includes('redirect') && !m[1].includes('*')) paths.add(m[1]); }
  const skip = new Set(['/offerte', '/afspraak', '/wachtwoord-instellen', '/beheer/koppelingen/google-drive/terug', '/beheer/koppelingen/visma/terug', '/koppelen', '/eerste-start', '/inloggen']);
  for (const route of [...paths].filter((p) => !p.includes(':') && !skip.has(p))) {
    await sleep(PACE);
    take();
    await page.goto(`${SPA_ORIGIN}/app${route}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(400);
    const f = await facts();
    let e = take();
    if (e.api.some((l) => l.endsWith(' 429'))) { await sleep(61000); await page.goto(`${SPA_ORIGIN}/app${route}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {}); f.path = (await facts()).path; e = take(); }
    out.sweep.push({ route, landed: f.path, h1: f.h1, ...e });
    process.stderr.write(`${role} sweep ${route} -> ${f.path}\n`);
  }
}
fs.writeFileSync(`/tmp/flowrun/p6pl/clicks-${role}-${width}${mode === 'sweep' ? '-sweep' : ''}.json`, JSON.stringify(out, null, 1));
await browser.close();
console.log('done', role, width, out.menu.length, 'menu items', out.sweep.length, 'sweep');
