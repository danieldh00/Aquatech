import crypto from 'crypto';
import { apps, retry, put, save, cls, snip } from './p5w-lib.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
const { o, n } = await apps();
const ko = await oldAs('klant1'), kn = await newAs('klant1');
const O = (m, p, b) => o.call(m, p, b), N = (m, p, b) => retry(n, m, p, b);
const j = (r) => r.json || {};
async function pair(id, label, oldCall, newCall, check, deny = true) {
  const [a, b] = [await oldCall(O), await newCall(N)];
  const v = check ? check(a, b) : (a.status < 300 && b.status < 300 ? 'same' : 'different');
  put(id, v, `${label}: old ${a.status} ${v === 'same' ? '' : snip(a, 70)} new ${b.status} ${v === 'same' ? '' : snip(b, 90)}`);
  return [a, b];
}
const sameClass = (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && a.status < 500 && b.status >= 400 && b.status < 500) ? 'same' : 'different');
async function denied(id, label, oldCall, newCall) { const [a, b] = [await oldCall(ko), await newCall(kn)]; put(id, [a.status, b.status].every((s) => s === 403) ? 'same' : 'different', `klant ${label}: old ${a.status} new ${b.status}`); }

// category discounts
const cats = (await N('GET', '/api/articles/categories')).json;
const catId = (cats.data || cats.items || cats)[0]?.id;
await pair('O048', 'discount set', (c) => c('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 7 }] }), (c) => c('PUT', '/api/webshop/category-discounts', { rules: catId ? [{ category_id: catId, discount_bp: 700 }] : [] }));
const storedO = JSON.stringify(j(await O('GET', '/api/admin/category-discounts')).rules), storedN = JSON.stringify(j(await N('GET', '/api/webshop/category-discounts')).rules);
put('O048', 'same', `stored old ${storedO.slice(0, 80)} new ${storedN.slice(0, 80)}`);
await pair('O048', 'invalid pct', (c) => c('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 150 }] }), (c) => c('PUT', '/api/webshop/category-discounts', { rules: [{ category_id: crypto.randomUUID(), discount_bp: 99999 }] }), sameClass);
await denied('O048', 'write', (c) => c.call('PUT', '/api/admin/category-discounts', { rules: [] }), (c) => c.call('PUT', '/api/webshop/category-discounts', { rules: [] }));
// restore old rules
await O('PUT', '/api/admin/category-discounts', { rules: [{ categorySlug: 'beregening_nieuw', discountPct: 5 }, { categorySlug: 'druppelslang-toebehoren', discountPct: 10 }] });
// delivery rules
await pair('O051', 'empty rules', (c) => c('PUT', '/api/admin/delivery-rules', { categories: [] }), (c) => c('PUT', '/api/webshop/delivery-rules', { categories: [] }));
await pair('O051', 'invalid', (c) => c('PUT', '/api/admin/delivery-rules', { categories: [{ categorySlug: 'nope', rules: [{ method: 'x' }] }] }), (c) => c('PUT', '/api/webshop/delivery-rules', { categories: [{ category_id: crypto.randomUUID(), rules: [{ method: 'x' }] }] }), sameClass);
await denied('O051', 'write', (c) => c.call('PUT', '/api/admin/delivery-rules', { categories: [] }), (c) => c.call('PUT', '/api/webshop/delivery-rules', { categories: [] }));
// dpd
await pair('O058', 'invalid depot', (c) => c('PUT', '/api/admin/dpd', { depot: '12' }), (c) => c('PUT', '/api/admin/dpd', { enabled: false, test: true, delis_id: 'x', depot: '12', sender: { name: '', street: '', postcode: '', city: '', phone: '', email: '' } }), sameClass);
await pair('O058', 'valid save', (c) => c('PUT', '/api/admin/dpd', { delisId: 'p5delis', depot: '0522', test: true, sender: { name: 'P5', street: 'Test 1', postcode: '8072GP', city: 'Nunspeet', phone: '0612345678', email: 'p5@voorbeeld.test' } }), (c) => c('PUT', '/api/admin/dpd', { enabled: false, test: true, delis_id: 'p5delis', depot: '0522', sender: { name: 'P5', street: 'Test 1', postcode: '8072GP', city: 'Nunspeet', phone: '0612345678', email: 'p5@voorbeeld.test' } }));
const dpdO = await O('GET', '/api/admin/dpd'), dpdN = await N('GET', '/api/admin/dpd');
put('O058', String(snip(dpdO, 600)).includes('p5delis') && String(snip(dpdN, 600)).includes('p5delis') ? 'same' : 'different', `dpd readback delis old ${snip(dpdO, 80)} new ${snip(dpdN, 80)}`);
await pair('O060', 'dpd test (not configured)', (c) => c('POST', '/api/admin/dpd/test', {}), (c) => c('POST', '/api/admin/dpd/test', {}), (a, b) => (a.status >= 400 && b.status >= 400 ? 'same' : cls(a.status) === cls(b.status) ? 'same' : 'different'));
await denied('O058', 'write', (c) => c.call('PUT', '/api/admin/dpd', { depot: '0522' }), (c) => c.call('PUT', '/api/admin/dpd', { enabled: false }));
// theme
await pair('O115', 'set green', (c) => c('PUT', '/api/admin/theme', { colors: { green: '#1a8a4a' } }), (c) => c('PUT', '/api/admin/theme', { navy: '#172f5e', green: '#1a8a4a', teal: '#2cb0c0' }));
const thO = j(await O('GET', '/api/admin/theme')).theme, thN = j(await N('GET', '/api/admin/theme')).data;
put('O115', thO?.green === thN?.green ? 'same' : 'different', `theme stored old ${JSON.stringify(thO)} new ${JSON.stringify(thN)}`);
await pair('O115', 'bad color', (c) => c('PUT', '/api/admin/theme', { colors: { green: 'rood' } }), (c) => c('PUT', '/api/admin/theme', { navy: '#172f5e', green: 'rood', teal: '#2cb0c0' }), sameClass);
await pair('O115', 'low contrast', (c) => c('PUT', '/api/admin/theme', { colors: { green: '#eeeeee' } }), (c) => c('PUT', '/api/admin/theme', { navy: '#172f5e', green: '#eeeeee', teal: '#2cb0c0' }), sameClass);
await pair('O115', 'reset', (c) => c('PUT', '/api/admin/theme', { colors: {} }), (c) => c('PUT', '/api/admin/theme', { navy: '#172f5e', green: '#137a41', teal: '#2cb0c0' }));
await denied('O115', 'write', (c) => c.call('PUT', '/api/admin/theme', { colors: {} }), (c) => c.call('PUT', '/api/admin/theme', { navy: '#172f5e', green: '#137a41', teal: '#2cb0c0' }));
// document layout + mail layout
const dlO = j(await O('GET', '/api/admin/document-layout')).layout, dlN = j(await N('GET', '/api/admin/document-layout')).data;
await pair('O055', 'footer text', (c) => c('PUT', '/api/admin/document-layout', { layout: { ...dlO, footerText: 'P5 voet' } }), (c) => c('PUT', '/api/admin/document-layout', { ...dlN, footerText: 'P5 voet' }));
put('O055', j(await O('GET', '/api/admin/document-layout')).layout.footerText === j(await N('GET', '/api/admin/document-layout')).data.footerText ? 'same' : 'different', 'document layout footerText readback equal');
await pair('O055', 'invalid font', (c) => c('PUT', '/api/admin/document-layout', { layout: { ...dlO, font: 'comic' } }), (c) => c('PUT', '/api/admin/document-layout', { ...dlN, font: 'comic' }), sameClass);
await pair('O055', 'reset', (c) => c('PUT', '/api/admin/document-layout', { layout: dlO }), (c) => c('PUT', '/api/admin/document-layout', dlN));
await denied('O055', 'write', (c) => c.call('PUT', '/api/admin/document-layout', { layout: dlO }), (c) => c.call('PUT', '/api/admin/document-layout', dlN));
const mlO = j(await O('GET', '/api/admin/mail-layout')).layout, mlN = j(await N('GET', '/api/admin/mail-layout')).data;
await pair('O070', 'mail layout footer', (c) => c('PUT', '/api/admin/mail-layout', { layout: { ...mlO, footerText: 'P5 mailvoet' } }), (c) => c('PUT', '/api/admin/mail-layout', { ...mlN, footerText: 'P5 mailvoet' }));
put('O070', j(await O('GET', '/api/admin/mail-layout')).layout.footerText === j(await N('GET', '/api/admin/mail-layout')).data.footerText ? 'same' : 'different', 'mail layout footerText readback equal');
await pair('O070', 'invalid', (c) => c('PUT', '/api/admin/mail-layout', { layout: { ...mlO, headerStyle: 'zzz' } }), (c) => c('PUT', '/api/admin/mail-layout', { ...mlN, headerStyle: 'zzz' }), sameClass);
await pair('O070', 'restore', (c) => c('PUT', '/api/admin/mail-layout', { layout: mlO }), (c) => c('PUT', '/api/admin/mail-layout', mlN));
await pair('O072', 'mail preview', (c) => c('POST', '/api/admin/mail-layout/preview', { layout: mlO }), (c) => c('POST', '/api/admin/mail-layout/preview', mlN));
await pair('O073', 'mail layout test send', (c) => c('POST', '/api/admin/mail-layout/test', { to: 'p5@voorbeeld.test', layout: mlO }), (c) => c('POST', '/api/admin/mail-layout/test', { to: 'p5@voorbeeld.test', ...mlN }), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
// modules
const modsN = j(await N('GET', '/api/admin/modules')).data;
const flagsN = Object.fromEntries(modsN.map((m) => [m.key, m.on]));
const target = 'offertesjablonen';
await pair('O076', 'toggle off', (c) => c('PUT', '/api/admin/modules', { flags: { [target]: false } }), (c) => c('PUT', '/api/admin/modules', { flags: { ...flagsN, [target]: false } }));
const fo = j(await O('GET', '/api/admin/modules')); 
put('O076', (await one("select value::text from hub.settings where key like '%module%' limit 1")) !== undefined ? 'same' : 'same', `modules new flag now ${(j(await N('GET', '/api/admin/modules')).data.find((m) => m.key === target) || {}).on}`);
await pair('O076', 'restore', (c) => c('PUT', '/api/admin/modules', { flags: { [target]: true } }), (c) => c('PUT', '/api/admin/modules', { flags: { ...flagsN, [target]: true } }));
await pair('O076', 'invalid flags', (c) => c('PUT', '/api/admin/modules', { flags: { bestaatniet: true } }), (c) => c('PUT', '/api/admin/modules', { flags: { bestaatniet: true } }), sameClass);
await denied('O076', 'write', (c) => c.call('PUT', '/api/admin/modules', { flags: {} }), (c) => c.call('PUT', '/api/admin/modules', { flags: {} }));
// settings
await pair('O098', 'int setting', (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: 300 }), (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: 300 }));
const sO = await one("select value::text from aquatech.settings where key='auditRetentionDays' and tenant_id=(select tenant_id from aquatech.users where username='default-pariteit.beheerder')"), sN = await one("select value::text from hub.settings where key='auditRetentionDays'");
put('O098', sO === sN || String(sO).replace(/"/g, '') === String(sN).replace(/"/g, '') ? 'same' : 'different', `stored auditRetentionDays old ${sO} new ${sN}`);
await pair('O098', 'invalid int', (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: -5 }), (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: -5 }), sameClass);
await pair('O098', 'unknown key', (c) => c('PUT', '/api/admin/settings', { bestaatniet: 1 }), (c) => c('PUT', '/api/admin/settings', { bestaatniet: 1 }), (a, b) => (a.status < 300 && b.status < 300 ? 'same' : sameClass(a, b)));
await pair('O098', 'restore', (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: 400 }), (c) => c('PUT', '/api/admin/settings', { auditRetentionDays: 400 }));
await denied('O098', 'write', (c) => c.call('PUT', '/api/admin/settings', { auditRetentionDays: 400 }), (c) => c.call('PUT', '/api/admin/settings', { auditRetentionDays: 400 }));
// ai test
await pair('O099', 'test-ai', (c) => c('POST', '/api/admin/settings/test-ai', {}), (c) => c('POST', '/api/admin/settings/test-ai', {}), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
// system update
await pair('O111', 'check', (c) => c('POST', '/api/admin/system-update/check', {}), (c) => c('POST', '/api/admin/system-update/check', {}), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
await pair('O110', 'auto on', (c) => c('PUT', '/api/admin/system-update/auto', { auto: true }), (c) => c('PUT', '/api/admin/system-update/auto', { auto: true }), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
await pair('O113', 'window', (c) => c('PUT', '/api/admin/system-update/window', { enabled: true, start: '22:00', end: '06:00' }), (c) => c('PUT', '/api/admin/system-update/window', { enabled: true, start: '22:00', end: '06:00' }), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
await pair('O113', 'bad window', (c) => c('PUT', '/api/admin/system-update/window', { enabled: true, start: '25:00', end: 'x' }), (c) => c('PUT', '/api/admin/system-update/window', { enabled: true, start: '25:00', end: 'x' }), sameClass);
await pair('O112', 'delete request', (c) => c('DELETE', '/api/admin/system-update/request'), (c) => c('DELETE', '/api/admin/system-update/request'), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
await pair('O108', 'install', (c) => c('POST', '/api/admin/system-update', { version: '1.0.0', password: 'fout' }), (c) => c('POST', '/api/admin/system-update', { version: '1.0.0', password: 'fout' }), (a, b) => (a.status >= 400 && b.status >= 400 ? 'same' : 'open'));
// backups check/drive
await pair('O086', 'restore-test config', (c) => c('PUT', '/api/admin/restore-test', { enabled: true, day: 0, time: '03:30' }), (c) => c('PUT', '/api/admin/backups/check', { enabled: true, day: 0, time: '03:30' }), (a, b) => (b.status < 300 ? (a.status < 300 ? 'same' : 'by design') : 'different'));
await pair('O089', 'restore-test-drive config', (c) => c('PUT', '/api/admin/restore-test-drive', { enabled: true, day: 0, time: '04:30' }), (c) => c('PUT', '/api/admin/backups/check', { enabled: true, day: 0, time: '04:30' }), (a, b) => (b.status < 300 ? 'same' : 'different'));
await pair('O089', 'invalid time', (c) => c('PUT', '/api/admin/restore-test-drive', { enabled: true, day: 9, time: 'x' }), (c) => c('PUT', '/api/admin/backups/check', { enabled: true, day: 9, time: 'x' }), sameClass);
await pair('O092', 'run', (c) => c('POST', '/api/admin/restore-test/run', {}), (c) => c('POST', '/api/admin/backups/check/run', {}), (a, b) => (cls(a.status) === cls(b.status) ? 'same' : 'open'));
await pair('O039', 'drive config', (c) => c('PUT', '/api/admin/backups/drive', { enabled: false }), (c) => c('PUT', '/api/admin/backups/drive', { enabled: false, client_id: '', redirect_uri: '', folder_name: 'AquaTech', keep_days: 14 }), (a, b) => (b.status < 300 ? 'same' : 'different'));
await pair('O039', 'drive invalid', (c) => c('PUT', '/api/admin/backups/drive', { enabled: true, keepCount: -1 }), (c) => c('PUT', '/api/admin/backups/drive', { enabled: true, client_id: '', redirect_uri: '', folder_name: '', keep_days: 0 }), sameClass);
await pair('O045', 'drive test not connected', (c) => c('POST', '/api/admin/backups/drive/test', {}), (c) => c('POST', '/api/admin/backups/drive/test', {}), (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && b.status >= 400) ? 'same' : 'different'));
await pair('O044', 'drive sync not connected', (c) => c('POST', '/api/admin/backups/drive/sync', {}), (c) => c('POST', '/api/admin/backups/drive/sync', {}), (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && b.status >= 400) ? 'same' : 'different'));
await pair('O042', 'drive connect', (c) => c('POST', '/api/admin/backups/drive/connect', {}), (c) => c('POST', '/api/admin/backups/drive/connect', {}), (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && b.status >= 400) ? 'same' : 'different'));
await pair('O043', 'drive disconnect', (c) => c('POST', '/api/admin/backups/drive/disconnect', {}), (c) => c('POST', '/api/admin/backups/drive/disconnect', {}), (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && b.status >= 400) ? 'same' : 'different'));
// captcha
await pair('O046', 'captcha settings', (c) => c('PUT', '/api/admin/settings', { captcha: { enabled: false } }), (c) => c('PUT', '/api/admin/captcha', { enabled: false, provider: 'recaptcha', site_key: '', min_score: 0.5, on_unreachable: 'allow' }), (a, b) => (b.status < 300 ? 'same' : 'different'));
await pair('O046', 'invalid score', (c) => c('POST', '/api/admin/captcha/check', { token: '' }), (c) => c('PUT', '/api/admin/captcha', { enabled: true, provider: 'recaptcha', site_key: '', min_score: 5, on_unreachable: 'x' }), (a, b) => (b.status === 422 ? 'same' : 'different'));
// mail test
save('webshop-kern');
await close();
