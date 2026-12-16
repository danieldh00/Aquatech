import { chromium, pageAs, open } from '../part5/p5-lib.mjs';
const browser = await chromium.launch();
const { page } = await pageAs(browser, 'klant1'); await page.setViewportSize({ width: 375, height: 800 });
await open(page, '/portaal');
console.log(JSON.stringify(await page.evaluate(() => { const pg = document.querySelector('.pt-page'); const out = []; for (const c of pg.children) { const old = c.style.width; c.style.width = 'min-content'; const w = Math.round(c.getBoundingClientRect().width); c.style.width = old; let worst = null; for (const d of c.querySelectorAll('*')) { const o = d.style.width; d.style.width = 'min-content'; const dw = Math.round(d.getBoundingClientRect().width); d.style.width = o; if (!worst || dw > worst.w) worst = { w: dw, el: d.tagName + '.' + String(d.className).slice(0, 40) + ' ' + (d.textContent || '').trim().slice(0, 30) }; } out.push({ child: c.tagName + '.' + c.className, minContent: w, worst }); } return out; }), null, 1));
await browser.close(); process.exit(0);
