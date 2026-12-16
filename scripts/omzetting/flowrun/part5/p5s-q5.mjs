import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oI = await oldAs('installateur'), nI = await newAs('installateur');
const oK = await oldAs('klant1'), nK = await newAs('klant1');
// profile / settings
const ops = await call(o, 'PUT', '/api/quote-profile', { profile: { validDays: 45, hourlyRate: 62.5, vatRate: 21, numberPrefix: 'OF-', minMarginPct: 12, markupPct: 5, callOutFee: 25 } });
const cur = (await call(n, 'GET', '/api/quotes/settings')).json;
const nps = await call(n, 'PUT', '/api/quotes/settings', { ...cur, valid_days: 45, hourly_rate_cents: 6250, vat_rate: 21, min_margin_bp: 1200, markup_bp: 500, call_out_cents: 2500 });
const og = (await call(o, 'GET', '/api/quote-profile')).json.profile, ng = (await call(n, 'GET', '/api/quotes/settings')).json;
const sameP = og.validDays === ng.valid_days && Math.round(og.hourlyRate * 100) === ng.hourly_rate_cents && Math.round(og.callOutFee * 100) === ng.call_out_cents && og.minMarginPct * 100 === ng.min_margin_bp;
const oBad = await call(o, 'PUT', '/api/quote-profile', { profile: 'x' }), nBad = await call(n, 'PUT', '/api/quotes/settings', { valid_days: 9999 });
const oiP = await call(oI, 'PUT', '/api/quote-profile', { profile: { validDays: 10 } }), niP = await call(nI, 'PUT', '/api/quotes/settings', { ...cur, valid_days: 10 });
verdict('O329', ops.status === 200 && nps.status === 200 && sameP ? 'same' : 'different', `PUT profile ${ops.status}/${nps.status}, stored validDays/rate/callout/margin equal=${sameP}; bad payload ${oBad.status}/${nBad.status}; installateur ${oiP.status}/${niP.status}`);
// restore
await call(o, 'PUT', '/api/quote-profile', { profile: { validDays: 30, hourlyRate: 55, minMarginPct: 0, markupPct: 0, callOutFee: 0 } }); await call(n, 'PUT', '/api/quotes/settings', cur);
// templates
const ot = await call(o, 'PUT', '/api/quote-templates', { template: { name: 'P5 sjabloon', intro: 'Intro', terms: 'Voorw', lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }] } });
const nt = await call(n, 'PUT', '/api/quotes/templates', { template: { name: 'P5 sjabloon', intro: 'Intro', terms: 'Voorw', lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }] } });
const otb = await call(o, 'PUT', '/api/quote-templates', { template: { name: '' } }), ntb = await call(n, 'PUT', '/api/quotes/templates', { template: { name: '' } });
const olist = (await call(o, 'GET', '/api/quote-templates')).json.templates, nlist = (await call(n, 'GET', '/api/quotes/templates')).json.templates;
console.log('tpl', brief(ot), '\n', brief(nt), olist.length, nlist.length, otb.status, ntb.status);
const okInstT = await call(oI, 'PUT', '/api/quote-templates', { template: { name: 'x', intro: 'y' } }), nkInstT = await call(nI, 'PUT', '/api/quotes/templates', { template: { name: 'x', intro: 'y' } });
verdict('O332', ot.status === 200 && nt.status === 200 && olist.length === nlist.length && cls(otb.status) === cls(ntb.status) ? 'same' : 'different', `PUT template ${ot.status}/${nt.status}; list ${olist.length}/${nlist.length}; invalid ${otb.status}/${ntb.status}; installateur ${okInstT.status}/${nkInstT.status}`);
const od = await call(o, 'DELETE', `/api/quote-templates/${olist[0].id}`), nd = await call(n, 'DELETE', `/api/quotes/templates/${nlist[0].id}`);
const od2 = await call(o, 'DELETE', `/api/quote-templates/${olist[0].id}`), nd2 = await call(n, 'DELETE', `/api/quotes/templates/${nlist[0].id}`);
verdict('O334', od.status === 200 && nd.status < 300 && od2.status === 404 && nd2.status === 404 ? 'same' : 'different', `delete template ${od.status}/${nd.status}; again ${od2.status}/${nd2.status}`);
await close();
