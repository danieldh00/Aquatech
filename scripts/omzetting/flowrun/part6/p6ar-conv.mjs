// O385/O454/O403: code conversion apply, merge + unmerge, image thumb on both apps.
import { as, call, snip, cls, verdict, one, all, close, makeArticle, tag, rawOld, rawNew } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
// --- merge
const m1 = await makeArticle(o, n, 'M1', { name: 'P6AR Muurkoppeling 16 mm' }, {}), m2 = await makeArticle(o, n, 'M2');
const oS = await call(o, 'GET', '/api/stock/merge-suggestions'), nS = await call(n, 'GET', '/api/articles/merge-suggestions');
console.log('suggest', oS.status, JSON.stringify(oS.json).slice(0, 150), nS.status, snip(nS));
const gcode = 'P6ARG' + tag;
const om = await call(o, 'POST', '/api/stock/merge', { ids: [m1.oid, m2.oid], code: gcode, name: 'P6AR Groep', attributeName: 'Maat', values: { [m1.oid]: '16', [m2.oid]: '20' } });
const nm = await call(n, 'POST', '/api/articles/merge', { ids: [m1.nid, m2.nid], code: gcode, name: 'P6AR Groep', attribute_name: 'Maat', values: { [m1.nid]: '16', [m2.nid]: '20' } });
console.log('merge', om.status, snip(om), nm.status, snip(nm));
const st = {
  o: await all("select code,is_group::int g,group_id is not null::int sub,sub_values::text sv,round(sale_price*100) sale from aquatech.stock_items where code=any($1) or group_id=(select id from aquatech.stock_items where code=$2) order by code", [[gcode, m1.code, m2.code], gcode]),
  n: await all("select a.code,(a.kind='group')::int g from hub.articles a where a.code=any($1) order by code", [[gcode, m1.code, m2.code]]).catch((e) => String(e)),
};
console.log(JSON.stringify(st));
verdict('O454', om.status === 201 && nm.status < 300 ? 'present' : 'different', `merge create: old ${om.status} new ${nm.status}`);
// unmerge
const ou = await call(o, 'POST', `/api/stock/items/${om.json?.item?.id}/unmerge`, {});
console.log('old unmerge', ou.status, snip(ou));
const nid = nm.json?.id || nm.json?.data?.id || nm.json?.group?.id;
const nu = await call(n, 'POST', `/api/articles/${nid}/unmerge`, {});
console.log('new unmerge', nu.status, snip(nu), 'nid', nid);
// --- conversion
const k1 = await makeArticle(o, n, 'K1', { name: 'P6AR Koppeling recht 20 mm' }, {});
const oc = await call(o, 'GET', '/api/stock/code-conversion');
const nc = await call(n, 'GET', '/api/articles/code-conversion');
const pick = (j, code) => (j?.rows || j?.data || j?.articles || []).find((r) => (r.code || r.old_code) === code);
console.log('conv keys', Object.keys(oc.json || {}), Object.keys(nc.json || {}), snip(oc).slice(0, 300), '\n', snip(nc).slice(0, 300));
console.log('old row', JSON.stringify(pick(oc.json, k1.code)), '\nnew row', JSON.stringify(pick(nc.json, k1.code)));
await close();
