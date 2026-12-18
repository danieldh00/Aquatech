// Part 6: sweep of picker and klant screens on the new SPA at 1440 and 375: page errors, 4xx/5xx, horizontal overflow, controls hidden or covered.
import { chromium, pageAs, open, summary } from '../part5/p5-lib.mjs';
import { as, call, db } from './p6op-lib.mjs';
import fs from 'fs';
const adm = await as('beheerder');
const oc = await call(adm.n, 'GET', '/api/stock-counts/open');
if (!oc.json?.data) { const r = await call(adm.n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: new Date().toISOString().slice(0, 10), locations: ['Magazijn A1', 'Magazijn A2'], note: 'p6op ui' }); console.log('count start', r.status); }
const IO = '48681a15-30c5-40b7-932e-c920ee9785e4';
const k1woId = '0277821a-3a73-45b9-8e45-d366312d2604';
const klantQ = '082fa3db-9212-4404-8935-faaeeac5bb86';
const plan = {
  picker: ['/orderpick', '/orderpick/ontvangen', `/orderpick/ontvangen/${IO}`, '/orderpick/tellen'],
  klant1: ['/portaal', `/portaal/offertes/${klantQ}`, `/portaal#wo=${k1woId}`, '/portaal#melden', '/portaal/locaties/l-676f99436dd2edf9', '/orderpick', '/werkorders'],
};
const results = {};
const browser = await chromium.launch();
for (const [role, routes] of Object.entries(plan)) {
  for (const [w, h] of [[1440, 900], [375, 800]]) {
    const { page, events, context } = await pageAs(browser, role); await page.setViewportSize({ width: w, height: h });
    for (const route of routes) {
      events.reset(); await open(page, route);
      const info = await page.evaluate(() => {
        const vis = [...document.querySelectorAll('main button, main a, main input, main select, main textarea')].filter((b) => b.offsetParent);
        const covered = vis.filter((b) => { const r = b.getBoundingClientRect(); if (r.width === 0 || r.height === 0 || r.bottom < 0 || r.top > innerHeight) return false; const el = document.elementFromPoint(Math.min(Math.max(r.left + r.width / 2, 0), innerWidth - 1), Math.min(Math.max(r.top + r.height / 2, 0), innerHeight - 1)); return el && !(b === el || b.contains(el) || el.contains(b)); }).map((b) => (b.textContent || b.name || '').trim().slice(0, 25));
        const small = vis.filter((b) => { const r = b.getBoundingClientRect(); return r.width > 0 && (r.height < 24 || r.width < 24) && b.tagName !== 'A'; }).length;
        return { h1: document.querySelector('h1')?.textContent?.trim(), path: location.pathname + location.hash, overflow: document.documentElement.scrollWidth - innerWidth, controls: vis.length, covered, smallTargets: small, text: (document.querySelector('main')?.innerText || '').length };
      });
      const bad = events.api.filter((c) => c.s >= 400).map((c) => `${c.m} ${c.p.split('?')[0]} ${c.s}`);
      const key = `${role}@${w} ${route}`; results[key] = { ...info, bad, errors: events.errors, console: events.console };
      console.log(key, JSON.stringify({ h1: info.h1, ov: info.overflow, ctl: info.controls, cov: info.covered, small: info.smallTargets, bad, err: events.errors, con: events.console }));
    }
    await context.close();
  }
}
fs.writeFileSync('/tmp/flowrun/p6op-ui6.json', JSON.stringify(results, null, 1));
await browser.close(); process.exit(0);
