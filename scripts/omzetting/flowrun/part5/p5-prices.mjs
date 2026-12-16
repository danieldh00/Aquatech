// Part 5 D1: priceFactors (default factor + rounding) change sale prices of factor articles on both apps; freightSettings; categoryDiscounts.
import { both, verdict, save, short } from './p5.mjs';
import { all, close } from '../lib/db.mjs';
const { o, n } = await both();
const prices = async () => ({
  old: Object.fromEntries((await all("select code, sale_price::float8 p from aquatech.stock_items where price_mode='factor' order by code")).map((r) => [r.code, r.p])),
  new: Object.fromEntries((await all("select a.code, a.sale_price_cents::float8/100 p from hub.articles a where a.price_mode='factor' order by a.code")).map((r) => [r.code, r.p])),
});
const before = await prices();
const oc = (await o('GET', '/api/stock/price-factors')).json.config, nc = (await n('GET', '/api/articles/price-settings')).json;
const ro = await o('PUT', '/api/stock/price-factors', { ...oc, defaultFactor: 2.2, rounding: { mode: 'x.99', direction: 'dichtstbij' } });
const rn = await n('PUT', '/api/articles/price-settings', { default_factor: 2.2, rounding_mode: 'x.99', rounding_direction: 'dichtstbij', categories: [], suppliers: [] });
console.log('put', ro.status, rn.status, 'repriced', short(ro.json?.repriced), short(rn.json?.repriced), short(rn.json?.errors));
const after = await prices();
const codes = Object.keys(before.old).filter((c) => c in before.new);
let moved = 0, equal = 0; const diffs = [];
for (const c of codes) {
  if (after.old[c] !== before.old[c]) moved++;
  if (Math.abs(after.old[c] - after.new[c]) < 0.005) equal++; else diffs.push(`${c} ${after.old[c]} vs ${after.new[c]}`);
}
console.log('codes', codes.length, 'old moved', moved, 'equal after', equal, diffs.slice(0, 6));
const bad1 = await o('PUT', '/api/stock/price-factors', { ...oc, defaultFactor: 99 }), bad2 = await n('PUT', '/api/articles/price-settings', { default_factor: 99, rounding_mode: 'x.99', rounding_direction: 'dichtstbij', categories: [], suppliers: [] });
const bad3 = await o('PUT', '/api/stock/price-factors', { ...oc, rounding: { mode: 'x.77', direction: 'omhoog' } }), bad4 = await n('PUT', '/api/articles/price-settings', { default_factor: 2, rounding_mode: 'x.77', rounding_direction: 'omhoog', categories: [], suppliers: [] });
console.log('bad factor', bad1.status, bad2.status, 'bad mode', bad3.status, bad4.status);
verdict('I069', equal === codes.length && moved > 0 && bad1.status >= 400 && bad2.status >= 400 ? 'same' : 'different', `priceFactors default 1.8->2.2 + x.99: ${moved}/${codes.length} factor articles repriced in old, new equal for ${equal}/${codes.length}${diffs.length ? '; diffs ' + diffs.slice(0, 3).join(', ') : ''}; bad factor ${bad1.status}/${bad2.status}, bad rounding ${bad3.status}/${bad4.status}`);
// restore
await o('PUT', '/api/stock/price-factors', oc);
await n('PUT', '/api/articles/price-settings', { default_factor: 1.8, rounding_mode: nc.rounding_mode, rounding_direction: nc.rounding_direction, categories: [], suppliers: [] });
const back = await prices(); console.log('restored equal', codes.filter((c) => back.old[c] === before.old[c]).length, codes.filter((c) => back.new[c] === before.new[c]).length);

// freight settings
const of = (await o('GET', '/api/stock/freight/settings')).json, nf = (await n('GET', '/api/stock/freight/settings')).json;
const f1 = await o('PUT', '/api/stock/freight/settings', { ...of, defaultPct: 5 }), f2 = await n('PUT', '/api/stock/freight/settings', { ...nf, default_pct: 5 });
const f3 = (await o('GET', '/api/stock/freight/settings')).json.defaultPct, f4 = (await n('GET', '/api/stock/freight/settings')).json.default_pct;
const fb1 = await o('PUT', '/api/stock/freight/settings', { ...of, defaultPct: 500 }), fb2 = await n('PUT', '/api/stock/freight/settings', { ...nf, default_pct: 500 });
console.log('freight', f1.status, f2.status, f3, f4, 'bad', fb1.status, fb2.status, short(f2.json?.errors));
verdict('I070', f1.status === 200 && f2.status === 200 && String(f3) === String(f4) && fb1.status >= 400 && fb2.status >= 400 ? 'present' : 'different', `freightSettings defaultPct 3->5 read back old ${f3} new ${f4}; 500% refused ${fb1.status}/${fb2.status}. Effect on receipts not run here`);
await o('PUT', '/api/stock/freight/settings', of); await n('PUT', '/api/stock/freight/settings', nf);
save('settings.json'); await close(); process.exit(0);
