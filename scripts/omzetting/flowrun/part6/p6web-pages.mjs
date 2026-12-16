// Part 6 webshop: every shop page route on both shops (old hub shop :3310 vs Node shop on the new API :3311), anonymous and as a logged-in customer.
// Compares status, redirect, content type, title, h1, form/action list, and text token recall of the old page in the new page.
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, customer, wait } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/&[a-z]+;/g, ' ').replace(/\s+/g, ' ');
const tokens = (t) => new Set((t.toLowerCase().match(/[a-zà-ÿ0-9][a-zà-ÿ0-9.,\-]*/g) || []).filter((x) => x.length > 3));
const recall = (a, b) => { const A = tokens(a), B = tokens(b); const miss = [...A].filter((x) => !B.has(x)); return { r: A.size ? 1 - miss.length / A.size : 1, miss: miss.slice(0, 8) }; };
const KNOWN = { cat: 'beregening', group: 'beregening', product: 'stuurkabel-7-aderig-ondergronds-cab-7', pack: null };
const oldShop = shopClient(OLD), newShop = shopClient(NEWSHOP);
const klant = { old: await customer('old', 'pg'), new: await customer('new', 'pg') };
// discover slugs on the old and new home pages
const slugs = async (shop) => { const home = await shop.page('/'); return { cat: home.html.match(/href="[^"]*categorie\/([^"\/]+)\//)?.[1], group: home.html.match(/href="[^"]*groep\/([^"\/]+)\//)?.[1], product: home.html.match(/href="[^"]*product\/([^"\/]+)\//)?.[1] }; };
const sOld = await slugs(oldShop), sNew = await slugs(newShop);
console.log('slugs', sOld, sNew);
const routes = (s) => [
  '/', '/robots.txt', '/sitemap.xml', '/llms.txt', '/productfeed.xml', '/contact/', '/over-ons/', '/pagina/algemene-voorwaarden/', '/pagina/privacyverklaring/', '/pagina/retourbeleid/', '/pagina/cookieverklaring/', '/pagina/onbekend/',
  `/categorie/${s.cat}/`, `/groep/${s.group}/`, `/product/${s.product}/`, '/zoeken/?q=kabel', '/zoeken/suggesties/?q=kab', '/zoeken/?q=zzzzqq',
  '/inloggen/', '/registreren/', '/wachtwoord-vergeten/', '/wachtwoord-herstellen/', '/e-mail-bevestigen/', '/winkelwagen/', '/afrekenen/', '/planner/', '/groothandel/', '/btw/', '/btw/excl/', '/account/', '/bestellingen/',
  '/assets/aquatechshop-logo.png', '/media/00000000-0000-4000-8000-000000000000', '/artikelfoto/00000000-0000-4000-8000-000000000000', '/bestelling/00000000-0000-4000-8000-000000000000/',
];
const rows = [];
for (const mode of ['anon', 'klant']) {
  const clients = mode === 'anon' ? { old: shopClient(OLD), new: shopClient(NEWSHOP) } : { old: klant.old.shop, new: klant.new.shop };
  const ro = routes(sOld), rn = routes(sNew);
  for (let i = 0; i < ro.length; i++) {
    const a = await clients.old.page(ro[i]); const b = await clients.new.page(rn[i]);
    const ta = strip(a.html), tb = strip(b.html);
    const rc = recall(ta, tb);
    const title = (h) => h.match(/<title>([^<]*)/)?.[1]?.trim() || '';
    const h1 = (h) => strip(h.match(/<h1[^>]*>([\s\S]*?)<\/h1>/)?.[1] || '');
    const forms = (h) => [...h.matchAll(/<form[^>]*action="([^"]*)"/g)].map((m) => m[1]).sort().join(',');
    const row = { mode, route: ro[i], old: [a.status, a.location], new: [b.status, b.location], ctOld: a.headers.get('content-type')?.split(';')[0], ctNew: b.headers.get('content-type')?.split(';')[0], titleSame: title(a.html) === title(b.html), h1Old: h1(a.html).slice(0, 50), h1New: h1(b.html).slice(0, 50), formsSame: forms(a.html) === forms(b.html), formsOld: forms(a.html).slice(0, 80), formsNew: forms(b.html).slice(0, 80), recall: Number(rc.r.toFixed(2)), miss: rc.miss };
    rows.push(row);
    const flag = row.old[0] !== row.new[0] || row.recall < 0.85 || !row.formsSame || row.ctOld !== row.ctNew ? '  <<<' : '';
    console.log(`${mode} ${ro[i]} old ${a.status}${a.location ? '>' + a.location : ''} new ${b.status}${b.location ? '>' + b.location : ''} recall ${row.recall} forms ${row.formsSame} ct ${row.ctOld}/${row.ctNew}${flag}${flag ? ' ' + JSON.stringify([row.miss, row.formsOld, row.formsNew]).slice(0, 200) : ''}`);
  }
}
fs.writeFileSync('/tmp/p6web/pages-result.json', JSON.stringify(rows, null, 1));
