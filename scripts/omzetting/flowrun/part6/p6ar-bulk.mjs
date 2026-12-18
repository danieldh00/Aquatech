// O376/O377: bulk price edit preview + apply on both apps, same selection and same instruction.
import { as, call, snip, cls, verdict, one, all, close, makeArticle } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const a = await makeArticle(o, n, 'B1'), b = await makeArticle(o, n, 'B2', { salePrice: 20, costPrice: 8 }, { sale_price_cents: 2000, cost_price_cents: 800 });
const rows = async () => ({
  o: await all("select code,round(sale_price*100) sale,round(cost_price*100) cost from aquatech.stock_items where code=any($1) order by code", [[a.code, b.code]]),
  n: await all("select code,sale_price_cents sale,cost_price_cents cost from hub.articles where code=any($1) order by code", [[a.code, b.code]]),
});
const fmt = (r) => r.map((x) => `${x.code.slice(-7)}:${x.sale}/${x.cost}`).join(' ');
// preview: raise sale by 10 %
const op = await call(o, 'POST', '/api/stock/bulk-edit/preview', { ids: [a.oid, b.oid], changes: { salePrice: { mode: 'raise', unit: 'pct', value: 10 } } });
const np = await call(n, 'POST', '/api/articles/bulk-prices/preview', { ids: [a.nid, b.nid], sale: { mode: 'raise', unit: 'pct', value: 10 } });
console.log('preview', op.status, snip(op), np.status, snip(np));
let st = await rows();
const unchanged = fmt(st.o) === fmt(st.n);
verdict('O377', op.status === 200 && np.status === 200 && unchanged ? 'present' : 'different', `preview old ${op.status} new ${np.status}; writes nothing (stored old ${fmt(st.o)} new ${fmt(st.n)})`);
const oApply = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid, b.oid], changes: { salePrice: { mode: 'raise', unit: 'pct', value: 10 } }, expectedCount: 2 });
const nApply = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid, b.nid], sale: { mode: 'raise', unit: 'pct', value: 10 } });
st = await rows(); console.log('apply sale', oApply.status, snip(oApply), nApply.status, snip(nApply), fmt(st.o), '|', fmt(st.n));
verdict('O376', oApply.status === 200 && nApply.status < 300 && fmt(st.o) === fmt(st.n) ? 'same' : 'different', `sale +10%: old ${oApply.status} new ${nApply.status}; stored sale/cost old ${fmt(st.o)} new ${fmt(st.n)}`);
// cost lower by amount + set
const o2 = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid, b.oid], changes: { costPrice: { mode: 'lower', unit: 'amount', value: 1 } }, expectedCount: 2 });
const n2 = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid, b.nid], cost: { mode: 'lower', unit: 'amount', value: 100 } });
st = await rows(); console.log('cost lower', o2.status, n2.status, fmt(st.o), '|', fmt(st.n));
verdict('O376', fmt(st.o) === fmt(st.n) ? 'same' : 'different', `cost -1.00: old ${o2.status} new ${n2.status}; ${fmt(st.o)} vs ${fmt(st.n)}`);
// price history rows after cost change
const h = { o: await one("select count(*) from aquatech.stock_cost_prices p join aquatech.stock_items i on i.id=p.item_id where i.code=$1", [a.code]), n: await one("select (select count(*) from hub.article_cost_changes c join hub.articles x on x.id=c.article_id where x.code=$1)+(select count(*) from hub.supplier_price_history h join hub.articles x on x.id=h.article_id where x.code=$1)", [a.code]) };
console.log('history rows', h);
// factor
const o3 = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid, b.oid], changes: { factor: { mode: 'set', value: 2 } }, expectedCount: 2 });
const n3 = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid, b.nid], factor: { mode: 'set', value: 2 } });
st = await rows(); console.log('factor', o3.status, snip(o3), n3.status, snip(n3), fmt(st.o), '|', fmt(st.n));
verdict('O376', fmt(st.o) === fmt(st.n) ? 'same' : 'different', `factor set 2: old ${o3.status} new ${n3.status}; ${fmt(st.o)} vs ${fmt(st.n)}`);
// effective date (cost raise pct), on a fresh article in vast mode
const c = await makeArticle(o, n, 'B3');
const date = new Date(Date.now() + 5 * 864e5).toISOString().slice(0, 10);
const o4 = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [c.oid], changes: { costPrice: { mode: 'raise', unit: 'pct', value: 5, effectiveOn: date } }, expectedCount: 1 });
const n4 = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [c.nid], cost: { mode: 'raise', unit: 'pct', value: 5 }, cost_effective_on: date });
console.log('effective', o4.status, snip(o4), n4.status, snip(n4));
const sch = { o: await one("select count(*) from aquatech.supplier_price_changes c join aquatech.stock_items i on i.id=c.item_id where i.code=$1", [c.code]), n: await one("select count(*) from hub.article_cost_changes c join hub.articles x on x.id=c.article_id where x.code=$1", [c.code]) };
verdict('O376', o4.status === 200 && n4.status < 300 && String(sch.o) === String(sch.n) ? 'same' : 'different', `cost +5% with effective date ${date}: old ${o4.status} new ${n4.status}; scheduled rows old ${sch.o} new ${sch.n}`);
// rights + invalid
for (const role of ['installateur', 'klant1']) { const r = await as(role); const x = await call(r.o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid], changes: { salePrice: { mode: 'set', value: 1 } }, expectedCount: 1 }); const y = await call(r.n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid], sale: { mode: 'set', unit: 'amount', value: 100 } }); verdict('O376', cls(x.status) === cls(y.status) ? 'same' : 'different', `role ${role}: old ${x.status} new ${y.status}`); }
const oi = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid], changes: {}, expectedCount: 1 }); const ni = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid] });
verdict('O376', cls(oi.status) === cls(ni.status) ? 'same' : 'different', `no change chosen: old ${oi.status} new ${ni.status}`);
console.log('scheduled', sch, await all("select * from hub.article_cost_changes limit 1"));
await close();
