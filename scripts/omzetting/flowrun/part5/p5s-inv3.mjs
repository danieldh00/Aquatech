import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oK = await oldAs('klant1'), nK = await newAs('klant1'), oI = await oldAs('installateur'), nI = await newAs('installateur');
// settings
const os = (await call(o, 'GET', '/api/invoices/settings')).json, ns = (await call(n, 'GET', '/api/invoices/settings')).json;
const oPut = await call(o, 'PUT', '/api/invoices/settings', { ...os.settings, paymentDays: 21, footer: 'P5 voet', prefix: 'F' });
const nPut = await call(n, 'PUT', '/api/invoices/settings', { settings: { ...ns.settings, payment_days: 21, footer: 'P5 voet' }, profile: ns.profile });
const og = (await call(o, 'GET', '/api/invoices/settings')).json.settings, ng = (await call(n, 'GET', '/api/invoices/settings')).json.settings;
const bad = [await call(o, 'PUT', '/api/invoices/settings', { ...os.settings, prefix: 'a b!' }), await call(n, 'PUT', '/api/invoices/settings', { settings: { ...ns.settings, prefix: 'a b!' }, profile: ns.profile })];
const kk = [await call(oK, 'PUT', '/api/invoices/settings', os.settings), await call(nK, 'PUT', '/api/invoices/settings', { settings: ns.settings, profile: ns.profile })];
const ik = [await call(oI, 'PUT', '/api/invoices/settings', os.settings), await call(nI, 'PUT', '/api/invoices/settings', { settings: ns.settings, profile: ns.profile })];
verdict('O194', oPut.status === 200 && nPut.status === 200 && og.paymentDays === ng.payment_days && og.footer === ng.footer && cls(bad[0].status) === cls(bad[1].status) && cls(kk[0].status) === cls(kk[1].status) ? 'same' : 'different', `PUT invoice settings ${oPut.status}/${nPut.status} stored paymentDays ${og.paymentDays}/${ng.payment_days} footer '${og.footer}'/'${ng.footer}'; invalid prefix ${bad[0].status}/${bad[1].status}; klant ${kk[0].status}/${kk[1].status}; installateur ${ik[0].status}/${ik[1].status}`);
await call(o, 'PUT', '/api/invoices/settings', os.settings); await call(n, 'PUT', '/api/invoices/settings', { settings: ns.settings, profile: ns.profile });
// delete concept / final
const od = { customer: { name: 'P5 Del' }, lines: [{ description: 'x', qty: 1, price: 10, vat: 21 }] }, nd = { customer: { name: 'P5 Del' }, lines: [{ description: 'x', quantity: '1', unit_price_cents: 1000, vat_rate: 21 }] };
const oid = (await call(o, 'POST', '/api/invoices', { data: od })).json.id, nid = (await call(n, 'POST', '/api/invoices', nd)).json.id;
const sendC = [await call(o, 'POST', `/api/invoices/${oid}/send`, { to: 'a@voorbeeld.test' }), await call(n, 'POST', `/api/invoices/${nid}/send`, { to: 'a@voorbeeld.test' })];
const dk = [await call(oK, 'DELETE', `/api/invoices/${oid}`), await call(nK, 'DELETE', `/api/invoices/${nid}`)];
const d = [await call(o, 'DELETE', `/api/invoices/${oid}`), await call(n, 'DELETE', `/api/invoices/${nid}`)];
const d2 = [await call(o, 'DELETE', `/api/invoices/${oid}`), await call(n, 'DELETE', `/api/invoices/${nid}`)];
const oid2 = (await call(o, 'POST', '/api/invoices', { data: od })).json.id, nid2 = (await call(n, 'POST', '/api/invoices', nd)).json.id;
await call(o, 'POST', `/api/invoices/${oid2}/finalize`, {}); await call(n, 'POST', `/api/invoices/${nid2}/finalize`, {});
const df = [await call(o, 'DELETE', `/api/invoices/${oid2}`), await call(n, 'DELETE', `/api/invoices/${nid2}`)];
verdict('O181', d[0].status === 200 && d[1].status < 300 && cls(d2[0].status) === cls(d2[1].status) && cls(df[0].status) === cls(df[1].status) && cls(dk[0].status) === cls(dk[1].status) ? 'same' : 'different', `delete concept ${d[0].status}/${d[1].status}; again ${d2[0].status}/${d2[1].status}; delete final ${df[0].status}/${df[1].status}; klant ${dk[0].status}/${dk[1].status}`);
// send
const s = [await call(o, 'POST', `/api/invoices/${oid2}/send`, { to: 'a@voorbeeld.test' }), await call(n, 'POST', `/api/invoices/${nid2}/send`, { to: 'a@voorbeeld.test' })];
const sb = [await call(o, 'POST', `/api/invoices/${oid2}/send`, { to: 'bad' }), await call(n, 'POST', `/api/invoices/${nid2}/send`, { to: 'bad' })];
const sk = [await call(oK, 'POST', `/api/invoices/${oid2}/send`, { to: 'a@voorbeeld.test' }), await call(nK, 'POST', `/api/invoices/${nid2}/send`, { to: 'a@voorbeeld.test' })];
console.log('send concept', sendC.map(brief).map((x) => x.slice(0, 150)), 'final', s.map(brief).map((x) => x.slice(0, 200)), sb.map((x) => x.status));
const nsent = await one("select (sent_at is not null)::text from hub.invoices where id=$1", [nid2]);
verdict('O189', cls(sb[0].status) === cls(sb[1].status) && cls(sk[0].status) === cls(sk[1].status) && cls(sendC[0].status) === cls(sendC[1].status) ? (cls(s[0].status) === cls(s[1].status) ? 'same' : 'different') : 'different', `send invoice: concept ${sendC[0].status}/${sendC[1].status}; invalid to ${sb[0].status}/${sb[1].status}; final w/o mail server old ${s[0].status} vs new ${s[1].status} (new sent_at set=${nsent}); klant ${sk[0].status}/${sk[1].status}`, cls(s[0].status) !== cls(s[1].status) ? 'GAP-SEND' : '');
// export mark
const em = [await call(o, 'POST', '/api/invoices/export/mark', { ids: [oid2] }), await call(n, 'POST', '/api/invoices/export/mark', { from: '2026-01-01', to: '2026-12-31', only_new: true })];
const emb = [await call(o, 'POST', '/api/invoices/export/mark', { ids: 'x' }), await call(n, 'POST', '/api/invoices/export/mark', { from: 'x' })];
const emk = [await call(oK, 'POST', '/api/invoices/export/mark', { ids: [oid2] }), await call(nK, 'POST', '/api/invoices/export/mark', {})];
console.log('mark', em.map(brief).map((x) => x.slice(0, 160)), emb.map((x) => x.status), emk.map((x) => x.status));
const marked = [await one("select (exported_at is not null)::text from aquatech.invoices where id=$1", [oid2]).catch(() => null), await one("select (exported_at is not null)::text from hub.invoices where id=$1", [nid2]).catch(() => null)];
verdict('O192', em[0].status === 200 && em[1].status === 200 && cls(emk[0].status) === cls(emk[1].status) ? 'same' : 'different', `export mark ${em[0].status}/${em[1].status} (old by ids, new by period); marked ${marked}; invalid ${emb[0].status}/${emb[1].status}; klant ${emk[0].status}/${emk[1].status}`);
await close();
