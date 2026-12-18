// Old app pages at 375/1440 as klant1 and picker (cookies from the API login).
import { chromium } from '../part5/p5-lib.mjs';
import { oldAs } from '../lib/login.mjs';
import { OLD_BASE } from '../lib/env.mjs';
const browser = await chromium.launch();
for (const [role, routes] of [['klant1', ['portaal/', 'portaal/?herinnering=x']], ['picker', ['orderpick/', 'orderpick/#ontvangst', 'orderpick/#tellen']]]) {
  const c = await oldAs(role);
  for (const [w, h] of [[1440, 900], [375, 800]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    await ctx.addCookies([...c.jar].map(([name, value]) => ({ name, value, url: OLD_BASE + '/' })));
    const page = await ctx.newPage(); const errs = [], bad = [];
    page.on('pageerror', (e) => errs.push(e.message.slice(0, 100))); page.on('response', (r) => { if (r.status() >= 400 && r.url().includes('/api/')) bad.push(r.request().method() + ' ' + new URL(r.url()).pathname + ' ' + r.status()); });
    for (const route of routes) {
      bad.length = 0; errs.length = 0;
      await page.goto(OLD_BASE + '/' + route, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {}); await page.waitForTimeout(500);
      const info = await page.evaluate(() => ({ h1: document.querySelector('h1')?.textContent?.trim().slice(0, 40), overflow: document.documentElement.scrollWidth - innerWidth, controls: [...document.querySelectorAll('button,input,a')].filter((b) => b.offsetParent).length, url: location.pathname + location.hash }));
      console.log(`old ${role}@${w} ${route}`, JSON.stringify(info), 'bad', bad.join(','), 'err', errs.join('|'));
    }
    await ctx.close();
  }
}
await browser.close(); process.exit(0);
