// Part 6 webshop: checkout effects of shipping methods and free-shipping threshold: same carts on both shops, options + totals per country.
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, field, inputs, wait } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const out = { old: {}, new: {} };
const carts = { small: [['DRIP-PIN', 1]], big: [['DRIP-PIN', 12]], mixed: [['DRIP-PIN', 2], ['CAB-7', 1]] };
for (const [side, base] of [['old', OLD], ['new', NEWSHOP]]) {
  for (const [name, lines] of Object.entries(carts)) {
    for (const country of ['NL', 'BE', 'DE']) {
      const s = shopClient(base);
      for (const [code, qty] of lines) await s.submit('/winkelwagen/', { action: 'add', code, qty: String(qty) });
      const co = await s.page('/afrekenen/?gast=1');
      const formHtml = (co.html.match(/<form[^>]*method="post"[\s\S]*?<\/form>/g) || []).find((x) => /shippingMethod/.test(x)) || '';
      const upd = await s.submit('/afrekenen/', { ...inputs(formHtml), action: 'update', guest: 'ja', country, shippingMethod: 'dpd', expectedTotal: field(co.html, 'expectedTotal'), orderKey: field(co.html, 'orderKey') });
      const html = upd.status === 200 ? upd.html : co.html;
      const options = [...html.matchAll(/<label[^>]*>\s*<input[^>]*name="shippingMethod"[^>]*value="([^"]+)"[\s\S]*?<\/label>/g)].map((m) => `${m[1]}:${strip(m[0]).slice(0, 80)}`);
      const total = strip(html).match(/Totaal incl\. btw[^€]*€\s?[\d.,]+/)?.[0];
      out[side][`${name}-${country}`] = { status: upd.status, options, total };
    }
  }
}
for (const key of Object.keys(out.old)) console.log(key, '\n  old', JSON.stringify(out.old[key]), '\n  new', JSON.stringify(out.new[key]));
fs.writeFileSync('/tmp/p6web/ship-result.json', JSON.stringify(out, null, 1));
