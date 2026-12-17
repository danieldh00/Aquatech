// Screenshots of the old and the new page at 1440 and 375 px (sandbox only, see README.md): PNG files in /tmp/pix.
const fs = require('node:fs');
const { chromium } = require(process.env.PW);

const OUTPUT_DIR = '/tmp/pix';
const PAGES = [['cat-1', 'categorie/druppelslangen/'], ['cat-2', 'categorie/druppelslangen/?pagina=2'], ['cat-sort-filter', 'categorie/druppelslangen/?voorraad=1&sorteer=prijs-laag&min=20'], ['cat-3', 'categorie/druppelslangen/?pagina=3'], ['group', 'groep/beregening/'], ['group-other', 'groep/pomp-techniek/'], ['cat-empty-other', 'categorie/druppelslang-toebehoren/']];
const VIEWPORTS = [[1440, 900], [375, 800]];
const VARIANTS = [['old', ''], ['new', 'test/']];

/**
 * Takes a full-page screenshot of every page in every viewport, for the old address and the new (test) address.
 * @returns {Promise<void>} Resolves when all screenshots are written.
 */
async function main() {
  fs.mkdirSync(OUTPUT_DIR, { recursive: true });
  const browser = await chromium.launch();
  for (const [width, height] of VIEWPORTS) {
    const context = await browser.newContext({ bypassCSP: true, reducedMotion: 'reduce', viewport: { width, height }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    for (const [name, pagePath] of PAGES) {
      for (const [variant, prefix] of VARIANTS) {
        const response = await page.goto(`http://localhost:8080/${prefix}${pagePath}`, { waitUntil: 'networkidle' });
        await page.screenshot({ path: `${OUTPUT_DIR}/${name}-${width}-${variant}.png`, fullPage: true });
        console.log(name, width, variant, response.status());
      }
    }
    await context.close();
  }
  await browser.close();
}

main();
