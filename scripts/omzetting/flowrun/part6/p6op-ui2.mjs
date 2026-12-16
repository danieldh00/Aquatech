import { chromium, pageAs, open } from '../part5/p5-lib.mjs';
import { as as apiAs, call, db } from './p6op-lib.mjs';
const NID = JSON.parse((await import('fs')).readFileSync('/tmp/flowrun/p6op-orders.json')).new.id;
const browser = await chromium.launch();
for (const [w, h] of [[1440, 900], [375, 800]]) {
  const { page, events, context } = await pageAs(browser, 'picker'); await page.setViewportSize({ width: w, height: h });
  events.reset(); await open(page, '/orderpick/' + NID);
  const info = await page.evaluate(() => ({ h1: document.querySelector('h1')?.textContent?.trim(), body: document.querySelector('main')?.innerText?.slice(0, 700), buttons: [...document.querySelectorAll('main button, main a, main input')].filter((b) => b.offsetParent).map((b) => (b.textContent || b.placeholder || b.name || '').trim().slice(0, 40)).slice(0, 40), overflow: document.documentElement.scrollWidth - innerWidth }));
  console.log(w, JSON.stringify(info), 'api', events.api.map((a) => a.m + a.s).join(','), 'err', events.errors.join('|'));
  await context.close();
}
await browser.close(); process.exit(0);
