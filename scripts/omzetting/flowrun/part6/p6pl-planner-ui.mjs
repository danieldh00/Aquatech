// Part 6: planner page and Plannen overview per role and width: loads, errors, overflow, visible buttons (review / submit / delete per right).
import { createRequire } from 'module';
import { newAs } from '../lib/login.mjs';
import { SPA_ORIGIN } from '../lib/env.mjs';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const b = await chromium.launch();
const out = [];
for (const role of process.argv.slice(2).length ? process.argv.slice(2) : ['klant1', 'installateur']) {
  const api = await newAs(role);
  for (const width of [1440, 375]) {
    const ctx = await b.newContext({ viewport: { width, height: 900 } });
    await ctx.addCookies([...api.jar].map(([name, value]) => ({ name, value, domain: 'localhost', path: '/' })));
    const p = await ctx.newPage();
    const errs = { api: [], page: [], console: [] };
    p.on('response', (r) => { const u = new URL(r.url()); if (u.pathname.startsWith('/api/') && r.status() >= 400) errs.api.push(`${u.pathname} ${r.status()}`); });
    p.on('pageerror', (e) => errs.page.push(String(e.message).slice(0, 120)));
    p.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errs.console.push(m.text().slice(0, 120)); });
    for (const [label, url] of [['plannen', '/app/plannen'], ['planner', '/app/beregening/'], ['planner-plan', '/app/beregening/?plan=b380bb54-ac4e-4a39-b2c8-1a67b500d4b6']]) {
      errs.api = []; errs.page = []; errs.console = [];
      await p.goto(`${SPA_ORIGIN}${url}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {});
      await p.waitForTimeout(1500);
      const f = await p.evaluate(() => ({ path: location.pathname + location.search, ovf: document.documentElement.scrollWidth - innerWidth, canvas: document.querySelectorAll('canvas').length, rows: document.querySelectorAll('tbody tr, .plan-card').length, buttons: [...document.querySelectorAll('button, a.btn, a.button')].filter((e) => e.offsetParent).map((e) => e.textContent.trim().replace(/\s+/g, ' ').slice(0, 28)).filter(Boolean).slice(0, 40) }));
      out.push({ role, width, label, ...f, api: [...new Set(errs.api)], page: errs.page, console: [...new Set(errs.console)] });
    }
    await ctx.close();
  }
}
for (const o of out) console.log(JSON.stringify(o));
await b.close();
