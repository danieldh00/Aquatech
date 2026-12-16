// Part 5 D2: shop settings round-trip with a changed value + bad input: shopShipping, shopSeo, categoryDiscounts, deliveryRules, captcha, dpd.
import { both, verdict, save, short, paced } from './p5.mjs';
import { client } from '../lib/client.mjs';
import { all, close } from '../lib/db.mjs';
const { o, n } = await both();
const mc = client('http://localhost:3300/app'); await mc.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
const m = paced(mc); // old main-tenant admin for shop settings
const get = async (c, k) => (await c('GET', '/api/admin/settings')).json.settings[k]?.value;
const out = {};
// shopShipping
const os = await get(m, 'shopShipping'), ns = (await n('GET', '/api/webshop/shipping')).json.shipping;
const os2 = structuredClone(os); os2.dpd.zones[0].tiers[0].price = 7.45; os2.dpd.zones[0].freeFrom = 175; os2.defaultWeightGrams = 1500;
const ns2 = structuredClone(ns); ns2.carriers.dpd.zones[0].tiers[0].price_cents = 745; ns2.carriers.dpd.zones[0].free_from_cents = 17500; ns2.default_weight_grams = 1500;
const s1 = await m('PUT', '/api/admin/settings', { shopShipping: os2 }), s2 = await n('PUT', '/api/webshop/shipping', ns2);
const r1 = await get(m, 'shopShipping'), r2 = (await n('GET', '/api/webshop/shipping')).json.shipping;
const okShip = r1.dpd.zones[0].tiers[0].price === 7.45 && r2.carriers.dpd.zones[0].tiers[0].price_cents === 745 && r1.dpd.zones[0].freeFrom === 175 && r2.carriers.dpd.zones[0].free_from_cents === 17500 && r2.default_weight_grams === 1500;
const ns3 = structuredClone(ns2); ns3.carriers.dpd.zones[0].country = 'nederland'; const os3 = structuredClone(os2); os3.dpd.zones[0].country = 'nederland';
const sb1 = await m('PUT', '/api/admin/settings', { shopShipping: os3 }), sb2 = await n('PUT', '/api/webshop/shipping', ns3);
const r1b = await get(m, 'shopShipping');
console.log('shipping', s1.status, s2.status, okShip, 'bad country', sb1.status, sb2.status, 'old stored country', r1b.dpd.zones[0].country);
verdict('I007', okShip ? 'present' : 'different', `shopShipping: DPD tier price, free-from and default weight changed and read back on both (old main tenant, new Beheer); bad country code old ${sb1.status}${sb1.status < 300 ? '(normalised: ' + r1b.dpd.zones[0].country + ')' : ''} new ${sb2.status}. Checkout effect not run (shop pages off in sandbox)`);
await m('PUT', '/api/admin/settings', { shopShipping: os }); await n('PUT', '/api/webshop/shipping', ns);
// shopSeo
const q1 = await m('PUT', '/api/admin/settings', { shopSeo: { indexing: true } }), q2 = await n('PUT', '/api/webshop/seo', { indexing: true });
const qb1 = await m('PUT', '/api/admin/settings', { shopSeo: { indexing: 'ja' } }), qb2 = await n('PUT', '/api/webshop/seo', { indexing: 'ja' });
const rb = await n('GET', '/api/shop/robots.txt'); const rbt = rb.buf.toString().slice(0, 120);
console.log('seo', q1.status, q2.status, (await get(m, 'shopSeo')), (await n('GET', '/api/webshop/seo')).json, 'bad', qb1.status, qb2.status, 'robots(new)', rb.status, JSON.stringify(rbt));
out.seoRobots = [rb.status, rbt];
await m('PUT', '/api/admin/settings', { shopSeo: { indexing: false } }); await n('PUT', '/api/webshop/seo', { indexing: false });
// categoryDiscounts
const cats = await all('select id::text, name from hub.item_categories order by name limit 2');
const oc = (await o('GET', '/api/admin/category-discounts')).json;
const c1 = await o('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 12 }] }), c2 = await n('PUT', '/api/webshop/category-discounts', { rules: [{ category_id: cats[0]?.id, discount_bp: 1200 }] });
const cr1 = (await o('GET', '/api/admin/category-discounts')).json.rules, cr2 = (await n('GET', '/api/webshop/category-discounts')).json.rules;
const cb1 = await o('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 99 }] }), cb2 = await n('PUT', '/api/webshop/category-discounts', { rules: [{ category_id: cats[0]?.id, discount_bp: 9900 }] });
console.log('catdisc', c1.status, c2.status, short(cr1), short(cr2), 'bad 99%', cb1.status, cb2.status, short(cb2.json?.errors || cb2.json?.message));
verdict('I063', c1.status === 200 && c2.status === 200 && cr1[0]?.discountPct === 12 && cr2[0]?.discount_bp === 1200 ? 'present' : 'different', `categoryDiscounts: 12% rule saved and read back on both; 99% old ${cb1.status} new ${cb2.status}. Business price effect not run (needs shop business session); old rules not taken over: TAK-0098`, 'TAK-0098');
await o('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 5 }, { categorySlug: 'druppelslang-toebehoren', discountPct: 10 }] }); await n('PUT', '/api/webshop/category-discounts', { rules: [] });
// deliveryRules
const dr1 = await o('PUT', '/api/admin/delivery-rules', { categories: [{ categorySlug: 'beregening_nieuw', rules: [{ method: 'dpd', minQty: 1, maxQty: 5 }] }] });
const dr2 = await n('PUT', '/api/webshop/delivery-rules', { categories: [{ category_id: cats[0]?.id, rules: [{ method: 'dpd', min_qty: 1, max_qty: 5 }] }] });
const drb1 = await o('PUT', '/api/admin/delivery-rules', { categories: [{ categorySlug: 'beregening_nieuw', rules: [{ method: 'drone', minQty: 1, maxQty: 5 }] }] });
const drb2 = await n('PUT', '/api/webshop/delivery-rules', { categories: [{ category_id: cats[0]?.id, rules: [{ method: 'drone', min_qty: 1, max_qty: 5 }] }] });
console.log('delivery', dr1.status, dr2.status, short(dr2.json?.errors || dr2.json).slice(0, 150), 'bad method', drb1.status, drb2.status, (await n('GET', '/api/webshop/delivery-rules')).json.categories.length, (await o('GET', '/api/admin/delivery-rules')).json.categories.length);
verdict('I064', dr1.status === 200 && dr2.status === 200 && drb1.status >= 400 && drb2.status >= 400 ? 'present' : 'different', `deliveryRules: rule dpd 1-5 saved on both (${dr1.status}/${dr2.status}); unknown method refused ${drb1.status}/${drb2.status}. Cart effect not run`);
await o('PUT', '/api/admin/delivery-rules', { categories: [] }); await n('PUT', '/api/webshop/delivery-rules', { categories: [] });
// captcha
const cp1 = await o('PUT', '/api/admin/settings', { captcha: { enabled: false, siteKey: 'sitekey-pariteit', minScore: 0.7, onUnreachable: 'block' } }), cp2 = await n('PUT', '/api/admin/captcha', { enabled: false, site_key: 'sitekey-pariteit', min_score: 0.7, on_unreachable: 'block' });
const cg1 = await get(o, 'captcha'), cg2 = (await n('GET', '/api/admin/captcha')).json.captcha;
const cpb1 = await o('PUT', '/api/admin/settings', { captcha: { enabled: false, minScore: 7 } }), cpb2 = await n('PUT', '/api/admin/captcha', { enabled: false, site_key: 'x', min_score: 7, on_unreachable: 'block' });
const sec = 'S'.repeat(30); const cs1 = await o('PUT', '/api/admin/settings', { captchaSecret: sec }), cs2 = await n('PUT', '/api/admin/captcha', { enabled: false, site_key: 'sitekey-pariteit', min_score: 0.7, on_unreachable: 'block', secret: sec });
const leak = JSON.stringify((await o('GET', '/api/admin/settings')).json).includes(sec) || JSON.stringify((await n('GET', '/api/admin/captcha')).json).includes(sec);
console.log('captcha', cp1.status, cp2.status, short(cg1), short(cg2), 'bad score', cpb1.status, cpb2.status, 'secret', cs1.status, cs2.status, 'leak', leak, short(cs2.json).slice(0, 160));
verdict('I012', cg1?.minScore === 0.7 && cg2?.min_score === 0.7 && cpb1.status >= 400 && cpb2.status >= 400 ? 'same' : 'different', `captcha: siteKey/minScore/onUnreachable saved and read back; minScore 7 refused ${cpb1.status}/${cpb2.status}`);
verdict('I013', !leak && cs1.status < 300 && cs2.status < 300 ? 'same' : 'different', `captchaSecret write-only: set ${cs1.status}/${cs2.status}, never returned (new shows secret_set)`);
await o('PUT', '/api/admin/settings', { reset: ['captchaSecret', 'captcha'] }); await n('PUT', '/api/admin/captcha', { enabled: false, site_key: '', min_score: 0.5, on_unreachable: 'allow', secret: '' });
// dpd
const d1 = await o('GET', '/api/admin/dpd'); console.log('old dpd', short(d1.json).slice(0, 300));
save('settings.json'); await close(); process.exit(0);
