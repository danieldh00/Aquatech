import { chromium, pageAs, open } from '../part5/p5-lib.mjs';
const browser = await chromium.launch();
const { page } = await pageAs(browser, 'klant1'); await page.setViewportSize({ width: 375, height: 800 });
await open(page, '/portaal');
const r = await page.evaluate(() => {
  const out = []; const w = innerWidth;
  for (const el of document.querySelectorAll('body *')) { const b = el.getBoundingClientRect(); if (b.right > w + 2 && b.width > 0 && getComputedStyle(el).position !== 'fixed') out.push({ tag: el.tagName, cls: String(el.className).slice(0, 60), right: Math.round(b.right), width: Math.round(b.width), text: (el.textContent || '').trim().slice(0, 30) }); }
  return { docW: document.documentElement.scrollWidth, items: out.slice(0, 12), count: out.length };
});
console.log(JSON.stringify(r, null, 1));
// which top-level ancestors
const anc = await page.evaluate(() => { const el = [...document.querySelectorAll('body *')].find((e) => e.getBoundingClientRect().right > innerWidth + 100); const chain = []; let n = el; while (n && n !== document.body) { chain.push(n.tagName + '.' + String(n.className).slice(0, 40) + ' w=' + Math.round(n.getBoundingClientRect().width)); n = n.parentElement; } return chain; });
console.log(anc);
const cov = await page.evaluate(() => [...document.querySelectorAll('main button, main a')].filter((b) => b.offsetParent && /Storing|Details/.test(b.textContent)).slice(0, 3).map((b) => { const r = b.getBoundingClientRect(); const el = document.elementFromPoint(Math.min(r.left + r.width / 2, innerWidth - 1), Math.min(r.top + r.height / 2, innerHeight - 1)); return { text: b.textContent.trim().slice(0, 30), rect: [Math.round(r.left), Math.round(r.top), Math.round(r.width)], over: el ? el.tagName + '.' + String(el.className).slice(0, 40) + ' ' + (el.textContent || '').trim().slice(0, 30) : null }; }));
console.log(JSON.stringify(cov));
await browser.close(); process.exit(0);
