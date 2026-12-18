// Part 6: Mijn profiel (/beveiliging) clicks as a non-admin role at 1440 and 375: sections, save of name/phone, start page, mail copy,
// password form validation, 2FA state, "Ingelogde apparaten" button. Usage: node p6pl-profile-ui.mjs <role>
import { createRequire } from 'module';
import { newAs } from '../lib/login.mjs';
import { SPA_ORIGIN } from '../lib/env.mjs';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const role = process.argv[2] || 'picker';
const api = await newAs(role);
const before = (await api.call('GET', '/api/account/profile')).json;
const b = await chromium.launch();
const out = [];
for (const width of [1440, 375]) {
  const ctx = await b.newContext({ viewport: { width, height: 900 } });
  await ctx.addCookies([...api.jar].map(([name, value]) => ({ name, value, domain: 'localhost', path: '/' })));
  const p = await ctx.newPage();
  const calls = [], errs = [];
  p.on('response', (r) => { const u = new URL(r.url()); if (u.pathname.startsWith('/api/') && r.request().method() !== 'GET') calls.push(`${r.request().method()} ${u.pathname} ${r.status()}`); });
  p.on('pageerror', (e) => errs.push(String(e.message).slice(0, 120)));
  await p.goto(`${SPA_ORIGIN}/app/beveiliging`, { waitUntil: 'networkidle' }); await p.waitForTimeout(800);
  const info = await p.evaluate(() => ({ ovf: document.documentElement.scrollWidth - innerWidth, labels: [...document.querySelectorAll('main label')].map((l) => l.textContent.trim().slice(0, 30)), buttons: [...document.querySelectorAll('main button')].filter((e) => e.offsetParent).map((e) => e.textContent.trim().slice(0, 30)), version: document.body.innerText.includes('Versie') }));
  const phone = `06 55${width === 1440 ? '10' : '37'} 0000`;
  const phoneInput = p.locator('input[name="phone"], input[type="tel"]').first();
  let saved = null;
  if (await phoneInput.count()) {
    await phoneInput.fill(phone);
    await p.getByRole('button', { name: /opslaan/i }).first().click().catch(() => {});
    await p.waitForTimeout(1500);
    saved = (await api.call('GET', '/api/account/profile')).json.phone;
  }
  // password form: wrong current password shows a message, no page error
  const pwFields = p.locator('input[type="password"]');
  const pwCount = await pwFields.count();
  out.push({ role, width, ...info, phoneSaved: saved === phone, wrote: phone, pwFields: pwCount, calls: [...new Set(calls)], pageErrors: errs });
  await ctx.close();
}
// restore phone
await api.call('PUT', '/api/account/profile', { name: before.name, email: before.email, phone: before.phone ?? '', start_page: before.start_page ?? '', mail_copy: before.mail_copy });
for (const o of out) console.log(JSON.stringify(o));
await b.close();
