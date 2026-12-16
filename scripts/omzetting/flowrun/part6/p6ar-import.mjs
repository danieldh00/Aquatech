// O408/O411/O405: Excel imports. Old app takes {headers,rows} (parsed in the browser), new takes the .xlsx itself; same cell values on both.
import { as, call, snip, cls, verdict, one, all, close, makeArticle, tag, rawNew, xlsx } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const send = async (kind, headers, rows, extra = {}) => {
  const [oPath, nPath] = kind === 'items' ? ['/api/stock/import-excel', '/api/articles/import'] : kind === 'new' ? ['/api/stock/import-new', '/api/articles/import-new'] : ['/api/stock/import-count', '/api/stock/count-import'];
  const ro = await call(o, 'POST', oPath, { headers, rows, ...extra.old });
  const nh = extra.nh || headers, nr = extra.nr || rows;
  const fd = new FormData(); fd.append('file', new Blob([await xlsx([nh, ...nr])], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), 'p6.xlsx');
  for (const [k, v] of Object.entries(extra.new || {})) fd.append(k, v);
  const rn = await rawNew(n, 'POST', nPath, fd);
  return { ro, rn };
};
const c1 = 'P6IM1' + tag, c2 = 'P6IM2' + tag;
// ---- O408 items
const H = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Inkoopprijs', 'Verkoopprijs', 'Btw', 'Hoofdcategorie', 'Tweede categorie'];
const rows = [[c1, 'P6 import een', 'st', '4,50', '9,95', 21, 'Beregening', 'Druppelslangen'], [c2, 'P6 import twee', 'm', '1,10', '2,40', 9, 'Beregening', 'Druppelslangen']];
const NH = ['Code', 'Naam', 'Eenheid', 'Categorie', 'Btw %', 'Inkoopprijs (€)', 'Verkoopprijs (€)'];
const nrows = (rr) => rr.map((x) => [x[0], x[1], x[2], 'Beregening > Druppelslangen', x[5], x[3], x[4]]);
let r = await send('items', H, rows, { nh: NH, nr: nrows(rows) });
console.log('preview', r.ro.status, snip(r.ro).slice(0, 250), '\n', r.rn.status, snip(r.rn).slice(0, 250));
const sql = async () => ({
  o: await all("select code,name,unit,round(cost_price*100) cost,round(sale_price*100) sale,vat_rate::int vat from aquatech.stock_items where code=any($1) order by code", [[c1, c2]]),
  n: await all("select code,name,unit,cost_price_cents cost,sale_price_cents sale,vat_rate vat from hub.articles where code=any($1) order by code", [[c1, c2]]),
});
let st = await sql();
verdict('O408', r.ro.status === 200 && r.rn.status === 200 && st.o.length === 0 && st.n.length === 0 ? 'present' : 'different', `preview writes nothing: old ${r.ro.status} new ${r.rn.status}, rows after preview ${st.o.length}/${st.n.length}`);
r = await send('items', H, rows, { old: { apply: true }, new: { apply: '1' }, nh: NH, nr: nrows(rows) });
st = await sql(); console.log('apply', r.ro.status, snip(r.ro).slice(0, 200), r.rn.status, snip(r.rn).slice(0, 200), JSON.stringify(st));
verdict('O408', r.ro.status === 200 && r.rn.status === 200 && JSON.stringify(st.o) === JSON.stringify(st.n) ? 'same' : 'different', `create 2 via Excel: old ${r.ro.status} new ${r.rn.status}; stored old ${JSON.stringify(st.o)} new ${JSON.stringify(st.n)}`);
// update + error line + unchanged
const rows2 = [[c1, 'P6 import een gewijzigd', 'st', '5,00', '11,00', 21, 'Beregening', 'Druppelslangen'], [c2, 'P6 import twee', 'm', '1,10', '2,40', 9, 'Beregening', 'Druppelslangen'], ['P6BAD' + tag, '', 'st', '1', '2', 21, '', '']];
r = await send('items', H, rows2, { old: { apply: true }, new: { apply: '1' }, nh: NH, nr: nrows(rows2) });
console.log('with error', r.ro.status, snip(r.ro).slice(0, 220), '\n', r.rn.status, snip(r.rn).slice(0, 220));
verdict('O408', cls(r.ro.status) === cls(r.rn.status) ? 'same' : 'different', `error line without skip: old ${r.ro.status} new ${r.rn.status}`);
r = await send('items', H, rows2, { old: { apply: true, skipErrors: true }, new: { apply: '1', skip_errors: '1' }, nh: NH, nr: nrows(rows2) });
st = await sql(); console.log('skip', r.ro.status, snip(r.ro).slice(0, 220), r.rn.status, snip(r.rn).slice(0, 220), JSON.stringify(st));
verdict('O408', r.ro.status === 200 && r.rn.status === 200 && JSON.stringify(st.o) === JSON.stringify(st.n) ? 'same' : 'different', `update + skip error: old ${r.ro.status} new ${r.rn.status}; stored ${JSON.stringify(st.o).slice(0,120)} vs ${JSON.stringify(st.n).slice(0,120)}`);
const k = await as('klant1'); const kd = await call(k.o, 'POST', '/api/stock/import-excel', { headers: H, rows }); const fk = new FormData(); fk.append('file', new Blob([await xlsx([H, ...rows])]), 'p6.xlsx'); const kn = await rawNew(k.n, 'POST', '/api/articles/import', fk);
verdict('O408', cls(kd.status) === cls(kn.status) ? 'same' : 'different', `klant: old ${kd.status} new ${kn.status}`);
// ---- O405 count import: set counted quantity for c1
const HC = ['Artikelcode', 'Geteld aantal', 'Inkoopprijs'];
const cr = [[c1, 7, '5,00'], [c2, 3, '']];
let q = await send('count', HC, cr);
console.log('count preview', q.ro.status, snip(q.ro).slice(0, 250), '\n', q.rn.status, snip(q.rn).slice(0, 250));
const onh = async () => ({ o: await all("select code,on_hand::float oh from aquatech.stock_items where code=any($1) order by code", [[c1, c2]]), n: await all("select a.code,s.on_hand::float oh from hub.articles a left join hub.stock_levels s on s.article_id=a.id where a.code=any($1) order by a.code", [[c1, c2]]) });
let s1 = await onh();
verdict('O405', q.ro.status === 200 && q.rn.status === 200 && JSON.stringify(s1.o.map(x=>x.oh)) === JSON.stringify(s1.n.map(x=>x.oh ?? 0)) ? 'present' : 'different', `count preview writes nothing: old ${q.ro.status} new ${q.rn.status}; on_hand ${JSON.stringify(s1.o.map(x=>x.oh))}/${JSON.stringify(s1.n.map(x=>x.oh))}`);
q = await send('count', HC, cr, { old: { apply: true }, new: { apply: '1' } });
s1 = await onh(); console.log('count apply', q.ro.status, snip(q.ro).slice(0, 220), q.rn.status, snip(q.rn).slice(0, 220), JSON.stringify(s1));
const mv = { o: await all("select i.code,m.kind,m.qty::float q,m.source from aquatech.stock_movements m join aquatech.stock_items i on i.id=m.item_id where i.code=any($1) order by i.code,m.created_at", [[c1, c2]]), n: await all("select a.code,m.kind,m.quantity::float q,m.source from hub.stock_movements m join hub.articles a on a.id=m.article_id where a.code=any($1) order by a.code,m.created_at", [[c1, c2]]).catch((e) => String(e.message)) };
console.log(JSON.stringify(mv));
verdict('O405', q.ro.status === 200 && q.rn.status === 200 && JSON.stringify(s1.o.map(x=>x.oh)) === JSON.stringify(s1.n.map(x=>x.oh)) ? 'same' : 'different', `count import apply: old ${q.ro.status} new ${q.rn.status}; on_hand old ${JSON.stringify(s1.o.map(x=>x.oh))} new ${JSON.stringify(s1.n.map(x=>x.oh))}`);
const bad = await send('count', HC, [['NOPE' + tag, 1, '']], { old: { apply: true }, new: { apply: '1' } });
verdict('O405', cls(bad.ro.status) === cls(bad.rn.status) ? 'same' : 'different', `unknown code: old ${bad.ro.status} new ${bad.rn.status}`);
// ---- O411 new articles with supplier prices
const HN = ['Artikelcode intern', 'Omschrijving', 'Inkoopprijs excl btw', 'Eenheid', 'Hoofdcategorie', 'Categorie', 'Prijsbepaling', 'Waarde'];
const c3 = 'P6IN' + tag;
const nr = [[c3, 'P6 nieuw artikel import', '10,00', 'st', 'Beregening', 'Druppelslangen', 'Factor', '1,5']];
let w = await send('new', HN, nr);
console.log('new preview', w.ro.status, snip(w.ro).slice(0, 250), '\n', w.rn.status, snip(w.rn).slice(0, 250));
w = await send('new', HN, nr, { old: { apply: true }, new: { apply: '1' } });
const sn = { o: await all("select code,name,unit,price_mode,round(cost_price*100) cost,round(sale_price*100) sale,price_factor::float pf from aquatech.stock_items where code=$1", [c3]), n: await all("select code,name,unit,price_mode,cost_price_cents cost,sale_price_cents sale,price_factor::float pf from hub.articles where code=$1", [c3]) };
console.log('new apply', w.ro.status, snip(w.ro).slice(0, 200), w.rn.status, snip(w.rn).slice(0, 200), JSON.stringify(sn));
verdict('O411', w.ro.status === 200 && w.rn.status === 200 && JSON.stringify(sn.o) === JSON.stringify(sn.n) ? 'same' : 'different', `new-article import factor mode: old ${w.ro.status} new ${w.rn.status}; stored old ${JSON.stringify(sn.o)} new ${JSON.stringify(sn.n)}`);
w = await send('new', HN, [[c3, 'x', '12,00', 'st', 'Beregening', 'Druppelslangen', 'Factor', '1,5']], { old: { apply: true }, new: { apply: '1' } });
const cc = { o: await one('select round(cost_price*100) from aquatech.stock_items where code=$1', [c3]), n: await one('select cost_price_cents from hub.articles where code=$1', [c3]) };
verdict('O411', w.ro.status === 200 && w.rn.status === 200 && String(cc.o) === String(cc.n) ? 'same' : 'different', `existing code only updates cost: old ${w.ro.status} new ${w.rn.status}; cost old ${cc.o} new ${cc.n}`);
await close();
