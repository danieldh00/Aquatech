import { chromium, pageAs, open, summary } from '../part5/p5-lib.mjs';
import { verdict, db } from './p6op-lib.mjs';
import fs from 'fs';
const NID = JSON.parse(fs.readFileSync('/tmp/flowrun/p6op-orders.json')).new.id;
const browser = await chromium.launch();
const { page, events } = await pageAs(browser, 'picker'); await page.setViewportSize({ width: 375, height: 800 });
events.reset(); await open(page, '/orderpick/' + NID);
const txt = async () => (await page.innerText('main')).replace(/\n+/g, ' | ').slice(0, 260);
await page.getByRole('button', { name: /Picken starten/ }).click().catch((e) => console.log('start fail', e.message.slice(0, 80)));
await page.waitForTimeout(500);
console.log('after start', await txt(), summary(events));
const scan = page.locator('input[placeholder*="Scan"]').first();
const step = async (code) => {
  await scan.fill(code); await scan.press('Enter'); await page.waitForTimeout(400);
  const ok = page.getByRole('button', { name: /^OK$/ }); if (await ok.count()) await ok.first().click().catch(() => {});
  await page.waitForTimeout(500); console.log('step', code, '->', await txt());
};
await step('VAL-24V');
const dump=async()=>console.log('buttons now',await page.evaluate(() => [...document.querySelectorAll('main button')].filter((b) => b.offsetParent).map((b) => b.textContent.trim().slice(0, 40) + (b.disabled ? '(disabled)' : ''))));await dump();
// wrong code
await scan.fill('NOPE-123').catch(() => {}); await scan.press('Enter').catch(() => {}); await page.waitForTimeout(400); console.log('wrong scan ->', (await txt()).slice(0, 160));
const miss = page.getByRole('button', { name: /zzzzzz/ }); const _m = page.getByRole('button', { name: /Niet aanwezig/ }); if (await miss.count()) { await miss.first().click(); await page.waitForTimeout(600); console.log('niet aanwezig ->', await txt()); }
console.log('buttons', await page.evaluate(() => [...document.querySelectorAll('main button')].filter((b) => b.offsetParent).map((b) => b.textContent.trim().slice(0, 30) + (b.disabled ? '(disabled)' : ''))));
const fin = page.getByRole('button', { name: /Order gepickt|Afronden|Klaar|Verzend/i }); console.log('finish buttons', await fin.count());
if (await fin.count()) { await fin.first().click(); await page.waitForTimeout(1500); console.log('after finish', await txt(), summary(events)); }
const sh = await db.all("select count(*) from hub.web_order_shipments where web_order_id=$1", [NID]); console.log('shipments in db', sh[0].count);
const lines = await db.all("select l.code, coalesce((select sum(qty) from hub.web_order_shipment_lines sl join hub.web_order_shipments s on s.id=sl.shipment_id where sl.web_order_line_id=l.id),0) shipped, l.qty from hub.web_order_lines l where l.web_order_id=$1 order by position", [NID]); console.log(JSON.stringify(lines));
console.log('overflow', await page.evaluate(() => document.documentElement.scrollWidth - innerWidth));
await page.screenshot({ path: '/tmp/flowrun/p6op-pick375.png' });
await browser.close(); process.exit(0);
