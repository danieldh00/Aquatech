// O385: code conversion apply (old rows [{id,subGroupId,diameter,thread}] vs new rows [{id,sub_group_id,diameter,thread}]).
import { as, call, snip, cls, verdict, one, all, close, makeArticle } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const KBI = 'b9b599bf-d8a1-435c-8167-49e01f7133d4';
const k = await makeArticle(o, n, 'K1', { name: 'P6AR Koppeling recht 20 mm' }, {});
const oa = await call(o, 'POST', '/api/stock/code-conversion/apply', { rows: [{ id: k.oid, subGroupId: KBI, diameter: '20', thread: '12' }] });
const na = await call(n, 'POST', '/api/articles/code-conversion', { rows: [{ id: k.nid, sub_group_id: KBI, diameter: '20', thread: '12' }] });
console.log(oa.status, snip(oa), '\n', na.status, snip(na));
const st = {
  o: await all("select code,sub_group_id::text sg,main_group_id::text mg from aquatech.stock_items where id=$1 or code like $2", [k.oid, 'P6ARK1%']),
  n: await all("select code,sub_group_id::text sg,main_group_id::text mg from hub.articles where id=$1", [k.nid]),
};
const al = { o: await all("select alias,kind from aquatech.item_aliases where item_id=$1", [k.oid]), n: await all("select alias from hub.article_aliases where article_id=$1", [k.nid]) };
console.log(JSON.stringify(st), JSON.stringify(al));
// old code still findable?
const f = await call(o, 'GET', `/api/stock/articles?q=${k.code}`); const g = await call(n, 'GET', `/api/articles?q=${k.code}&search=${k.code}`);
console.log('search old code', f.status, snip(f).slice(0, 120), g.status, snip(g).slice(0, 120));
// invalid/duplicate: apply again, bad kind
const oa2 = await call(o, 'POST', '/api/stock/code-conversion/apply', { rows: [{ id: k.oid, subGroupId: KBI, diameter: '20', thread: '12' }] });
const na2 = await call(n, 'POST', '/api/articles/code-conversion', { rows: [{ id: k.nid, sub_group_id: KBI, diameter: '20', thread: '12' }] });
console.log('again', snip(oa2), snip(na2));
const ob = await call(o, 'POST', '/api/stock/code-conversion/apply', { rows: [] }); const nb = await call(n, 'POST', '/api/articles/code-conversion', { rows: [] });
console.log('empty', ob.status, nb.status);
const kr = await as('klant1'); const x = await call(kr.o, 'POST', '/api/stock/code-conversion/apply', { rows: [{ id: k.oid }] }); const y = await call(kr.n, 'POST', '/api/articles/code-conversion', { rows: [{ id: k.nid, sub_group_id: KBI }] });
console.log('klant', x.status, y.status);
await close();
