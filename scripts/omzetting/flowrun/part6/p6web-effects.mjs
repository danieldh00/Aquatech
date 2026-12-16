// Part 6 webshop: effect of settings on the checkout: DPD price change, extra carrier enabled (pickup label/own transport), business category discount for an approved business customer.
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, wait, oldMain, new8010, field, inputs, db } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const old = await oldMain(); const n = await new8010();
const out = {};
const optionsOf = async (base) => {
  const s = shopClient(base); await s.submit('/winkelwagen/', { action: 'add', code: 'DRIP-PIN', qty: '1' });
  const co = await s.page('/afrekenen/?gast=1');
  return [...co.html.matchAll(/<label[^>]*>\s*<input[^>]*name="shippingMethod"[^>]*value="([^"]+)"[\s\S]*?<\/label>/g)].map((m) => `${m[1]}:${strip(m[0]).slice(0, 70)}`);
};
// 1. DPD price + eigen transport on
const oldShip = (await old.call('GET', '/api/admin/settings')).json.settings.shopShipping.value;
const newShip = (await n.call('GET', '/api/webshop/shipping')).json.shipping;
out.before = { old: await optionsOf(OLD), new: await optionsOf(NEWSHOP) };
const o2 = structuredClone(oldShip); o2.dpd.zones[0].tiers[0].price = 7.45; o2.eigen.enabled = true; o2.eigen.label = 'Eigen vervoer p6web';
const n2 = structuredClone(newShip); n2.carriers.dpd.zones[0].tiers[0].price_cents = 745; n2.carriers.eigen.enabled = true; n2.carriers.eigen.label = 'Eigen vervoer p6web';
out.put = [(await old.call('PUT', '/api/admin/settings', { shopShipping: o2 })).status, (await n.call('PUT', '/api/webshop/shipping', n2)).status];
out.eigenZones = [JSON.stringify(oldShip.eigen?.zones?.map((z) => z.country)), JSON.stringify(newShip.carriers.eigen?.zones?.map((z) => z.country))];
await wait(31000); // shop catalog caches (30 s)
out.after = { old: await optionsOf(OLD), new: await optionsOf(NEWSHOP) };
await old.call('PUT', '/api/admin/settings', { shopShipping: oldShip }); await n.call('PUT', '/api/webshop/shipping', newShip);
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/effects-result.json', JSON.stringify(out, null, 1));
