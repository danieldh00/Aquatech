// Part 6 UI exploration: dump visible buttons/inputs of orderpick screens as picker.
import { chromium, pageAs, open } from '../part5/p5-lib.mjs';
const browser = await chromium.launch();
const { page, events } = await pageAs(browser, 'picker');
for (const route of ['/orderpick', '/orderpick/ontvangen', '/orderpick/tellen']) {
  events.reset(); await open(page, route);
  const info = await page.evaluate(() => ({ h1: document.querySelector('h1')?.textContent?.trim(), buttons: [...document.querySelectorAll('button,a.button,[role=tab],a')].filter((b) => b.offsetParent).map((b) => (b.textContent || b.getAttribute('aria-label') || '').trim().slice(0, 40)).filter(Boolean).slice(0, 40), inputs: [...document.querySelectorAll('input,select,textarea')].filter((b) => b.offsetParent).map((b) => b.name || b.id || b.placeholder).slice(0, 15), overflow: document.documentElement.scrollWidth > innerWidth + 1, url: location.pathname }));
  console.log(route, JSON.stringify(info), 'api', events.api.map((a) => a.m + a.s).join(','), 'err', events.errors.join('|'));
}
await browser.close();
