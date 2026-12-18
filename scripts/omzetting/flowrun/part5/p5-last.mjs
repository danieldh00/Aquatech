// Part 5 G: shopPayment, shop measurement ids, appPublicUrl, quoteTemplates round trip + bad input.
import { both, verdict, save, short, paced } from './p5.mjs';
import { client } from '../lib/client.mjs';
const { o, n } = await both();
const mc = client('http://localhost:3300/app'); await mc.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
const m = paced(mc);
const mget = async (k) => (await m('GET', '/api/admin/settings')).json.settings[k].value;
// shopPayment
const oP = await mget('shopPayment'), nP = (await n('GET', '/api/webshop/payment')).json.payment;
const p1 = await m('PUT', '/api/admin/settings', { shopPayment: { ...oP, holdHours: 48, accountHoldDays: 21, onAccount: 'zakelijk' } });
const p2 = await n('PUT', '/api/webshop/payment', { ...nP, hold_hours: 48, account_hold_days: 21, on_account: 'zakelijk' });
const r1 = await mget('shopPayment'), r2 = (await n('GET', '/api/webshop/payment')).json.payment;
const pb1 = await m('PUT', '/api/admin/settings', { shopPayment: { ...oP, holdHours: 99999 } }), pb2 = await n('PUT', '/api/webshop/payment', { ...nP, hold_hours: 99999 });
console.log('payment', p1.status, p2.status, r1.holdHours, r2.hold_hours, r1.accountHoldDays, r2.account_hold_days, r1.onAccount, r2.on_account, 'bad', pb1.status, pb2.status, short(p2.json?.errors));
verdict('I008', r1.holdHours === 48 && r2.hold_hours === 48 && r1.onAccount === 'zakelijk' && r2.on_account === 'zakelijk' ? 'present' : 'different', `shopPayment: holdHours 48, accountHoldDays 21, onAccount zakelijk read back on both; 99999h old ${pb1.status} new ${pb2.status}. Checkout effect not run; Mollie key old refused outside main tenant`);
await m('PUT', '/api/admin/settings', { shopPayment: oP }); await n('PUT', '/api/webshop/payment', nP);
// measurement
const oA = await mget('shopAnalytics'), oC = await mget('shopClarity');
const a1 = await m('PUT', '/api/admin/settings', { shopAnalytics: { enabled: true, measurementId: 'G-ABC123DEF4' }, shopClarity: { enabled: true, projectId: 'abcd1234ef' } });
const nM = (await n('GET', '/api/webshop/measurement')).json.measurement;
const a2 = await n('PUT', '/api/webshop/measurement', { analytics_id: 'G-ABC123DEF4', clarity_id: 'abcd1234ef' });
const ro = [await mget('shopAnalytics'), await mget('shopClarity')], rn = (await n('GET', '/api/webshop/measurement')).json.measurement;
const ab1 = await m('PUT', '/api/admin/settings', { shopAnalytics: { enabled: true, measurementId: 'UA-1' } }), ab2 = await n('PUT', '/api/webshop/measurement', { analytics_id: 'UA-1', clarity_id: '' });
const ro2 = await mget('shopAnalytics');
console.log('measure', a1.status, a2.status, short(ro), short(rn), 'bad', ab1.status, ab2.status, 'old stored', short(ro2));
const ok = ro[0].measurementId === 'G-ABC123DEF4' && rn.analytics_id === 'G-ABC123DEF4' && ro[1].projectId === 'abcd1234ef' && rn.clarity_id === 'abcd1234ef';
verdict('I009', ok ? 'same' : 'different', `shopAnalytics id G-ABC123DEF4 saved on both (new on/off = module webshop-analytics); invalid id old ${ab1.status} (stored ${JSON.stringify(ro2)}) new ${ab2.status}`);
verdict('I010', ok ? 'same' : 'different', `shopClarity project id saved on both (on/off = module in new)`);
await m('PUT', '/api/admin/settings', { shopAnalytics: oA, shopClarity: oC }); await n('PUT', '/api/webshop/measurement', { analytics_id: '', clarity_id: '' });
// appPublicUrl
const u1 = await o('PUT', '/api/admin/settings', { appPublicUrl: { url: 'https://hub.voorbeeld.test' } }), u2 = await n('PUT', '/api/admin/settings', { appPublicUrl: 'https://hub.voorbeeld.test' });
const ou = (await o('GET', '/api/admin/settings')).json.settings.appPublicUrl.value, nu = (await n('GET', '/api/admin/settings')).json.data.appPublicUrl.value;
const ub1 = await o('PUT', '/api/admin/settings', { appPublicUrl: { url: 'ftp://x' } }), ub2 = await n('PUT', '/api/admin/settings', { appPublicUrl: 'ftp://x' });
console.log('url', u1.status, u2.status, short(ou), short(nu), 'bad', ub1.status, ub2.status);
verdict('I051', u1.status === 200 && u2.status === 200 && ub1.status >= 400 && ub2.status >= 400 ? 'same' : 'different', `appPublicUrl https://hub.voorbeeld.test saved on both (old {url}, new string with trailing slash: ${nu}); ftp address refused ${ub1.status}/${ub2.status}`);
// quoteTemplates new
const t = await n('PUT', '/api/quotes/templates', { template: { name: 'Pariteit sjabloon', intro: 'Intro', terms: 'Voorwaarden', lines: [{ description: 'Regel', quantity: '1', unit: 'st', unit_price_cents: 1000, vat_rate: 21 }] } });
const tl = (await n('GET', '/api/quotes/templates')).json.templates ?? (await n('GET', '/api/quotes/templates')).json;
const tb = await n('PUT', '/api/quotes/templates', { template: { name: '', lines: [] } });
console.log('templates new', t.status, short(tl).slice(0, 150), 'bad', tb.status);
for (const x of (Array.isArray(tl) ? tl : tl.templates ?? [])) if (x.name === 'Pariteit sjabloon') await n('DELETE', `/api/quotes/templates/${x.id}`);
verdict('I047', t.status < 300 && tb.status >= 400 ? 'present' : 'different', `quoteTemplates new: save ${t.status}, empty name refused ${tb.status}; old template route not probed (settings key internal)`);
save('settings.json'); process.exit(0);
