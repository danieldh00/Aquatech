// Lists visible buttons/inputs of routes (debug helper).
import { chromium, pageAs, open } from './p5-lib.mjs';
const browser = await chromium.launch();
const { page } = await pageAs(browser, process.argv[2]);
for (const route of process.argv.slice(3)) {
  await open(page, route);
  const info = await page.evaluate(() => ({
    url: location.pathname,
    h1: document.querySelector('h1')?.textContent.trim(),
    buttons: [...document.querySelectorAll('main button, main a[role=button], main [role=tab], dialog button')].filter((b) => b.offsetParent).map((b) => (b.textContent || b.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 40)).filter(Boolean),
    inputs: [...document.querySelectorAll('input,select,textarea')].filter((b) => b.offsetParent).map((b) => (b.getAttribute('aria-label') || b.name || b.placeholder || b.id || b.type)).slice(0, 15),
  }));
  console.log(route, JSON.stringify(info));
}
await browser.close();
