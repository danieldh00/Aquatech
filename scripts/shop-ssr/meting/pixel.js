// Screenshots of the old and the new page at 1440 and 375 px (sandbox only, see README.md): PNG files in /tmp/pix.
const fs = require('node:fs');
const { chromium } = require(process.env.PW);

const OUTPUT_DIR = '/tmp/pix';
// Cart pages marked `true` as third entry use the cart cookie in PIXEL_COOKIE (value of aquatech_winkelwagen); account pages
// marked 'session' use the login cookie in PIXEL_SESSION (value of aquatech_session of a shop customer), 'both' uses both.
// The order pages need the id of an order of that customer in PIXEL_ORDER.
// Set PIXEL_ONLY=search to measure only the pages whose name starts with it; PIXEL_REAL=1 compares with the real address (switch on, proxy routes it).
const PAGES = [['home', ''], ['home-sent', '?aanvraag=ja'], ['home-failed', '?aanvraag=fout'], ['cat-1', 'categorie/druppelslangen/'], ['cat-2', 'categorie/druppelslangen/?pagina=2'], ['cat-sort-filter', 'categorie/druppelslangen/?voorraad=1&sorteer=prijs-laag&min=20'], ['cat-3', 'categorie/druppelslangen/?pagina=3'], ['group', 'groep/beregening/'], ['group-other', 'groep/pomp-techniek/'], ['cat-empty-other', 'categorie/druppelslang-toebehoren/'], ['search-none', 'zoeken/'], ['search-results', 'zoeken/?q=Testartikel'], ['search-stock', 'zoeken/?q=Testartikel&voorraad=1'], ['search-many', 'zoeken/?q=PX'], ['search-empty', 'zoeken/?q=xqzvbnm'], ['search-widened', 'zoeken/?q=druplaars'], ['cms-about', 'over-ons/'], ['cms-page', 'pagina/verzenden/'], ['cms-kb', 'kennisbank/'], ['cms-kb-rubriek', 'kennisbank/tips/'], ['cms-kb-article', 'kennisbank/tips/beregening-tips/'], ['cms-kb-handleiding', 'kennisbank/tips/handleiding-klep/'], ['cms-advice', 'advies/'], ['cms-landing', 'advies/beregening-hulp/'], ['cms-kb-empty-rubriek', 'kennisbank/installatiegidsen/'], ['cms-404', 'kennisbank/tips/bestaat-niet/'], ['cms-404-page', 'pagina/bestaat-niet/'], ['cart-full', 'winkelwagen/', true], ['cart-empty', 'winkelwagen/'], ['cart-plan', 'winkelwagen/?plan=2&niet=PX-9,PX-10&eenheid=PX-11', true], ['cart-reordered', 'winkelwagen/?opnieuw=1&niet=PX-9', true], ['cart-full-notice', 'winkelwagen/?vol=1', true], ['cart-quote-sent', 'winkelwagen/?offerte=ja', true], ['account-login', 'inloggen/'], ['account-login-next', 'inloggen/?volgende=afrekenen'], ['account-register', 'registreren/'], ['account-register-next', 'registreren/?volgende=afrekenen'], ['account-forgot', 'wachtwoord-vergeten/'], ['account-reset', 'wachtwoord-herstellen/'], ['account-reset-link', 'wachtwoord-herstellen/?token=abc&email=a%40b.nl'], ['account-verify', 'e-mail-bevestigen/'], ['account-verify-link', 'e-mail-bevestigen/?id=x&exp=1&sig=y'], ['account-home', 'account/', 'session'], ['account-home-requested', 'account/?aangevraagd=1', 'session'], ['account-home-sent', 'account/?bevestiging=ja', 'session'], ['account-orders', 'bestellingen/', 'session'], ['account-lists', 'account/projectlijsten/', 'session'], ['account-quotes', 'account/offertes/', 'session'], ['contact', 'contact/'], ['contact-sent', 'contact/?verstuurd=1'], ['wholesale', 'groothandel/', 'session'], ['checkout-wall', 'afrekenen/', true], ['checkout-customer', 'afrekenen/', 'both'], ['order-thanks', `bestelling/${process.env.PIXEL_ORDER ?? 'x'}/?bedankt=1`, 'session'], ['order', `bestelling/${process.env.PIXEL_ORDER ?? 'x'}/`, 'session'], ['order-guest-no-access', `bestelling/${process.env.PIXEL_ORDER ?? 'x'}/`, true], ['planner', 'planner/?account=1']];
const VIEWPORTS = [[1440, 900], [375, 800]];
const VARIANTS = process.env.PIXEL_REAL ? [['old', ''], ['new', '']] : [['old', ''], ['new', 'test/']];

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
    for (const [name, pagePath, withCart] of PAGES.filter(([name]) => name.startsWith(process.env.PIXEL_ONLY ?? ''))) {
      await context.clearCookies();
      if ((withCart === 'session' || withCart === 'both') && process.env.PIXEL_SESSION) await context.addCookies([{ name: 'aquatech_session', value: process.env.PIXEL_SESSION, domain: 'localhost', path: '/' }]);
      if ((withCart === true || withCart === 'both') && process.env.PIXEL_COOKIE) await context.addCookies([{ name: 'aquatech_winkelwagen', value: process.env.PIXEL_COOKIE, domain: 'localhost', path: '/' }]);
      for (const [variant, prefix] of VARIANTS) {
        const target = `http://localhost:${variant === 'new' && process.env.PIXEL_REAL ? '8081' : '8080'}/${prefix}${pagePath}`;
        // Warm-up visit per address: the first render of an origin in a fresh context paints select text 1 px differently (false diff).
        await page.goto(target, { waitUntil: 'networkidle' });
        const response = await page.goto(target, { waitUntil: 'networkidle' });
        await page.screenshot({ path: `${OUTPUT_DIR}/${name}-${width}-${variant}.png`, fullPage: true });
        console.log(name, width, variant, response.status());
      }
    }
    await context.close();
  }
  await browser.close();
}

main();
