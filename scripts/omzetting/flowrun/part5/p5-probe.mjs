// Debug: open a route, click buttons in order (args "text" or "text#n"), dump visible dialog/inputs.
import { chromium, pageAs, open } from './p5-lib.mjs';
const [role, route, ...clicks] = process.argv.slice(2);
const browser = await chromium.launch();
const { page } = await pageAs(browser, role);
await open(page, route);
for (const spec of clicks) {
  const [text, n] = spec.split('#');
  await page.getByRole('button', { name: text }).nth(Number(n || 0)).click({ timeout: 5000 }).catch((e) => console.log('click fail', spec, String(e.message).slice(0, 80)));
  await page.waitForTimeout(800);
}
const info = await page.evaluate(() => {
  const root = document.querySelector('[role=dialog], dialog[open]') || document.querySelector('main') || document.body;
  return {
    dialog: !!document.querySelector('[role=dialog], dialog[open]'),
    text: root.innerText.replace(/\s+/g, ' ').slice(0, 600),
    fields: [...root.querySelectorAll('input,select,textarea')].filter((b) => b.offsetParent).map((b) => `${b.tagName}:${b.type}:${b.labels?.[0]?.textContent.trim() || b.getAttribute('aria-label') || b.name || b.id}`),
    buttons: [...root.querySelectorAll('button')].filter((b) => b.offsetParent).map((b) => b.textContent.trim().replace(/\s+/g, ' ').slice(0, 30)),
  };
});
console.log(JSON.stringify(info, null, 1));
await browser.close();
