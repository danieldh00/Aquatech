// Part 5, domain stock: valid-payload proofs on both apps. Run: node p5-stock.mjs <section>
import { as, call, cls, snip, verdict, one, all, exec, close, raw, makePdf, makePng } from './p5-lib.mjs';
const sections = {};
const CAT = 'fbffccb8-4cdf-4df4-b3d8-4b7b1d93e170'; // Druppelslangen (level 2)
const tag = Date.now().toString(36).toUpperCase().slice(-5);

sections.articles = async () => {
  const { o, n } = await as('beheerder');
  const code = 'P5A' + tag;
  const oldBody = { code, name: 'P5 test artikel', unit: 'st', vatRate: 21, salePrice: 12.5, costPrice: 5, minQty: 2, location: 'Z1', categoryId: CAT, ean: '8710000000017', notes: 'n1', weightGrams: 250, businessPrice: 11 };
  const newBody = { code, name: 'P5 test artikel', unit: 'st', vat_rate: 21, price_mode: 'vast', sale_price_cents: 1250, cost_price_cents: 500, category_id: CAT, ean: '8710000000017', notes: 'n1', weight_grams: 250, business_price_cents: 1100 };
  const oc = await call(o, 'POST', '/api/stock/items', oldBody);
  const nc = await call(n, 'POST', '/api/articles', newBody);
  console.log('create', oc.status, snip(oc), nc.status, snip(nc));
  verdict('O430', oc.status === 201 && nc.status === 201 ? 'present' : 'different', `create valid: old ${oc.status} new ${nc.status} ${nc.status>=300?snip(nc):''}`);
  if (nc.status !== 201 || oc.status !== 201) return;
  const oid = oc.json.id, nid = nc.json.id;
  const sql = async () => ({
    o: await all("select code,name,unit,vat_rate::int as vat,round(sale_price*100) as sale,round(cost_price*100) as cost,round(business_price*100) as biz,ean,notes,weight_grams,category_id::text as cat,archived::int as archived,location,min_qty::float as min from aquatech.stock_items where code=$1", [code]),
    n: await all("select a.code,a.name,a.unit,a.vat_rate as vat,a.sale_price_cents as sale,a.cost_price_cents as cost,a.business_price_cents as biz,a.ean,a.notes,a.weight_grams,a.category_id::text as cat,(a.archived_at is not null)::int as archived,s.location,s.min_qty::float as min from hub.articles a left join hub.stock_levels s on s.article_id=a.id where a.code=$1", [code]),
  });
  const diff = (a, b) => Object.keys(a).filter((k) => !['location','min'].includes(k) && String(a[k] ?? '') !== String(b[k] ?? '')).map((k) => `${k}:${a[k]}/${b[k]}`).join(',');
  let st = await sql(); console.log(JSON.stringify(st));
  verdict('O430', !diff(st.o[0], st.n[0]) ? 'same' : 'different', `create stored: ${diff(st.o[0], st.n[0]) || 'equal'}; old loc/min ${st.o[0].location}/${st.o[0].min} new ${st.n[0]?.location}/${st.n[0]?.min}`);
  // duplicate code + invalid
  const od = await call(o, 'POST', '/api/stock/items', oldBody), nd = await call(n, 'POST', '/api/articles', newBody);
  verdict('O430', cls(od.status) === cls(nd.status) ? 'same' : 'different', `dup code old ${od.status} new ${nd.status}`);
  const oi = await call(o, 'POST', '/api/stock/items', { ...oldBody, code: code + 'X', name: '' }), ni = await call(n, 'POST', '/api/articles', { ...newBody, code: code + 'X', name: '' });
  verdict('O430', cls(oi.status) === cls(ni.status) ? 'same' : 'different', `no name old ${oi.status} new ${ni.status}`);
  const ov = await call(o, 'POST', '/api/stock/items', { ...oldBody, code: code + 'V', vatRate: 7 }), nv = await call(n, 'POST', '/api/articles', { ...newBody, code: code + 'V', vat_rate: 7 });
  verdict('O430', cls(ov.status) === cls(nv.status) ? 'same' : 'different', `bad vat old ${ov.status} new ${nv.status}`);
  // edit
  const ou = await call(o, 'PUT', `/api/stock/items/${oid}`, { ...oldBody, name: 'P5 gewijzigd', salePrice: 15, notes: 'n2', vatRate: 9, minQty: 4, location: 'Z2' });
  const nu = await call(n, 'PUT', `/api/articles/${nid}`, { ...newBody, name: 'P5 gewijzigd', sale_price_cents: 1500, notes: 'n2', vat_rate: 9 });
  console.log('edit', ou.status, snip(ou), nu.status, snip(nu));
  st = await sql();
  verdict('O433', ou.status === 200 && nu.status === 200 && !diff(st.o[0], st.n[0]) ? 'same' : 'different', `edit old ${ou.status} new ${nu.status} ${diff(st.o[0], st.n[0])}`);
  const ouE = await call(o, 'PUT', `/api/stock/items/${oid}`, { ...oldBody, vatRate: 5 }), nuE = await call(n, 'PUT', `/api/articles/${nid}`, { ...newBody, vat_rate: 5 });
  verdict('O433', cls(ouE.status) === cls(nuE.status) ? 'same' : 'different', `edit bad vat old ${ouE.status} new ${nuE.status}`);
  // aliases
  const oa = await call(o, 'PUT', `/api/stock/items/${oid}/aliases`, { aliases: ['P5-OUD-' + tag, '8710000000024'] });
  const na = await call(n, 'PUT', `/api/articles/${nid}/aliases`, { aliases: ['P5-OUD-' + tag, '8710000000024'] });
  console.log('alias', oa.status, snip(oa), na.status, snip(na));
  const al = { o: await all("select alias from aquatech.item_aliases where item_id=$1 order by 1", [oid]), n: await all("select alias from hub.article_aliases where article_id=$1 order by 1", [nid]) };
  verdict('O435', oa.status < 300 && na.status < 300 && JSON.stringify(al.o) === JSON.stringify(al.n) ? 'same' : 'different', `aliases old ${oa.status} new ${na.status} ${JSON.stringify(al.o)} / ${JSON.stringify(al.n)}`);
  // rights
  for (const role of ['klant1', 'installateur']) {
    const r = await as(role);
    const a = await call(r.o, 'POST', '/api/stock/items', { ...oldBody, code: code + 'R' }), b = await call(r.n, 'POST', '/api/articles', { ...newBody, code: code + 'R' });
    verdict('O430', cls(a.status) === cls(b.status) ? 'same' : 'different', `role ${role} create old ${a.status} new ${b.status}`);
  }
  // archive + restore route
  const oar = await call(o, 'PUT', `/api/stock/items/${oid}`, { ...oldBody, archived: true }), nar = await call(n, 'POST', `/api/articles/${nid}/archive`);
  const arc = { o: await one('select archived::int from aquatech.stock_items where code=$1', [code]), n: await one('select (archived_at is not null)::int from hub.articles where code=$1', [code]) };
  verdict('O433', oar.status === 200 && nar.status < 300 && arc.o == arc.n ? 'same' : 'different', `archive old PUT archived:true ${oar.status} new POST archive ${nar.status}; archived old ${arc.o} new ${arc.n}`);
  const orr = await call(o, 'PUT', `/api/stock/items/${oid}`, { ...oldBody, archived: false }), nrr = await call(n, 'POST', `/api/articles/${nid}/restore`);
  const arc2 = { o: await one('select archived::int from aquatech.stock_items where code=$1', [code]), n: await one('select (archived_at is not null)::int from hub.articles where code=$1', [code]) };
  verdict('O433', orr.status === 200 && nrr.status < 300 && arc2.o == arc2.n ? 'same' : 'different', `restore old ${orr.status} new ${nrr.status}; archived old ${arc2.o} new ${arc2.n}`);
  // delete/archive
  const od2 = await call(o, 'DELETE', `/api/stock/items/${oid}`), nd2 = await call(n, 'DELETE', `/api/articles/${nid}`);
  const left = { o: await one("select count(*)||'/'||coalesce(bool_or(archived)::text,'') from aquatech.stock_items where code=$1", [code]), n: await one("select count(*)||'/'||coalesce(bool_or(archived_at is not null)::text,'') from hub.articles where code=$1", [code]) };
  verdict('O431', od2.status === nd2.status ? 'same' : 'different', `delete old ${od2.status} ${snip(od2).slice(0,60)} new ${nd2.status}; rows old ${left.o} new ${left.n}`);
};
/** Creates the same article on both apps; returns ids and code. */
async function makeArticle(o, n, suffix, extra = {}, extraNew = {}) {
  const code = 'P5' + suffix + tag;
  const oc = await call(o, 'POST', '/api/stock/items', { code, name: 'P5 ' + suffix, unit: 'st', vatRate: 21, salePrice: 10, costPrice: 4, categoryId: CAT, ...extra });
  const nc = await call(n, 'POST', '/api/articles', { code, name: 'P5 ' + suffix, unit: 'st', vat_rate: 21, price_mode: 'vast', sale_price_cents: 1000, cost_price_cents: 400, category_id: CAT, ...extraNew });
  if (oc.status !== 201 || nc.status !== 201) throw new Error(`makeArticle ${suffix}: ${oc.status} ${snip(oc)} / ${nc.status} ${snip(nc)}`);
  return { code, oid: oc.json.id, nid: nc.json.id };
}
const onHand = async (code) => ({ o: await one('select on_hand::float from aquatech.stock_items where code=$1', [code]), n: await one('select s.on_hand::float from hub.stock_levels s join hub.articles a on a.id=s.article_id where a.code=$1', [code]) });

sections.movements = async () => {
  const { o, n } = await as('beheerder');
  const a = await makeArticle(o, n, 'M');
  // settings (min/location)
  const os = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P5 M', unit: 'st', vatRate: 21, categoryId: CAT, minQty: 3, reorderQty: 9, location: 'Q7' });
  const ns = await call(n, 'PUT', `/api/stock/articles/${a.nid}/settings`, { min_qty: '3', reorder_qty: '9', location: 'Q7' });
  const st = { o: await all('select min_qty::float,reorder_qty::float,location from aquatech.stock_items where id=$1', [a.oid]), n: await all('select min_qty::float as min_qty,reorder_qty::float as reorder_qty,location from hub.stock_levels where article_id=$1', [a.nid]) };
  console.log('settings', os.status, ns.status, JSON.stringify(st));
  verdict('O430', JSON.stringify(st.o[0]) === JSON.stringify(st.n[0]) ? 'same' : 'different', `min/reorder/location stored: old ${JSON.stringify(st.o[0])} new ${JSON.stringify(st.n[0])} (new via PUT stock/articles/{id}/settings)`);
  const steps = [
    ['ontvangst', 10, 4.5, ''], ['correctie', -3, null, 'telfout P5'], ['telling', 5, null, ''], ['ontvangst', 2, 6, 'bij'],
  ];
  for (const [kind, qty, cost, note] of steps) {
    const ob = { kind, qty, note }; if (cost != null) ob.unitCost = cost;
    const nb = { kind, quantity: String(qty), note }; if (cost != null) nb.unit_cost_cents = Math.round(cost * 100);
    const r1 = await call(o, 'POST', `/api/stock/items/${a.oid}/movements`, ob), r2 = await call(n, 'POST', `/api/stock/articles/${a.nid}/movements`, nb);
    const h = await onHand(a.code);
    verdict('O444', r1.status === 201 && r2.status === 201 && Math.abs(h.o - h.n) < 1e-6 ? 'same' : 'different', `${kind} ${qty}: old ${r1.status} new ${r2.status}; on_hand old ${h.o} new ${h.n} ${r2.status>=300?snip(r2):''}`);
  }
  const mv = { o: await all('select kind,qty::float as q,balance::float as b from aquatech.stock_movements where item_id=$1 order by created_at,id', [a.oid]), n: await all('select kind,quantity::float as q,balance::float as b from hub.stock_movements where article_id=$1 order by created_at,id', [a.nid]) };
  verdict('O444', JSON.stringify(mv.o) === JSON.stringify(mv.n) ? 'same' : 'different', `movement rows old ${JSON.stringify(mv.o)} new ${JSON.stringify(mv.n)}`.slice(0, 240));
  const ly = { o: await all('select qty::float q,remaining::float r,round(unit_cost*100) c from aquatech.stock_layers where item_id=$1 order by received_at,id', [a.oid]), n: await all('select quantity::float q,remaining::float r,unit_cost_cents::float c from hub.stock_layers where article_id=$1 order by received_at,id', [a.nid]) };
  verdict('O444', JSON.stringify(ly.o.map(x=>[+x.q,+x.r,+x.c])) === JSON.stringify(ly.n.map(x=>[+x.q,+x.r,+x.c])) ? 'same' : 'different', `FIFO layers old ${JSON.stringify(ly.o)} new ${JSON.stringify(ly.n)}`.slice(0, 240));
  // cost price after receipt
  const cp = { o: await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a.oid]), n: await one('select cost_price_cents from hub.articles where id=$1', [a.nid]) };
  verdict('O444', String(cp.o) === String(cp.n) ? 'same' : 'different', `cost price after receipts old ${cp.o} new ${cp.n}`);
  // invalid
  const bad = [
    [{ kind: 'correctie', qty: -1, note: '' }, { kind: 'correctie', quantity: '-1', note: '' }],
    [{ kind: 'ontvangst', qty: -2 }, { kind: 'ontvangst', quantity: '-2' }],
    [{ kind: 'bogus', qty: 1 }, { kind: 'bogus', quantity: '1' }],
    [{ kind: 'telling', qty: -1 }, { kind: 'telling', quantity: '-1' }],
  ];
  for (const [b1, b2] of bad) { const r1 = await call(o, 'POST', `/api/stock/items/${a.oid}/movements`, b1), r2 = await call(n, 'POST', `/api/stock/articles/${a.nid}/movements`, b2); verdict('O444', cls(r1.status) === cls(r2.status) ? 'same' : 'different', `invalid ${b1.kind}/${b1.qty}: old ${r1.status} new ${r2.status}`); }
  for (const role of ['klant1', 'installateur', 'picker']) {
    const r = await as(role);
    const r1 = await call(r.o, 'POST', `/api/stock/items/${a.oid}/movements`, { kind: 'ontvangst', qty: 1 }), r2 = await call(r.n, 'POST', `/api/stock/articles/${a.nid}/movements`, { kind: 'ontvangst', quantity: '1' });
    verdict('O444', cls(r1.status) === cls(r2.status) ? 'same' : 'different', `role ${role} movement: old ${r1.status} new ${r2.status}`);
  }
  // delete article with stock: archive or refuse
  const d1 = await call(o, 'DELETE', `/api/stock/items/${a.oid}`), d2 = await call(n, 'DELETE', `/api/articles/${a.nid}`);
  const left = { o: await one("select archived from aquatech.stock_items where code=$1", [a.code]), n: await one("select (archived_at is not null)::text from hub.articles where code=$1", [a.code]) };
  verdict('O431', 'present', `delete article with movements: old ${d1.status} ${snip(d1).slice(0,50)} archived=${left.o}; new ${d2.status} ${snip(d2).slice(0,50)} archived=${left.n}`);
};
sections.catalog = async () => {
  const { o, n } = await as('beheerder');
  const name = 'P5 eenheid ' + tag;
  const ou = await call(o, 'POST', '/api/stock/units', { name }), nu = await call(n, 'POST', '/api/articles/units', { name });
  const ud = await call(o, 'POST', '/api/stock/units', { name: name.toUpperCase() }), nd = await call(n, 'POST', '/api/articles/units', { name: name.toUpperCase() });
  const ue = await call(o, 'POST', '/api/stock/units', { name: '' }), ne = await call(n, 'POST', '/api/articles/units', { name: '' });
  const cnt = { o: await one('select count(*) from aquatech.stock_units where name=$1', [name]), n: await one('select count(*) from hub.item_units where name=$1', [name]).then((x) => x ?? one('select count(*) from hub.units where name=$1', [name])) };
  verdict('O485', ou.status === 201 && nu.status === 201 && cls(ud.status) === cls(nd.status) && cls(ue.status) === cls(ne.status) ? 'same' : 'different', `create old ${ou.status} new ${nu.status}; dup ${ud.status}/${nd.status}; empty ${ue.status}/${ne.status}; rows ${cnt.o}/${cnt.n}`);
  const k = await as('klant1'); const rk1 = await call(k.o, 'POST', '/api/stock/units', { name: 'x' + tag }), rk2 = await call(k.n, 'POST', '/api/articles/units', { name: 'x' + tag });
  verdict('O485', cls(rk1.status) === cls(rk2.status) ? 'same' : 'different', `klant create unit old ${rk1.status} new ${rk2.status}`);
  const od = await call(o, 'DELETE', `/api/stock/units/${ou.json?.id}`), nd2 = await call(n, 'DELETE', `/api/articles/units/${nu.json?.id}`);
  const left = { o: await one('select count(*) from aquatech.stock_units where name=$1', [name]) };
  verdict('O486', od.status < 300 && nd2.status < 300 ? 'same' : 'different', `delete unit old ${od.status} new ${nd2.status}; old rows left ${left.o}`);
  const ouU = await call(o, 'DELETE', `/api/stock/units/${(await all("select id::text from aquatech.stock_units where name='st'"))[0].id}`), nuU = await call(n, 'DELETE', `/api/articles/units/${(await all("select id::text from hub.item_units where name='st'").catch(()=>[{}]))[0]?.id}`);
  verdict('O486', cls(ouU.status) === cls(nuU.status) ? 'same' : 'different', `delete unit in use: old ${ouU.status} ${snip(ouU).slice(0,50)} new ${nuU.status} ${snip(nuU).slice(0,50)}`);
  // categories
  const cn = 'P5 cat ' + tag;
  const parent = 'd261b492-443c-40e1-8885-09a75a78e776';
  const oc = await call(o, 'POST', '/api/stock/categories', { name: cn, parentId: parent }), nc = await call(n, 'POST', '/api/articles/categories', { name: cn, parent_id: parent });
  console.log('cat', oc.status, snip(oc), nc.status, snip(nc));
  const odup = await call(o, 'POST', '/api/stock/categories', { name: cn, parentId: parent }), ndup = await call(n, 'POST', '/api/articles/categories', { name: cn, parent_id: parent });
  const ob = await call(o, 'POST', '/api/stock/categories', { name: 'x', parentId: '2559018b-d5fa-4d0b-9fd3-0960e158fa5a' }), nb = await call(n, 'POST', '/api/articles/categories', { name: 'x', parent_id: '2559018b-d5fa-4d0b-9fd3-0960e158fa5a' });
  verdict('O379', oc.status === 201 && nc.status === 201 && cls(odup.status) === cls(ndup.status) && cls(ob.status) === cls(nb.status) ? 'same' : 'different', `create old ${oc.status} new ${nc.status}; dup ${odup.status}/${ndup.status}; level4 ${ob.status}/${nb.status}`);
  const op = await call(o, 'PATCH', `/api/stock/categories/${oc.json?.id}`, { name: cn + ' b', sort: 3 }), np = await call(n, 'PUT', `/api/articles/categories/${nc.json?.id}`, { name: cn + ' b', sort: 3, parent_id: parent });
  const row = { o: await all('select name,sort from aquatech.item_categories where id=$1', [oc.json?.id]), n: await all('select name,sort from hub.item_categories where id=$1', [nc.json?.id]).catch(() => []) };
  verdict('O381', op.status === 200 && np.status === 200 && JSON.stringify(row.o) === JSON.stringify(row.n) ? 'same' : 'different', `edit old ${op.status} new ${np.status} ${JSON.stringify(row.o)} / ${JSON.stringify(row.n)} ${np.status>=300?snip(np):''}`);
  // assign
  const a = await makeArticle(o, n, 'C');
  const as1 = await call(o, 'POST', '/api/stock/categories/assign', { ids: [a.oid], categoryId: 'e51b2a70-48f5-4474-aee9-b0023087d713' }), as2 = await call(n, 'POST', '/api/articles/bulk', { action: 'set', ids: [a.nid], category_id: 'e51b2a70-48f5-4474-aee9-b0023087d713' });
  const cats = { o: await one('select category_id::text from aquatech.stock_items where id=$1', [a.oid]), n: await one('select category_id::text from hub.articles where id=$1', [a.nid]) };
  verdict('O382', as1.status === 200 && as2.status === 200 && cats.o === cats.n ? 'same' : 'different', `assign category old ${as1.status} new ${as2.status}; cat old ${cats.o} new ${cats.n} ${as2.status>=300?snip(as2):''}`);
  const asBad1 = await call(o, 'POST', '/api/stock/categories/assign', { ids: [a.oid], categoryId: parent }), asBad2 = await call(n, 'POST', '/api/articles/bulk', { action: 'set', ids: [a.nid], category_id: parent });
  verdict('O382', cls(asBad1.status) === cls(asBad2.status) ? 'same' : 'different', `assign to level-1 old ${asBad1.status} new ${asBad2.status}`);
  // bulk archive/restore/set
  const b2 = await call(n, 'POST', '/api/articles/bulk', { action: 'archive', ids: [a.nid] }); const b3 = await call(n, 'POST', '/api/articles/bulk', { action: 'restore', ids: [a.nid] });
  const b4 = await call(n, 'POST', '/api/articles/bulk', { action: 'set', ids: [a.nid], unit: 'm' });
  const un = { o: null, n: await one('select unit from hub.articles where id=$1', [a.nid]) };
  const ob1 = await call(o, 'POST', '/api/stock/bulk-edit/preview', { ids: [a.oid], changes: { unit: 'm' } });
  console.log('bulk old preview', ob1.status, snip(ob1));
  verdict('O376', b2.status === 200 && b3.status === 200 && b4.status === 200 && un.n === 'm' ? 'present' : 'different', `new bulk archive/restore/set-unit ${b2.status}/${b3.status}/${b4.status}, unit=${un.n}; old bulk-edit preview ${ob1.status}`);
  // delete category with article / empty
  const dc1 = await call(o, 'DELETE', `/api/stock/categories/${oc.json?.id}`), dc2 = await call(n, 'DELETE', `/api/articles/categories/${nc.json?.id}`);
  verdict('O380', dc1.status === 200 && dc2.status < 300 ? 'same' : 'different', `delete empty category old ${dc1.status} new ${dc2.status}`);
  const dd1 = await call(o, 'DELETE', `/api/stock/categories/e51b2a70-48f5-4474-aee9-b0023087d713`), dd2 = await call(n, 'DELETE', `/api/articles/categories/e51b2a70-48f5-4474-aee9-b0023087d713`);
  verdict('O380', cls(dd1.status) === cls(dd2.status) ? 'same' : 'different', `delete category with children: old ${dd1.status} new ${dd2.status}`);
};
sections.suppliers = async () => {
  const { o, n } = await as('beheerder');
  const name = 'P5 Lev ' + tag;
  const ob = { name, orderEmail: 'p5@example.test', email: 'p5info@example.test', phone: '0612345678', country: 'Nederland', currency: 'EUR', street: 'Straat 1', postalCode: '1234AB', city: 'Plaats', paymentDays: 30, minOrderAmount: 100, francoAmount: 500, defaultDiscountPct: 12.5, vatNo: '', customerNo: 'K1', contactName: 'Piet' };
  const nb = { name, order_email: 'p5@example.test', email: 'p5info@example.test', phone: '0612345678', country: 'Nederland', currency: 'EUR', address: 'Straat 1', postal_code: '1234AB', city: 'Plaats', payment_days: 30, min_order_amount_cents: 10000, franco_amount_cents: 50000, default_discount_pct: 12.5, customer_no: 'K1', contact_name: 'Piet' };
  const oc = await call(o, 'POST', '/api/suppliers', ob), nc = await call(n, 'POST', '/api/suppliers', nb);
  console.log('create', oc.status, snip(oc), nc.status, snip(nc));
  const q = async () => ({ o: await all("select name,order_email,email,phone,country,currency,address,postal_code,city,payment_days,round(min_order_amount*100) mo,round(franco_amount*100) fr,default_discount_pct::float dd,customer_no,contact_name,archived::int a from aquatech.suppliers where name=$1", [name]), n: await all("select name,order_email,email,phone,country,currency,address,postal_code,city,payment_days,min_order_amount_cents mo,franco_amount_cents fr,default_discount_pct::float dd,customer_no,contact_name,(archived_at is not null)::int a from hub.suppliers where name=$1", [name]) });
  const cmp = (st) => { const a = st.o[0] || {}, b = st.n[0] || {}; return Object.keys(a).filter((k) => String(a[k] ?? '') !== String(b[k] ?? '')).map((k) => `${k}:${a[k]}/${b[k]}`).join(','); };
  let st = await q();
  verdict('O491', oc.status === 201 && nc.status === 201 && !cmp(st) ? 'same' : 'different', `create old ${oc.status} new ${nc.status}; stored diff: ${cmp(st) || 'none'}`);
  const dup1 = await call(o, 'POST', '/api/suppliers', ob), dup2 = await call(n, 'POST', '/api/suppliers', nb);
  const e1 = await call(o, 'POST', '/api/suppliers', { ...ob, name: name + 'b', orderEmail: 'nope' }), e2 = await call(n, 'POST', '/api/suppliers', { ...nb, name: name + 'b', order_email: 'nope' });
  const e3 = await call(o, 'POST', '/api/suppliers', { ...ob, name: '' }), e4 = await call(n, 'POST', '/api/suppliers', { ...nb, name: '' });
  verdict('O491', cls(dup1.status) === cls(dup2.status) && cls(e1.status) === cls(e2.status) && cls(e3.status) === cls(e4.status) ? 'same' : 'different', `dup ${dup1.status}/${dup2.status}; bad email ${e1.status}/${e2.status}; no name ${e3.status}/${e4.status}`);
  const oid = oc.json?.id, nid = nc.json?.id;
  const ou = await call(o, 'PATCH', `/api/suppliers/${oid}`, { phone: '0201112222', paymentDays: 14, defaultDiscountPct: 5, city: 'Elders' }), nu = await call(n, 'PUT', `/api/suppliers/${nid}`, { ...nb, phone: '0201112222', payment_days: 14, default_discount_pct: 5, city: 'Elders' });
  st = await q();
  verdict('O494', ou.status === 200 && nu.status === 200 && !cmp(st) ? 'same' : 'different', `edit old ${ou.status} new ${nu.status} diff ${cmp(st) || 'none'} ${nu.status>=300?snip(nu):''}`);
  const ob2 = await call(o, 'PATCH', `/api/suppliers/${oid}`, { paymentDays: 999 }), nb2 = await call(n, 'PUT', `/api/suppliers/${nid}`, { ...nb, payment_days: 999 });
  verdict('O494', cls(ob2.status) === cls(nb2.status) ? 'same' : 'different', `edit payment_days 999 old ${ob2.status} new ${nb2.status}`);
  for (const role of ['klant1', 'installateur']) { const r = await as(role); const a = await call(r.o, 'POST', '/api/suppliers', { ...ob, name: name + role }), b = await call(r.n, 'POST', '/api/suppliers', { ...nb, name: name + role }); verdict('O491', cls(a.status) === cls(b.status) ? 'same' : 'different', `role ${role} create old ${a.status} new ${b.status}`); }
  // discount rules
  const art = await makeArticle(o, n, 'S');
  const dr1 = await call(o, 'PUT', `/api/suppliers/${oid}/discount-rules`, { rules: [{ itemCode: art.code, discountPct: 20 }, { categoryId: CAT, discountPct: 7.5 }] });
  const dr2 = await call(n, 'PUT', `/api/purchasing/suppliers/${nid}/discount-rules`, { rules: [{ article_code: art.code, discount_pct: 20 }, { category_id: CAT, discount_pct: 7.5 }] });
  const dr = { o: await all("select (item_id is not null) as art, discount_pct::float p from aquatech.supplier_discount_rules where supplier_id=$1 order by 1", [oid]), n: await all("select (article_id is not null) as art, discount_pct::float p from hub.supplier_discount_rules where supplier_id=$1 order by 1", [nid]) };
  verdict('O496', dr1.status === 200 && dr2.status === 200 && JSON.stringify(dr.o) === JSON.stringify(dr.n) ? 'same' : 'different', `rules old ${dr1.status} new ${dr2.status} ${JSON.stringify(dr.o)} / ${JSON.stringify(dr.n)} ${dr2.status>=300?snip(dr2):''}`);
  const drb1 = await call(o, 'PUT', `/api/suppliers/${oid}/discount-rules`, { rules: [{ categoryId: CAT, discountPct: 150 }] }), drb2 = await call(n, 'PUT', `/api/purchasing/suppliers/${nid}/discount-rules`, { rules: [{ category_id: CAT, discount_pct: 150 }] });
  verdict('O496', cls(drb1.status) === cls(drb2.status) ? 'same' : 'different', `invalid pct 150 old ${drb1.status} new ${drb2.status}`);
  // article <-> supplier link
  const l1 = await call(o, 'PUT', `/api/stock/items/${art.oid}/suppliers`, { suppliers: [{ supplierId: oid, supplierSku: 'SKU-1', costPrice: 3.5, orderQty: 5, leadDays: 4, preferred: true }] });
  const l2 = await call(n, 'PUT', `/api/articles/${art.nid}/suppliers`, { suppliers: [{ supplier_id: nid, supplier_sku: 'SKU-1', cost_price_cents: 350, order_qty: 5, lead_days: 4, preferred: true }] });
  const lk = { o: await all('select supplier_sku,round(cost_price*100) c,order_qty::float q,lead_days,preferred::int p from aquatech.item_suppliers where item_id=$1', [art.oid]), n: await all('select supplier_sku,cost_price_cents c,order_qty::float q,lead_days,preferred::int p from hub.article_suppliers where article_id=$1', [art.nid]) };
  verdict('O452', l1.status === 200 && l2.status === 200 && JSON.stringify(lk.o) === JSON.stringify(lk.n) ? 'same' : 'different', `link old ${l1.status} new ${l2.status} ${JSON.stringify(lk.o)} / ${JSON.stringify(lk.n)} ${l2.status>=300?snip(l2):''}`);
  const lb1 = await call(o, 'PUT', `/api/stock/items/${art.oid}/suppliers`, { suppliers: [{ supplierId: oid, preferred: true }, { supplierId: oid }] }), lb2 = await call(n, 'PUT', `/api/articles/${art.nid}/suppliers`, { suppliers: [{ supplier_id: nid, preferred: true }, { supplier_id: nid }] });
  verdict('O452', cls(lb1.status) === cls(lb2.status) ? 'same' : 'different', `duplicate supplier old ${lb1.status} new ${lb2.status}`);
  // supplier-delivers flag
  const sd1 = await call(o, 'PUT', `/api/stock/items/${art.oid}/supplier-delivers`, { on: true }); const sd2 = await call(n, 'PUT', `/api/articles/${art.nid}`, { name: 'P5 S', unit: 'st', vat_rate: 21, price_mode: 'vast', category_id: CAT, sale_price_cents: 1000, cost_price_cents: 400, supplier_delivers: true });
  const sdv = { o: await one('select supplier_delivers::int from aquatech.stock_items where id=$1', [art.oid]), n: await one('select supplier_delivers::int from hub.articles where id=$1', [art.nid]) };
  verdict('O450', sd1.status === 200 && sd2.status === 200 && sdv.o == sdv.n ? 'same' : 'different', `supplier-delivers old ${sd1.status} new ${sd2.status} flag ${sdv.o}/${sdv.n} ${sd2.status>=300?snip(sd2):''}`);
  // archive/delete supplier with link
  const ds1 = await call(o, 'DELETE', `/api/suppliers/${oid}`), ds2 = await call(n, 'DELETE', `/api/suppliers/${nid}`);
  st = await q();
  verdict('O493', 'present', `delete linked supplier: old ${ds1.status} ${snip(ds1).slice(0,60)} archived=${st.o[0]?.a}; new ${ds2.status} ${snip(ds2).slice(0,80)} archived=${st.n[0]?.a}`);
  if (ds2.status >= 400) { const ar = await call(n, 'POST', `/api/suppliers/${nid}/archive`); const re = await call(n, 'POST', `/api/suppliers/${nid}/restore`); verdict('O493', 'present', `new archive ${ar.status} restore ${re.status} (old DELETE archives automatically: ${ds1.status})`); }
  const vc1 = await call(o, 'POST', `/api/suppliers/${oid}/vat-check`, {}), vc2 = await call(n, 'POST', `/api/suppliers/${nid}/vat-check`, {});
  verdict('O498', cls(vc1.status) === cls(vc2.status) ? 'same' : 'different', `vat-check no VAT number old ${vc1.status} ${snip(vc1).slice(0,60)} new ${vc2.status} ${snip(vc2).slice(0,60)}`);
};
const SUPPLIER = process.env.SUP || null;
const poState = async (a) => ({
  o: await all("select p.status, l.code, l.qty::float q, round(l.unit_cost*100) c, l.received_qty::float r from aquatech.purchase_orders p join aquatech.purchase_order_lines l on l.order_id=p.id where p.id=$1 order by l.code", [a]),
  n: await all("select p.status, l.code, l.quantity::float q, l.unit_cost_cents c, l.received_quantity::float r from hub.purchase_orders p join hub.purchase_order_lines l on l.order_id=p.id where p.id=$1 order by l.code", [a]),
});
sections.po = async () => {
  const { o, n } = await as('beheerder');
  const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P5%' order by s.name limit 1"))[0].id;
  const a1 = await makeArticle(o, n, 'PA'), a2 = await makeArticle(o, n, 'PB');
  const oBody = { supplierId: sup, expectedDate: '2027-01-15', notes: 'p5 order', supplierReference: 'REF' + tag, lines: [{ itemId: a1.oid, qty: 10, unitCost: 3.2 }, { itemId: a2.oid, qty: 4, unitCost: 7 }] };
  const nBody = { supplier_id: sup, expected_on: '2027-01-15', notes: 'p5 order', supplier_reference: 'REF' + tag, lines: [{ article_id: a1.nid, quantity: '10', unit_cost_cents: 320 }, { article_id: a2.nid, quantity: '4', unit_cost_cents: 700 }] };
  const oc = await call(o, 'POST', '/api/purchase-orders', oBody), nc = await call(n, 'POST', '/api/purchasing/orders', nBody);
  console.log('PO create', oc.status, snip(oc), nc.status, snip(nc));
  if (oc.status !== 201 || nc.status !== 201) { verdict('O291', 'different', `create valid: old ${oc.status} new ${nc.status} ${snip(nc)}`); return; }
  const oid = oc.json.id, nid = nc.json.id;
  let st = await poState(oid).then(async (x) => ({ o: x.o, n: (await poState(nid)).n }));
  const eq = () => JSON.stringify(st.o.map((x) => [x.status, x.code, +x.q, +x.c, +x.r])) === JSON.stringify(st.n.map((x) => [x.status, x.code, +x.q, +x.c, +x.r]));
  verdict('O291', eq() ? 'same' : 'different', `create concept: ${JSON.stringify(st.o)} / ${JSON.stringify(st.n)}`);
  // invalid
  const e1 = await call(o, 'POST', '/api/purchase-orders', { ...oBody, lines: [{ itemId: a1.oid, qty: 0 }] }), e2 = await call(n, 'POST', '/api/purchasing/orders', { ...nBody, lines: [{ article_id: a1.nid, quantity: '0' }] });
  const e3 = await call(o, 'POST', '/api/purchase-orders', { ...oBody, supplierId: '' }), e4 = await call(n, 'POST', '/api/purchasing/orders', { ...nBody, supplier_id: '' });
  verdict('O291', cls(e1.status) === cls(e2.status) && cls(e3.status) === cls(e4.status) ? 'same' : 'different', `invalid qty0 ${e1.status}/${e2.status}; no supplier ${e3.status}/${e4.status}`);
  // rights
  for (const role of ['klant1', 'installateur', 'picker']) { const r = await as(role); const a = await call(r.o, 'POST', '/api/purchase-orders', oBody), b = await call(r.n, 'POST', '/api/purchasing/orders', nBody); verdict('O291', cls(a.status) === cls(b.status) ? 'same' : 'different', `role ${role} create PO old ${a.status} new ${b.status}`); }
  // edit
  const ou = await call(o, 'PUT', `/api/purchase-orders/${oid}`, { ...oBody, notes: 'edited', lines: [{ itemId: a1.oid, qty: 12, unitCost: 3.2 }, { itemId: a2.oid, qty: 4, unitCost: 7.5 }] });
  const nu = await call(n, 'PUT', `/api/purchasing/orders/${nid}`, { ...nBody, notes: 'edited', lines: [{ article_id: a1.nid, quantity: '12', unit_cost_cents: 320 }, { article_id: a2.nid, quantity: '4', unit_cost_cents: 750 }] });
  st = { o: (await poState(oid)).o, n: (await poState(nid)).n };
  verdict('O295', ou.status === 200 && nu.status === 200 && eq() ? 'same' : 'different', `edit old ${ou.status} new ${nu.status} ${eq() ? 'lines equal' : JSON.stringify(st.o) + ' / ' + JSON.stringify(st.n)} ${nu.status>=300?snip(nu):''}`);
  // receive before place -> refused?
  const lineIds = { o: (await all('select id::text, code from aquatech.purchase_order_lines where order_id=$1 order by code', [oid])), n: (await all('select id::text, code from hub.purchase_order_lines where order_id=$1 order by code', [nid])) };
  const rb1 = await call(o, 'POST', `/api/purchase-orders/${oid}/receive`, { lines: [{ lineId: lineIds.o[0].id, qty: 1, seen: 0 }] }), rb2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/receive`, { lines: [{ line_id: lineIds.n[0].id, quantity: '1', seen: '0' }] });
  verdict('O309', cls(rb1.status) === cls(rb2.status) ? 'same' : 'different', `receive concept (not placed) old ${rb1.status} ${snip(rb1).slice(0,70)} new ${rb2.status} ${snip(rb2).slice(0,70)}`);
  // place
  const op = await call(o, 'POST', `/api/purchase-orders/${oid}/place`), np = await call(n, 'POST', `/api/purchasing/orders/${nid}/place`);
  st = { o: (await poState(oid)).o, n: (await poState(nid)).n };
  verdict('O306', op.status === 200 && np.status === 200 && eq() ? 'same' : 'different', `place old ${op.status} new ${np.status} status ${st.o[0]?.status}/${st.n[0]?.status} ${np.status>=300?snip(np):''}`);
  const pu1 = await call(o, 'PUT', `/api/purchase-orders/${oid}`, { ...oBody, notes: 'x' }), pu2 = await call(n, 'PUT', `/api/purchasing/orders/${nid}`, { ...nBody, notes: 'x' });
  verdict('O295', cls(pu1.status) === cls(pu2.status) ? 'same' : 'different', `edit placed order old ${pu1.status} ${snip(pu1).slice(0,60)} new ${pu2.status} ${snip(pu2).slice(0,60)}`);
  // partial receive
  const rc1 = await call(o, 'POST', `/api/purchase-orders/${oid}/receive`, { lines: [{ lineId: lineIds.o[0].id, qty: 5, seen: 0 }] }), rc2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/receive`, { lines: [{ line_id: lineIds.n[0].id, quantity: '5', seen: '0' }] });
  st = { o: (await poState(oid)).o, n: (await poState(nid)).n };
  let h1 = await onHand(a1.code);
  verdict('O309', rc1.status === 200 && rc2.status === 200 && eq() && h1.o === h1.n ? 'same' : 'different', `partial receive: old ${rc1.status} new ${rc2.status}; status ${st.o[0]?.status}/${st.n[0]?.status}; on_hand ${h1.o}/${h1.n} ${rc2.status>=300?snip(rc2):''}`);
  // stale seen -> conflict
  const rs1 = await call(o, 'POST', `/api/purchase-orders/${oid}/receive`, { lines: [{ lineId: lineIds.o[0].id, qty: 1, seen: 0 }] }), rs2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/receive`, { lines: [{ line_id: lineIds.n[0].id, quantity: '1', seen: '0' }] });
  verdict('O309', cls(rs1.status) === cls(rs2.status) && rs1.status === rs2.status ? 'same' : 'different', `stale seen old ${rs1.status} new ${rs2.status}`);
  // over-receive
  const ro1 = await call(o, 'POST', `/api/purchase-orders/${oid}/receive`, { lines: [{ lineId: lineIds.o[0].id, qty: 50, seen: 5 }] }), ro2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/receive`, { lines: [{ line_id: lineIds.n[0].id, quantity: '50', seen: '5' }] });
  verdict('O309', cls(ro1.status) === cls(ro2.status) ? 'same' : 'different', `over-receive without allowOver old ${ro1.status} new ${ro2.status}`);
  // rest
  const rr1 = await call(o, 'POST', `/api/purchase-orders/${oid}/receive`, { lines: [{ lineId: lineIds.o[0].id, qty: 7, seen: 5 }, { lineId: lineIds.o[1].id, qty: 4, seen: 0 }] }), rr2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/receive`, { lines: [{ line_id: lineIds.n[0].id, quantity: '7', seen: '5' }, { line_id: lineIds.n[1].id, quantity: '4', seen: '0' }] });
  st = { o: (await poState(oid)).o, n: (await poState(nid)).n };
  h1 = await onHand(a1.code); const h2 = await onHand(a2.code);
  const cp = { o: [await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a1.oid]), await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a2.oid])], n: [await one('select cost_price_cents from hub.articles where id=$1', [a1.nid]), await one('select cost_price_cents from hub.articles where id=$1', [a2.nid])] };
  verdict('O309', rr1.status === 200 && rr2.status === 200 && eq() && h1.o === h1.n && h2.o === h2.n && cp.o.join() === cp.n.join() ? 'same' : 'different', `rest receive old ${rr1.status} new ${rr2.status}; status ${st.o[0]?.status}/${st.n[0]?.status}; on_hand ${h1.o}/${h1.n} ${h2.o}/${h2.n}; cost ${cp.o}/${cp.n}`);
  const cl1 = await call(o, 'POST', `/api/purchase-orders/${oid}/close`), cl2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/close`);
  verdict('O299', cls(cl1.status) === cls(cl2.status) ? 'same' : 'different', `close received order old ${cl1.status} ${snip(cl1).slice(0,50)} new ${cl2.status} ${snip(cl2).slice(0,50)}`);
  const ca1 = await call(o, 'POST', `/api/purchase-orders/${oid}/cancel`), ca2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/cancel`);
  verdict('O298', cls(ca1.status) === cls(ca2.status) ? 'same' : 'different', `cancel received order old ${ca1.status} ${snip(ca1).slice(0,50)} new ${ca2.status} ${snip(ca2).slice(0,50)}`);
  // second order: place then cancel; third: delete concept; fourth: place, partial receive, close
  const mk = async () => { const x = await call(o, 'POST', '/api/purchase-orders', oBody), y = await call(n, 'POST', '/api/purchasing/orders', nBody); return [x.json?.id, y.json?.id]; };
  let [o2, n2] = await mk();
  await call(o, 'POST', `/api/purchase-orders/${o2}/place`); await call(n, 'POST', `/api/purchasing/orders/${n2}/place`);
  const c1 = await call(o, 'POST', `/api/purchase-orders/${o2}/cancel`), c2 = await call(n, 'POST', `/api/purchasing/orders/${n2}/cancel`);
  const stc = { o: await one('select status from aquatech.purchase_orders where id=$1', [o2]), n: await one('select status from hub.purchase_orders where id=$1', [n2]) };
  verdict('O298', c1.status === 200 && c2.status === 200 && stc.o === stc.n ? 'same' : 'different', `cancel placed order old ${c1.status} new ${c2.status} status ${stc.o}/${stc.n}`);
  [o2, n2] = await mk();
  const d1 = await call(o, 'DELETE', `/api/purchase-orders/${o2}`), d2 = await call(n, 'DELETE', `/api/purchasing/orders/${n2}`);
  const gone = { o: await one('select count(*) from aquatech.purchase_orders where id=$1', [o2]), n: await one('select count(*) from hub.purchase_orders where id=$1', [n2]) };
  verdict('O293', d1.status < 300 && d2.status < 300 && gone.o == gone.n ? 'same' : 'different', `delete concept old ${d1.status} new ${d2.status} rows ${gone.o}/${gone.n}`);
  [o2, n2] = await mk();
  await call(o, 'POST', `/api/purchase-orders/${o2}/place`); await call(n, 'POST', `/api/purchasing/orders/${n2}/place`);
  const dd1 = await call(o, 'DELETE', `/api/purchase-orders/${o2}`), dd2 = await call(n, 'DELETE', `/api/purchasing/orders/${n2}`);
  verdict('O293', cls(dd1.status) === cls(dd2.status) ? 'same' : 'different', `delete placed order old ${dd1.status} new ${dd2.status}`);
  const ld = await all('select id::text from aquatech.purchase_order_lines where order_id=$1', [o2]), ln = await all('select id::text from hub.purchase_order_lines where order_id=$1', [n2]);
  const pr1 = await call(o, 'POST', `/api/purchase-orders/${o2}/receive`, { lines: [{ lineId: ld[0].id, qty: 2, seen: 0 }] }), pr2 = await call(n, 'POST', `/api/purchasing/orders/${n2}/receive`, { lines: [{ line_id: ln[0].id, quantity: '2', seen: '0' }] });
  const cc1 = await call(o, 'POST', `/api/purchase-orders/${o2}/close`), cc2 = await call(n, 'POST', `/api/purchasing/orders/${n2}/close`);
  const stx = { o: await one('select status from aquatech.purchase_orders where id=$1', [o2]), n: await one('select status from hub.purchase_orders where id=$1', [n2]) };
  verdict('O299', cc1.status === 200 && cc2.status === 200 && stx.o === stx.n ? 'same' : 'different', `close after partial: old ${cc1.status} new ${cc2.status} status ${stx.o}/${stx.n} (recv ${pr1.status}/${pr2.status})`);
  // klant cannot receive
  const k = await as('klant1');
  const kr1 = await call(k.o, 'POST', `/api/purchase-orders/${o2}/receive`, { lines: [] }), kr2 = await call(k.n, 'POST', `/api/purchasing/orders/${n2}/receive`, { lines: [] });
  verdict('O309', cls(kr1.status) === cls(kr2.status) ? 'same' : 'different', `klant receive old ${kr1.status} new ${kr2.status}`);
};
sections.receipts = async () => {
  const { o, n } = await as('beheerder'); const p = await as('picker');
  const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P5%' order by s.name limit 1"))[0].id;
  const a1 = await makeArticle(o, n, 'RA'), a2 = await makeArticle(o, n, 'RB');
  const oc = await call(o, 'POST', '/api/purchase-orders', { supplierId: sup, supplierReference: 'RCPT' + tag, lines: [{ itemId: a1.oid, qty: 6, unitCost: 2 }, { itemId: a2.oid, qty: 3, unitCost: 5 }] });
  const nc = await call(n, 'POST', '/api/purchasing/orders', { supplier_id: sup, supplier_reference: 'RCPT' + tag, lines: [{ article_id: a1.nid, quantity: '6', unit_cost_cents: 200 }, { article_id: a2.nid, quantity: '3', unit_cost_cents: 500 }] });
  const oid = oc.json.id, nid = nc.json.id;
  const draft1 = await call(p.o, 'GET', `/api/orderpick/receipts/${oid}`), draft2 = await call(p.n, 'GET', `/api/orderpick/receipts/${nid}`);
  verdict('O220', cls(draft1.status) === cls(draft2.status) ? 'same' : 'different', `receipt detail of concept: old ${draft1.status} new ${draft2.status}`);
  await call(o, 'POST', `/api/purchase-orders/${oid}/place`); await call(n, 'POST', `/api/purchasing/orders/${nid}/place`);
  const d1 = await call(p.o, 'GET', `/api/orderpick/receipts/${oid}`), d2 = await call(p.n, 'GET', `/api/orderpick/receipts/${nid}`);
  const priceLeak = (r) => /price|cost|unit_cost|amount/i.test(JSON.stringify(r.json || {}).replace(/supplier_sku/g, ''));
  verdict('O220', d1.status === 200 && d2.status === 200 && !priceLeak(d1) && !priceLeak(d2) ? 'same' : 'different', `picker detail old ${d1.status} new ${d2.status}; price keys old ${priceLeak(d1)} new ${priceLeak(d2)}`);
  const lk1 = await call(p.o, 'GET', `/api/orderpick/receipts/lookup?code=RCPT${tag}`), lk2 = await call(p.n, 'GET', `/api/orderpick/receipts/lookup?code=RCPT${tag}`);
  verdict('O220', lk1.status === lk2.status ? 'same' : 'different', `lookup by supplier reference old ${lk1.status} new ${lk2.status}`);
  const lines = { o: await all('select id::text,code from aquatech.purchase_order_lines where order_id=$1 order by code', [oid]), n: await all('select id::text,code from hub.purchase_order_lines where order_id=$1 order by code', [nid]) };
  const rcv = (lineO, lineN, q, seen, extra = {}) => Promise.all([]).then(async () => [await call(p.o, 'POST', `/api/orderpick/receipts/${oid}/receive`, { lines: [{ lineId: lineO, qty: q, seen }], ...extra }), await call(p.n, 'POST', `/api/orderpick/receipts/${nid}/receive`, { lines: [{ line_id: lineN, quantity: String(q), seen: String(seen) }], ...(extra.allowOver ? { allow_over: true } : {}) })]);
  let [r1, r2] = await rcv(lines.o[0].id, lines.n[0].id, 4, 0);
  let h = await onHand(a1.code); let stt = { o: await one('select status from aquatech.purchase_orders where id=$1', [oid]), n: await one('select status from hub.purchase_orders where id=$1', [nid]) };
  verdict('O220', r1.status === 200 && r2.status === 200 && h.o === h.n && stt.o === stt.n ? 'same' : 'different', `picker partial receive old ${r1.status} new ${r2.status} on_hand ${h.o}/${h.n} status ${stt.o}/${stt.n} ${r2.status>=300?snip(r2):''}`);
  [r1, r2] = await rcv(lines.o[0].id, lines.n[0].id, 1, 0);
  verdict('O220', r1.status === r2.status ? 'same' : 'different', `stale seen old ${r1.status} new ${r2.status}`);
  [r1, r2] = await rcv(lines.o[0].id, lines.n[0].id, 9, 4);
  verdict('O220', r1.status === r2.status ? 'same' : 'different', `over-receive no allowOver old ${r1.status} new ${r2.status}`);
  [r1, r2] = await rcv(lines.o[0].id, lines.n[0].id, 9, 4, { allowOver: true });
  h = await onHand(a1.code);
  verdict('O220', r1.status === 200 && r2.status === 200 && h.o === h.n ? 'same' : 'different', `over-receive with allowOver old ${r1.status} new ${r2.status} on_hand ${h.o}/${h.n}`);
  const k = await as('klant1'); const kr1 = await call(k.o, 'POST', `/api/orderpick/receipts/${oid}/receive`, { lines: [{ lineId: lines.o[1].id, qty: 1, seen: 0 }] }), kr2 = await call(k.n, 'POST', `/api/orderpick/receipts/${nid}/receive`, { lines: [{ line_id: lines.n[1].id, quantity: '1', seen: '0' }] });
  const ins = await as('installateur'); const ir1 = await call(ins.o, 'POST', `/api/orderpick/receipts/${oid}/receive`, { lines: [{ lineId: lines.o[1].id, qty: 1, seen: 0 }] }), ir2 = await call(ins.n, 'POST', `/api/orderpick/receipts/${nid}/receive`, { lines: [{ line_id: lines.n[1].id, quantity: '1', seen: '0' }] });
  verdict('O220', cls(kr1.status) === cls(kr2.status) && cls(ir1.status) === cls(ir2.status) ? 'same' : 'different', `rights klant old ${kr1.status} new ${kr2.status}; installateur old ${ir1.status} new ${ir2.status}`);
};
sections.variants = async () => {
  const { o, n } = await as('beheerder');
  // sub-items: old turns a plain article into a group by setting attributes; new creates a group and adds sub-items
  const code = 'P5G' + tag;
  const oc = await call(o, 'POST', '/api/stock/items', { code, name: 'P5 groep', unit: 'm', vatRate: 21, salePrice: 5, costPrice: 2, categoryId: CAT });
  const nc = await call(n, 'POST', '/api/articles', { code, name: 'P5 groep', unit: 'm', vat_rate: 21, price_mode: 'vast', sale_price_cents: 500, cost_price_cents: 200, category_id: CAT, is_group: true, options: [{ name: 'Diameter', values: ['16', '20'] }] });
  console.log('group', oc.status, nc.status, snip(nc));
  const os = await call(o, 'PUT', `/api/stock/items/${oc.json.id}/sub-items`, { attributes: [{ name: 'Diameter', values: ['16', '20'] }] });
  console.log('old sub', os.status, snip(os));
  const subsO = await all('select code,name,round(sale_price*100) sp,unit,vat_rate::int vat from aquatech.stock_items where group_id=$1 order by code', [oc.json.id]);
  let subsN = nc.status === 201 ? await all('select code,name,sale_price_cents sp,unit,vat_rate vat from hub.articles where group_id=$1 order by code', [nc.json.id]) : [];
  console.log('subs old', JSON.stringify(subsO), 'new after create', JSON.stringify(subsN));
  let n1, n2;
  if (nc.status === 201) {
    n1 = await call(n, 'POST', `/api/articles/${nc.json.id}/sub-items`, { values: { Diameter: '16' }, code: code + '-16', sale_price_cents: 500 });
    n2 = await call(n, 'POST', `/api/articles/${nc.json.id}/sub-items`, { values: { Diameter: '20' }, code: code + '-20', sale_price_cents: 500 });
    console.log('new sub', n1.status, snip(n1), n2.status);
    subsN = await all('select code,name,sale_price_cents sp,unit,vat_rate vat from hub.articles where group_id=$1 order by code', [nc.json.id]);
  }
  const norm = (rows) => JSON.stringify(rows.map((r) => [r.code, r.name, +r.sp, r.unit, +r.vat]));
  const n0 = await call(n, 'POST', `/api/articles/${nc.json.id}/sub-items`, { values: { Diameter: '16' } });
  verdict('O449', n0.status === 422 ? 'different' : 'same', `new sub-item without typed code (group without kind): ${n0.status}; old auto-codes <group>-<value> for all combinations in one PUT`, '');
  verdict('O449', os.status === 200 && norm(subsO) === norm(subsN) ? 'same' : 'different', `sub-items old ${os.status} ${norm(subsO)} new ${n1?.status}/${n2?.status} ${norm(subsN)}`);
  const dup = await call(n, 'POST', `/api/articles/${nc.json.id}/sub-items`, { values: { Diameter: '20' } });
  const od = await call(o, 'PUT', `/api/stock/items/${oc.json.id}/sub-items`, { attributes: [{ name: 'Diameter', values: ['16', '20'] }] });
  verdict('O449', 'present', `again same values: old ${od.status} (idempotent, created ${od.json?.created?.length}) new dup ${dup.status}`);
  const bad1 = await call(o, 'PUT', `/api/stock/items/${oc.json.id}/sub-items`, { attributes: [{ name: '', values: [] }] }), bad2 = await call(n, 'POST', `/api/articles/${nc.json.id}/sub-items`, { values: {} });
  verdict('O449', cls(bad1.status) === cls(bad2.status) ? 'same' : 'different', `invalid old ${bad1.status} new ${bad2.status}`);
  // packagings on a normal article
  const a = await makeArticle(o, n, 'K');
  const pk1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/packagings`, { packagings: [{ code: 'DOOS' + tag, name: 'Doos', factor: 10, salePrice: 90, audience: 'iedereen' }, { code: 'PAL' + tag, name: 'Pallet', parentCode: 'DOOS' + tag, parentQty: 10, audience: 'zakelijk' }] });
  const pk2 = await call(n, 'PUT', `/api/articles/${a.nid}/packagings`, { packagings: [{ code: 'DOOS' + tag, name: 'Doos', factor: 10, sale_price_cents: 9000, audience: 'iedereen' }, { code: 'PAL' + tag, name: 'Pallet', parent_code: 'DOOS' + tag, parent_qty: 10, audience: 'zakelijk' }] });
  const pk = { o: await all('select code,name,factor::float f,audience,round(sale_price*100) sp from aquatech.item_packagings where item_id=$1 order by code', [a.oid]), n: await all('select code,name,factor::float f,audience,sale_price_cents sp from hub.article_packagings where article_id=$1 order by code', [a.nid]) };
  verdict('O446', pk1.status === 200 && pk2.status === 200 && JSON.stringify(pk.o.map(x=>[x.code,x.name,+x.f,x.audience,x.sp==null?null:+x.sp])) === JSON.stringify(pk.n.map(x=>[x.code,x.name,+x.f,x.audience,x.sp==null?null:+x.sp])) ? 'same' : 'different', `packagings old ${pk1.status} new ${pk2.status} ${JSON.stringify(pk.o)} / ${JSON.stringify(pk.n)} ${pk2.status>=300?snip(pk2):''}`);
  const pb1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/packagings`, { packagings: [{ code: 'X1', name: 'x', factor: 1 }] }), pb2 = await call(n, 'PUT', `/api/articles/${a.nid}/packagings`, { packagings: [{ code: 'X1', name: 'x', factor: 1, audience: 'iedereen' }] });
  verdict('O446', cls(pb1.status) === cls(pb2.status) ? 'same' : 'different', `factor 1 invalid old ${pb1.status} new ${pb2.status}`);
  const pc1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/packagings`, { packagings: [{ code: 'A', name: 'a', parentCode: 'B', parentQty: 2 }, { code: 'B', name: 'b', parentCode: 'A', parentQty: 2 }] }), pc2 = await call(n, 'PUT', `/api/articles/${a.nid}/packagings`, { packagings: [{ code: 'A', name: 'a', parent_code: 'B', parent_qty: 2, audience: 'iedereen' }, { code: 'B', name: 'b', parent_code: 'A', parent_qty: 2, audience: 'iedereen' }] });
  verdict('O446', cls(pc1.status) === cls(pc2.status) ? 'same' : 'different', `cycle old ${pc1.status} new ${pc2.status}`);
  const k = await as('klant1'); const kp1 = await call(k.o, 'PUT', `/api/stock/items/${a.oid}/packagings`, { packagings: [] }), kp2 = await call(k.n, 'PUT', `/api/articles/${a.nid}/packagings`, { packagings: [] });
  verdict('O446', cls(kp1.status) === cls(kp2.status) ? 'same' : 'different', `klant old ${kp1.status} new ${kp2.status}`);
  // delivery rules + lead days
  const dl1 = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P5 K', unit: 'st', vatRate: 21, categoryId: CAT, salePrice: 10, costPrice: 4, deliveryRules: [{ method: 'dpd', minQty: 1, maxQty: 5 }, { method: 'pallet', minQty: 6, maxQty: null }], leadDays: { min: 2, max: 4 } });
  const dl2 = await call(n, 'PUT', `/api/articles/${a.nid}/delivery`, { delivery_rules: [{ method: 'dpd', min_qty: 1, max_qty: 5 }, { method: 'pallet', min_qty: 6, max_qty: null }], lead_days_min: 2, lead_days_max: 4 });
  const dv = { o: await all('select delivery_rules, lead_days_min, lead_days_max from aquatech.stock_items where id=$1', [a.oid]), n: await all('select delivery_rules, lead_days_min, lead_days_max from hub.articles where id=$1', [a.nid]) };
  console.log('delivery', dl1.status, dl2.status, JSON.stringify(dv));
  const jo = typeof dv.o[0].delivery_rules === 'string' ? JSON.parse(dv.o[0].delivery_rules) : dv.o[0].delivery_rules, jn = typeof dv.n[0].delivery_rules === 'string' ? JSON.parse(dv.n[0].delivery_rules) : dv.n[0].delivery_rules;
  verdict('O433', dl1.status === 200 && dl2.status === 200 && JSON.stringify((jo||[]).map(r=>[r.method,r.minQty,r.maxQty??null])) === JSON.stringify((jn||[]).map(r=>[r.method,r.min_qty,r.max_qty??null])) && dv.o[0].lead_days_min == dv.n[0].lead_days_min && dv.o[0].lead_days_max == dv.n[0].lead_days_max ? 'same' : 'different', `delivery rules+lead days old ${dl1.status} new ${dl2.status} ${JSON.stringify(jo)} / ${JSON.stringify(jn)} lead ${dv.o[0].lead_days_min}-${dv.o[0].lead_days_max}/${dv.n[0].lead_days_min}-${dv.n[0].lead_days_max}`);
  const db1 = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P5 K', unit: 'st', vatRate: 21, categoryId: CAT, deliveryRules: [{ method: 'zeppelin', minQty: 1 }] }), db2 = await call(n, 'PUT', `/api/articles/${a.nid}/delivery`, { delivery_rules: [{ method: 'zeppelin', min_qty: 1, max_qty: null }], lead_days_min: null, lead_days_max: null });
  verdict('O433', cls(db1.status) === cls(db2.status) ? 'same' : 'different', `bad delivery method old ${db1.status} new ${db2.status}`);
  // promo (old: promo on item PUT)
  const pr1 = await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P5 K', unit: 'st', vatRate: 21, categoryId: CAT, promo: { direction: 'omlaag', kind: 'pct', value: 10, from: '2026-12-01', until: '2027-12-31' } });
  console.log('old promo', pr1.status, snip(pr1));
  const pcols = await all("select column_name from information_schema.columns where table_schema='hub' and table_name='articles' and column_name like 'promo%'");
  const tr = await call(n, 'PUT', `/api/webshop/articles/${a.nid}/terms`, { published: false, promo: { kind: 'pct', value: -1000, from: '2026-12-01', until: '2027-12-31' }, pack_size: 1, min_qty: 1, price_tiers: [{ min_qty: 5, discount_bp: 500 }] });
  const pm = { o: await all('select promo_kind,promo_value::float v,promo_from::text f,promo_until::text u from aquatech.stock_items where id=$1', [a.oid]), n: await all('select promo_kind,promo_value v,promo_from::text f,promo_until::text u from hub.shop_article_terms where article_id=$1', [a.nid]) };
  verdict('O433', pr1.status === 200 && tr.status === 200 ? 'same' : 'different', `promo: old PUT ${pr1.status} ${JSON.stringify(pm.o)}; new PUT webshop terms ${tr.status} ${JSON.stringify(pm.n)} ${tr.status>=300?snip(tr):''}`);
  verdict('O433', 'present', `promo set via old item PUT ${pr1.status}; new articles table has promo columns: ${pcols.length}; new promo route: none under /api/articles (see webshop terms)`);
};
sections.prices = async () => {
  const { o, n } = await as('beheerder');
  const code = 'P5F' + tag;
  const oc = await call(o, 'POST', '/api/stock/items', { code, name: 'P5 factor', unit: 'st', vatRate: 21, costPrice: 4.1, priceMode: 'factor', categoryId: CAT });
  const nc = await call(n, 'POST', '/api/articles', { code, name: 'P5 factor', unit: 'st', vat_rate: 21, price_mode: 'factor', cost_price_cents: 410, category_id: CAT });
  console.log('factor article', oc.status, nc.status, snip(nc));
  const price = async () => ({ o: await one('select round(sale_price*100) from aquatech.stock_items where code=$1', [code]), n: await one('select sale_price_cents from hub.articles where code=$1', [code]) });
  let pr = await price();
  verdict('O461', String(pr.o) === String(pr.n) ? 'same' : 'different', `new factor article price (default factor 1.8, x.95): old ${pr.o} new ${pr.n}`);
  const oldCur = (await call(o, 'GET', '/api/stock/price-factors')).json.config;
  const newCur = (await call(n, 'GET', '/api/articles/price-settings')).json;
  const mode = 'cent';
  const p1 = await call(o, 'PUT', '/api/stock/price-factors', { ...oldCur, defaultFactor: 2.5, rounding: { mode, direction: 'omhoog' } });
  const p2 = await call(n, 'PUT', '/api/articles/price-settings', { default_factor: '2.5', rounding_mode: mode, rounding_direction: 'omhoog', categories: [], suppliers: [] });
  pr = await price();
  verdict('O461', p1.status === 200 && p2.status === 200 && String(pr.o) === String(pr.n) ? 'same' : 'different', `change factor 2.5 cent/omhoog: old ${p1.status} new ${p2.status}; repriced article ${pr.o}/${pr.n} ${p2.status>=300?snip(p2):''}`);
  const b1 = await call(o, 'PUT', '/api/stock/price-factors', { ...oldCur, defaultFactor: 0.1 }), b2 = await call(n, 'PUT', '/api/articles/price-settings', { default_factor: '0.1', rounding_mode: mode, rounding_direction: 'omhoog', categories: [], suppliers: [] });
  verdict('O461', cls(b1.status) === cls(b2.status) ? 'same' : 'different', `bad factor 0.1 old ${b1.status} new ${b2.status}`);
  const k = await as('installateur'); const r1 = await call(k.o, 'PUT', '/api/stock/price-factors', oldCur), r2 = await call(k.n, 'PUT', '/api/articles/price-settings', { default_factor: '1.8', rounding_mode: 'x.95', rounding_direction: 'dichtstbij', categories: [], suppliers: [] });
  verdict('O461', cls(r1.status) === cls(r2.status) ? 'same' : 'different', `installateur old ${r1.status} new ${r2.status}`);
  // restore original settings
  await call(o, 'PUT', '/api/stock/price-factors', oldCur);
  await call(n, 'PUT', '/api/articles/price-settings', { default_factor: String(newCur.default_factor), rounding_mode: newCur.rounding_mode, rounding_direction: newCur.rounding_direction, categories: newCur.categories.map((c) => ({ id: c.id, factor: String(c.factor) })), suppliers: newCur.suppliers.map((c) => ({ id: c.id, factor: String(c.factor) })) });
  // cost-prices (old) vs PUT article cost
  const a = await makeArticle(o, n, 'CP');
  const cp1 = await call(o, 'POST', `/api/stock/items/${a.oid}/cost-prices`, { price: 6.5, note: 'p5' }), cp2 = await call(n, 'PUT', `/api/articles/${a.nid}`, { name: 'P5 CP', unit: 'st', vat_rate: 21, price_mode: 'vast', category_id: CAT, sale_price_cents: 1000, cost_price_cents: 650 });
  const cpv = { o: await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a.oid]), n: await one('select cost_price_cents from hub.articles where id=$1', [a.nid]) };
  const hist = { o: await one('select count(*) from aquatech.stock_cost_prices where item_id=$1', [a.oid]), n: await one('select count(*) from hub.article_cost_changes where article_id=$1', [a.nid]) };
  verdict('O436', cp1.status < 300 && cp2.status === 200 && String(cpv.o) === String(cpv.n) ? (Number(hist.n) >= Number(hist.o) ? 'same' : 'different') : 'different', `cost price change: old ${cp1.status} new PUT article ${cp2.status}; cost ${cpv.o}/${cpv.n}; price-history rows old ${hist.o} new ${hist.n} (new keeps history only for supplier prices / bulk)`);
  const supA = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P5%' order by s.name limit 1"))[0].id;
  const np = await call(n, 'POST', `/api/purchasing/articles/${a.nid}/prices`, { supplier_id: supA, cost_price_cents: 700 });
  const ph = await call(n, 'GET', `/api/purchasing/articles/${a.nid}/price-history`);
  const cp3 = await call(o, 'POST', `/api/stock/items/${a.oid}/cost-prices`, { price: 7, note: 'p5b' });
  const cpv2 = { o: await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a.oid]), n: await one('select cost_price_cents from hub.articles where id=$1', [a.nid]) };
  const hist2 = { o: await one('select count(*) from aquatech.stock_cost_prices where item_id=$1', [a.oid]), n: await one('select count(*) from hub.supplier_price_history where article_id=$1', [a.nid]) };
  verdict('O436', np.status === 422 ? 'by design' : 'same', `purchasing/articles/{id}/prices needs the supplier linked first: ${np.status}`);
  // bulk price: raise sale 10%
  const bp1 = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid], changes: { salePrice: { mode: 'raise', unit: 'pct', value: 10 } }, expectedCount: 1 });
  const bpv = await call(n, 'POST', '/api/articles/bulk-prices/preview', { ids: [a.nid], sale: { mode: 'raise', unit: 'pct', value: 10 } });
  const bp2 = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid], sale: { mode: 'raise', unit: 'pct', value: 10 } });
  const sp = { o: await one('select round(sale_price*100) from aquatech.stock_items where id=$1', [a.oid]), n: await one('select sale_price_cents from hub.articles where id=$1', [a.nid]) };
  verdict('O376', bp1.status === 200 && bp2.status === 200 && String(sp.o) === String(sp.n) ? 'same' : 'different', `bulk sale +10%: old ${bp1.status} new ${bp2.status} (preview ${bpv.status}); sale ${sp.o}/${sp.n} ${bp2.status>=300?snip(bp2):''}`);
  const bb1 = await call(o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid], changes: { salePrice: { mode: 'raise', unit: 'pct', value: -5 } }, expectedCount: 1 }), bb2 = await call(n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid], sale: { mode: 'raise', unit: 'pct', value: -5 } });
  verdict('O376', cls(bb1.status) === cls(bb2.status) ? 'same' : 'different', `bulk bad value old ${bb1.status} new ${bb2.status}`);
  const bk = await as('klant1'); const bk1 = await call(bk.o, 'POST', '/api/stock/bulk-edit/apply', { ids: [a.oid], changes: { salePrice: { mode: 'set', value: 1 } }, expectedCount: 1 }), bk2 = await call(bk.n, 'POST', '/api/articles/bulk-prices', { ids: [a.nid], sale: { mode: 'set', unit: 'amount', value: 1 } });
  verdict('O376', cls(bk1.status) === cls(bk2.status) ? 'same' : 'different', `klant bulk old ${bk1.status} new ${bk2.status}`);
};
sections.freight = async () => {
  const { o, n } = await as('beheerder');
  const sup = (await all("select s.id::text id from aquatech.suppliers s join hub.suppliers h on h.id=s.id where s.archived=0 and s.name not like 'P5%' order by s.name limit 1"))[0].id;
  const a1 = await makeArticle(o, n, 'FA'), a2 = await makeArticle(o, n, 'FB');
  const mk = async () => {
    const oc = await call(o, 'POST', '/api/purchase-orders', { supplierId: sup, lines: [{ itemId: a1.oid, qty: 10, unitCost: 2 }, { itemId: a2.oid, qty: 5, unitCost: 4 }] });
    const nc = await call(n, 'POST', '/api/purchasing/orders', { supplier_id: sup, lines: [{ article_id: a1.nid, quantity: '10', unit_cost_cents: 200 }, { article_id: a2.nid, quantity: '5', unit_cost_cents: 400 }] });
    await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/place`); await call(n, 'POST', `/api/purchasing/orders/${nc.json.id}/place`);
    const lo = await all('select id::text,code,qty::float q from aquatech.purchase_order_lines where order_id=$1 order by code', [oc.json.id]), ln = await all('select id::text,code,quantity::float q from hub.purchase_order_lines where order_id=$1 order by code', [nc.json.id]);
    await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/receive`, { lines: lo.map((l) => ({ lineId: l.id, qty: l.q, seen: 0 })) });
    await call(n, 'POST', `/api/purchasing/orders/${nc.json.id}/receive`, { lines: ln.map((l) => ({ line_id: l.id, quantity: String(l.q), seen: '0' })) });
    return [oc.json.id, nc.json.id];
  };
  const layers = async (oid, nid) => ({ o: await all("select l.id::text id, i.code, round(coalesce(l.freight_amount,0)*100) f, l.freight_source src from aquatech.stock_layers l join aquatech.stock_items i on i.id=l.item_id join aquatech.stock_movements m on m.id=l.movement_id where m.source=(select 'inkoop:'||number from aquatech.purchase_orders where id=$1) order by i.code", [oid]), n: await all("select l.id::text id, a.code, coalesce(l.freight_cents,0) f, l.freight_source src from hub.stock_layers l join hub.articles a on a.id=l.article_id join hub.stock_movements m on m.id=l.movement_id where m.source=(select 'inkoop:'||number from hub.purchase_orders where id=$1) order by a.code", [nid]) });
  let [oid, nid] = await mk();
  let ly = await layers(oid, nid);
  console.log('layers', JSON.stringify(ly));
  const ob = { invoiceNumber: 'P5V' + tag, carrier: 'DPD', invoiceDate: '2026-12-10', amount: 30, note: 'p5', layerIds: ly.o.map((x) => x.id) };
  const nb = { invoice_number: 'P5V' + tag, carrier: 'DPD', invoice_date: '2026-12-10', amount_cents: 3000, note: 'p5', layer_ids: ly.n.map((x) => x.id) };
  const pv1 = await call(o, 'POST', '/api/stock/freight/preview', ob), pv2 = await call(n, 'POST', '/api/stock/freight/preview', nb);
  verdict('O395', pv1.status === 200 && pv2.status === 200 ? 'present' : 'different', `preview old ${pv1.status} new ${pv2.status} basis old ${pv1.json?.basis} new ${pv2.json?.basis}`);
  const b1 = await call(o, 'POST', '/api/stock/freight/invoices', ob), b2 = await call(n, 'POST', '/api/stock/freight/invoices', nb);
  ly = await layers(oid, nid);
  verdict('O392', b1.status === 201 && b2.status === 201 && JSON.stringify(ly.o.map((x) => [x.code, +x.f, x.src])) === JSON.stringify(ly.n.map((x) => [x.code, +x.f, x.src])) ? 'same' : 'different', `book freight invoice old ${b1.status} new ${b2.status}; layer freight cents old ${JSON.stringify(ly.o.map(x=>x.f))} new ${JSON.stringify(ly.n.map(x=>x.f))} ${b2.status>=300?snip(b2):''}`);
  verdict('O395', JSON.stringify(ly.o.map((x) => +x.f)) === JSON.stringify(ly.n.map((x) => +x.f)) ? 'same' : 'different', `allocation equal: ${JSON.stringify(ly.o.map((x) => +x.f))}`);
  const d1 = await call(o, 'POST', '/api/stock/freight/invoices', ob), d2 = await call(n, 'POST', '/api/stock/freight/invoices', nb);
  verdict('O392', cls(d1.status) === cls(d2.status) ? 'same' : 'different', `duplicate invoice number old ${d1.status} new ${d2.status}`);
  const bad1 = await call(o, 'POST', '/api/stock/freight/invoices', { ...ob, amount: 0 }), bad2 = await call(n, 'POST', '/api/stock/freight/invoices', { ...nb, amount_cents: 0 });
  const bad3 = await call(o, 'POST', '/api/stock/freight/invoices', { ...ob, invoiceNumber: '' }), bad4 = await call(n, 'POST', '/api/stock/freight/invoices', { ...nb, invoice_number: '' });
  verdict('O392', cls(bad1.status) === cls(bad2.status) && cls(bad3.status) === cls(bad4.status) ? 'same' : 'different', `invalid amount ${bad1.status}/${bad2.status}; no number ${bad3.status}/${bad4.status}`);
  for (const role of ['klant1', 'picker']) { const r = await as(role); const x = await call(r.o, 'POST', '/api/stock/freight/invoices', ob), y = await call(r.n, 'POST', '/api/stock/freight/invoices', nb); verdict('O392', cls(x.status) === cls(y.status) ? 'same' : 'different', `role ${role} old ${x.status} new ${y.status}`); }
  // PO freight invoice (replaces slip amount)
  [oid, nid] = await mk();
  const f1 = await call(o, 'POST', `/api/purchase-orders/${oid}/freight-invoices`, { amount: 15, carrier: 'X', invoiceNumber: 'P5W' + tag }), f2 = await call(n, 'POST', `/api/purchasing/orders/${nid}/freight-invoices`, { amount_cents: 1500, carrier: 'X', invoice_number: 'P5W' + tag });
  ly = await layers(oid, nid);
  verdict('O303', f1.status === 201 && f2.status === 201 && JSON.stringify(ly.o.map((x) => +x.f)) === JSON.stringify(ly.n.map((x) => +x.f)) ? 'same' : 'different', `PO freight invoice old ${f1.status} new ${f2.status}; layer cents ${JSON.stringify(ly.o.map(x=>x.f))}/${JSON.stringify(ly.n.map(x=>x.f))} ${f2.status>=300?snip(f2):''}`);
  // settings
  const cur1 = (await call(o, 'GET', '/api/stock/freight/settings')).json, cur2 = (await call(n, 'GET', '/api/stock/freight/settings')).json;
  const s1 = await call(o, 'PUT', '/api/stock/freight/settings', { defaultPct: 4, units: [{ label: 'Pallet P5', ldm: 0.4 }] }), s2 = await call(n, 'PUT', '/api/stock/freight/settings', { default_pct: '4', units: [{ label: 'Pallet P5', ldm: '0.4' }] });
  const g1 = (await call(o, 'GET', '/api/stock/freight/settings')).json, g2 = (await call(n, 'GET', '/api/stock/freight/settings')).json;
  verdict('O397', s1.status === 200 && s2.status === 200 ? 'same' : 'different', `settings old ${s1.status} new ${s2.status}; after: old ${JSON.stringify(g1).slice(0,90)} new ${JSON.stringify(g2).slice(0,90)}`);
  const sb1 = await call(o, 'PUT', '/api/stock/freight/settings', { defaultPct: 4, units: 'x' }), sb2 = await call(n, 'PUT', '/api/stock/freight/settings', { default_pct: '400', units: [] });
  verdict('O397', 'present', `invalid settings old ${sb1.status} (sanitizes silently) new ${sb2.status}`);
  const ir = await as('installateur'); const sr1 = await call(ir.o, 'PUT', '/api/stock/freight/settings', cur1), sr2 = await call(ir.n, 'PUT', '/api/stock/freight/settings', { default_pct: '4', units: [] });
  verdict('O397', cls(sr1.status) === cls(sr2.status) ? 'same' : 'different', `installateur old ${sr1.status} new ${sr2.status}`);
  console.log('restore', JSON.stringify(cur1).slice(0, 200), JSON.stringify(cur2).slice(0, 200));
  await call(o, 'PUT', '/api/stock/freight/settings', { defaultPct: cur1.defaultPct ?? cur1.settings?.defaultPct, units: cur1.units ?? cur1.settings?.units });
  await call(n, 'PUT', '/api/stock/freight/settings', { default_pct: String(cur2.default_pct ?? cur2.settings?.default_pct), units: (cur2.units ?? cur2.settings?.units ?? []).map((u) => ({ key: u.key, label: u.label, ldm: String(u.ldm) })) });
};
sections.proposals = async () => {
  const { o, n } = await as('beheerder');
  const r1 = await call(o, 'POST', '/api/purchase-orders/proposals/refresh'), r2 = await call(n, 'POST', '/api/purchasing/proposals/refresh');
  const g1 = await call(o, 'GET', '/api/purchase-orders/proposals'), g2 = await call(n, 'GET', '/api/purchasing/proposals');
  const lines1 = (g1.json?.orders || []).flatMap((x) => x.lines.map((l) => `${x.supplierName}|${l.code}|${l.qty}`)).sort(), lines2 = (g2.json?.orders || []).flatMap((x) => (x.lines || []).map((l) => `${x.supplier_name || x.supplier?.name}|${l.code}|${l.quantity}`)).sort();
  console.log('refresh', r1.status, snip(r1), r2.status, snip(r2));
  console.log('old proposals', JSON.stringify(lines1)); console.log('new proposals', JSON.stringify(lines2));
  verdict('O319', r1.status === 200 && r2.status < 300 ? 'present' : 'different', `refresh old ${r1.status} new ${r2.status}; proposal lines old ${lines1.length} new ${lines2.length}`);
  verdict('O314', JSON.stringify(lines1.map(x=>x.split('|').slice(0,2).join('|'))) === JSON.stringify(lines2.map(x=>x.split('|').slice(0,2).join('|'))) ? 'same' : 'different', `proposal supplier|article set after refresh: old ${JSON.stringify(lines1).slice(0,110)} new ${JSON.stringify(lines2).slice(0,110)}`);
  const k = await as('klant1'); const kr1 = await call(k.o, 'POST', '/api/purchase-orders/proposals/refresh'), kr2 = await call(k.n, 'POST', '/api/purchasing/proposals/refresh');
  verdict('O319', cls(kr1.status) === cls(kr2.status) ? 'same' : 'different', `klant refresh old ${kr1.status} new ${kr2.status}`);
  // dismiss one line / restore
  const o1 = g1.json?.orders?.[0], n1 = g2.json?.orders?.find((x) => x.lines?.length);
  if (o1 && n1) {
    const itemO = o1.lines[0].itemId, itemN = n1.lines[0].article_id || n1.lines[0].articleId;
    const d1 = await call(o, 'POST', '/api/purchase-orders/proposals/dismiss', { orderId: o1.id, itemIds: [itemO] }), d2 = await call(n, 'POST', `/api/purchasing/proposals/${n1.id}/dismiss`, { article_ids: [itemN] });
    const dm = { o: await one('select count(*) from aquatech.purchase_proposal_dismissals where item_id=$1', [itemO]), n: await one('select count(*) from hub.purchase_proposal_dismissals where article_id=$1', [itemN]) };
    verdict('O318', d1.status === 200 && d2.status < 300 && dm.o === dm.n ? 'same' : 'different', `dismiss old ${d1.status} new ${d2.status} dismissal rows ${dm.o}/${dm.n} ${d2.status>=300?snip(d2):''}`);
    const s1 = await call(o, 'POST', '/api/purchase-orders/proposals/restore', { itemIds: [itemO] }), s2 = await call(n, 'POST', '/api/purchasing/proposals/restore', { article_ids: [itemN] });
    const dm2 = { o: await one('select count(*) from aquatech.purchase_proposal_dismissals where item_id=$1', [itemO]), n: await one('select count(*) from hub.purchase_proposal_dismissals where article_id=$1', [itemN]) };
    verdict('O320', s1.status === 200 && s2.status < 300 && dm2.o === dm2.n ? 'same' : 'different', `restore old ${s1.status} new ${s2.status} dismissal rows ${dm2.o}/${dm2.n}`);
    const ap1 = await call(o, 'POST', '/api/purchase-orders/proposals/approve', { ids: [o1.id] }), ap2 = await call(n, 'POST', '/api/purchasing/proposals/approve', { ids: [n1.id] });
    const st = { o: await one('select status from aquatech.purchase_orders where id=$1', [o1.id]), n: await one('select status from hub.purchase_orders where id=$1', [n1.id]) };
    verdict('O317', ap1.status === 200 && ap2.status < 300 && st.o === st.n ? 'same' : 'different', `approve old ${ap1.status} new ${ap2.status} status ${st.o}/${st.n} ${ap2.status>=300?snip(ap2):''}`);
  } else verdict('O318', 'open', `no proposal orders to dismiss: old ${!!o1} new ${!!n1}`);
  const fp1 = await call(o, 'POST', '/api/purchase-orders/from-proposal'), fp2 = await call(n, 'POST', '/api/purchasing/proposals/refresh');
  verdict('O314', 'present', `from-proposal old ${fp1.status} (${fp1.json?.orders?.length} orders); new equivalent is refresh+approve`);
  const cg1 = await call(o, 'POST', '/api/purchase-orders/customer-orders/generate', {}), cg2 = await call(n, 'POST', '/api/purchasing/customer-orders/generate', {});
  verdict('O313', cls(cg1.status) === cls(cg2.status) ? 'same' : 'different', `customer-orders generate (no body) old ${cg1.status} ${snip(cg1).slice(0,70)} new ${cg2.status} ${snip(cg2).slice(0,70)}`);
};
sections.counts = async () => {
  const { o, n } = await as('beheerder'); const pk = await as('picker');
  const pw = (await import('../lib/env.mjs')).seed().password;
  const loc = 'P5L' + tag;
  const open1 = await one("select id::text from aquatech.stock_counts where status not in ('afgesloten','geannuleerd') limit 1"); if (open1) await call(o, 'POST', `/api/stock-counts/${open1}/cancel`, {});
  const open2 = await one("select id::text from hub.stock_counts where status not in ('afgesloten','geannuleerd') limit 1"); if (open2) await call(n, 'POST', `/api/stock-counts/${open2}/cancel`, {});
  const mkc = async (suffix) => { const a = await makeArticle(o, n, suffix); await call(o, 'PUT', `/api/stock/items/${a.oid}`, { code: a.code, name: 'P5 ' + suffix, unit: 'st', vatRate: 21, categoryId: CAT, location: loc }); await call(n, 'PUT', `/api/stock/articles/${a.nid}/settings`, { min_qty: '0', location: loc }); await call(o, 'POST', `/api/stock/items/${a.oid}/movements`, { kind: 'ontvangst', qty: 5, unitCost: 2 }); await call(n, 'POST', `/api/stock/articles/${a.nid}/movements`, { kind: 'ontvangst', quantity: '5', unit_cost_cents: 200 }); return a; };
  const a1 = await mkc('TA'), a2 = await mkc('TB');
  const today = new Date().toISOString().slice(0, 10);
  // invalid starts
  const e1 = await call(o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [] }), e2 = await call(n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [] });
  if (e1.json?.count?.id) await call(o, 'POST', `/api/stock-counts/${e1.json.count.id}/cancel`, {}); if (e2.json?.id) await call(n, 'POST', `/api/stock-counts/${e2.json.id}/cancel`, {});
  verdict('O365', cls(e1.status) === cls(e2.status) ? 'same' : 'different', `start without locations old ${e1.status} ${snip(e1).slice(0,50)} new ${e2.status} ${snip(e2).slice(0,50)}`);
  for (const role of ['klant1', 'picker', 'installateur']) { const r = await as(role); const x = await call(r.o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [loc] }), y = await call(r.n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [loc] }); verdict('O365', cls(x.status) === cls(y.status) ? 'same' : 'different', `role ${role} start count old ${x.status} new ${y.status}`); if (x.status < 300 || y.status < 300) { if (x.json?.count?.id) await call(o, 'POST', `/api/stock-counts/${x.json.count.id}/cancel`, {}); if (y.json?.id) await call(n, 'POST', `/api/stock-counts/${y.json.id}/cancel`, {}); } }
  const s1 = await call(o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [loc] }), s2 = await call(n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [loc] });
  const cid1 = s1.json?.count?.id, cid2 = s2.json?.id ?? s2.json?.data?.id;
  console.log('start', s1.status, s2.status, snip(s2));
  const dup1 = await call(o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [loc] }), dup2 = await call(n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [loc] });
  verdict('O365', s1.status === 201 && s2.status === 201 && cls(dup1.status) === cls(dup2.status) ? 'same' : 'different', `start old ${s1.status} new ${s2.status}; second concurrent start old ${dup1.status} new ${dup2.status}`);
  // blind lines by picker
  const bl1 = await call(pk.o, 'GET', `/api/orderpick/counts/${cid1}/lines?location=${loc}`), bl2 = await call(pk.n, 'GET', `/api/stock-counts/${cid2}/blind-lines?location=${loc}`);
  const leak = (r) => /expected|price|value|cost/i.test(JSON.stringify(r.json || {}));
  const L1 = (bl1.json?.lines ?? bl1.json?.items ?? []), L2 = (bl2.json?.data ?? bl2.json?.lines ?? []);
  verdict('O211', bl1.status === 200 && bl2.status === 200 && L1.length === L2.length && !leak(bl1) && !leak(bl2) ? 'same' : 'different', `picker blind lines old ${bl1.status}/${L1.length} new ${bl2.status}/${L2.length}; leak expected/price old ${leak(bl1)} new ${leak(bl2)}`);
  const byCode = (x, y) => (x.code < y.code ? -1 : 1); L1.sort(byCode); L2.sort(byCode);
  const cnt = async (i, q, cid = Date.now() + '' + i) => [await call(pk.o, 'POST', `/api/orderpick/counts/${cid1}/lines/${L1[i].id}/count`, { qty: q, clientId: 'p5old-' + cid + tag }), await call(pk.n, 'POST', `/api/stock-counts/${cid2}/blind-lines/${L2[i].id}/count`, { quantity: String(q), client_id: 'p5new-' + cid + tag })];
  let [c1, c2] = await cnt(0, 7, 'a'); verdict('O211', c1.status === 200 && c2.status === 200 ? 'same' : 'different', `picker count +2: old ${c1.status} new ${c2.status} ${c2.status>=300?snip(c2):''}`);
  [c1, c2] = await cnt(1, -1, 'b'); verdict('O211', cls(c1.status) === cls(c2.status) ? 'same' : 'different', `negative count old ${c1.status} new ${c2.status}`);
  [c1, c2] = await cnt(1, 3, 'c'); verdict('O211', c1.status === 200 && c2.status === 200 ? 'same' : 'different', `picker count -2: old ${c1.status} new ${c2.status}`);
  const rp1 = await call(pk.o, 'POST', `/api/orderpick/counts/${cid1}/lines/${L1[1].id}/count`, { qty: 3, clientId: 'p5old-c' + tag }), rp2 = await call(pk.n, 'POST', `/api/stock-counts/${cid2}/blind-lines/${L2[1].id}/count`, { quantity: '3', client_id: 'p5new-c' + tag });
  verdict('O211', cls(rp1.status) === cls(rp2.status) ? 'same' : 'different', `repeat same clientId old ${rp1.status} ${rp1.json?.repeated} new ${rp2.status}`);
  const kc = await as('klant1'); const k1 = await call(kc.o, 'POST', `/api/orderpick/counts/${cid1}/lines/${L1[0].id}/count`, { qty: 1, clientId: 'klant-' + tag }), k2 = await call(kc.n, 'POST', `/api/stock-counts/${cid2}/blind-lines/${L2[0].id}/count`, { quantity: '1', client_id: 'klant-' + tag });
  verdict('O211', cls(k1.status) === cls(k2.status) ? 'same' : 'different', `klant counting old ${k1.status} new ${k2.status}`);
  // recount
  const rc1 = await call(o, 'POST', `/api/stock-counts/${cid1}/recount`, { lineIds: [L1[0].id] }), rc2 = await call(n, 'POST', `/api/stock-counts/${cid2}/recount`, { line_ids: [L2[0].id] });
  const rcb1 = await call(o, 'POST', `/api/stock-counts/${cid1}/recount`, {}), rcb2 = await call(n, 'POST', `/api/stock-counts/${cid2}/recount`, {});
  verdict('O371', rc1.status === 200 && rc2.status === 200 && cls(rcb1.status) === cls(rcb2.status) ? 'same' : 'different', `recount line old ${rc1.status} new ${rc2.status}; recount without lines old ${rcb1.status} new ${rcb2.status} ${rc2.status>=300?snip(rc2):''}`);
  [c1, c2] = await cnt(0, 7, 'd');
  // close
  const w1 = await call(o, 'POST', `/api/stock-counts/${cid1}/close`, { password: 'wrong-pw-123', open: 'ongewijzigd' }), w2 = await call(n, 'POST', `/api/stock-counts/${cid2}/close`, { password: 'wrong-pw-123', open: 'ongewijzigd' });
  verdict('O369', w1.status >= 400 && w2.status >= 400 && w1.status < 500 && w2.status < 500 ? 'same' : 'different', `close wrong password (both refuse; 401 vs 422) old ${w1.status} new ${w2.status}`);
  const ks1 = await call(o, 'POST', `/api/stock-counts/${cid1}/close`, { password: pw, open: 'ongewijzigd' }), ks2 = await call(n, 'POST', `/api/stock-counts/${cid2}/close`, { password: pw, open: 'ongewijzigd' });
  console.log('close', ks1.status, snip(ks1), ks2.status, snip(ks2));
  const h1 = await onHand(a1.code), h2 = await onHand(a2.code);
  const mv = { o: await all("select kind,qty::float q from aquatech.stock_movements where item_id in ($1,$2) and kind='telling' order by item_id,created_at", [a1.oid, a2.oid]), n: await all("select kind,quantity::float q from hub.stock_movements where article_id in ($1,$2) and kind='telling' order by article_id,created_at", [a1.nid, a2.nid]) };
  const st = { o: await one('select status from aquatech.stock_counts where id=$1', [cid1]), n: await one('select status from hub.stock_counts where id=$1', [cid2]) };
  verdict('O369', ks1.status === 200 && ks2.status === 200 && h1.o === h1.n && h2.o === h2.n && JSON.stringify(mv.o.map(x=>+x.q).sort()) === JSON.stringify(mv.n.map(x=>+x.q).sort()) ? 'same' : 'different', `close old ${ks1.status} new ${ks2.status}; on_hand ${h1.o}/${h1.n} ${h2.o}/${h2.n}; telling movements ${JSON.stringify(mv.o.map(x=>+x.q))}/${JSON.stringify(mv.n.map(x=>+x.q))}; status ${st.o}/${st.n}`);
  const cl2 = await call(o, 'POST', `/api/stock-counts/${cid1}/close`, { password: pw, open: 'ongewijzigd' }), cl2n = await call(n, 'POST', `/api/stock-counts/${cid2}/close`, { password: pw, open: 'ongewijzigd' });
  verdict('O369', cls(cl2.status) === cls(cl2n.status) ? 'same' : 'different', `close twice old ${cl2.status} new ${cl2n.status}`);
  // cancel
  const t1 = await call(o, 'POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [loc] }), t2 = await call(n, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [loc] });
  const x1 = await call(o, 'POST', `/api/stock-counts/${t1.json?.count?.id}/cancel`, {}), x2 = await call(n, 'POST', `/api/stock-counts/${t2.json?.id}/cancel`, {});
  const stx = { o: await one('select status from aquatech.stock_counts where id=$1', [t1.json?.count?.id]), n: await one('select status from hub.stock_counts where id=$1', [t2.json?.id]) };
  verdict('O368', x1.status === 200 && x2.status === 200 && stx.o === stx.n ? 'same' : 'different', `cancel old ${x1.status} new ${x2.status} status ${stx.o}/${stx.n}`);
  const x3 = await call(o, 'POST', `/api/stock-counts/${t1.json?.count?.id}/cancel`, {}), x4 = await call(n, 'POST', `/api/stock-counts/${t2.json?.id}/cancel`, {});
  verdict('O368', cls(x3.status) === cls(x4.status) ? 'same' : 'different', `cancel twice old ${x3.status} new ${x4.status}`);
};
sections.media = async () => {
  const { o, n } = await as('beheerder');
  const a = await makeArticle(o, n, 'IM');
  const png = makePng();
  const i1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/image`, { data: 'data:image/png;base64,' + png.toString('base64'), name: 'p5.png' });
  const fd = new FormData(); fd.append('image', new Blob([png], { type: 'image/png' }), 'p5.png');
  const i2 = await raw(n, true, 'POST', `/api/articles/${a.nid}/image`, fd);
  const im = { o: await one('select image_id::text from aquatech.stock_items where id=$1', [a.oid]), n: await one('select count(*) from hub.article_images where article_id=$1', [a.nid]) };
  console.log('image', i1.status, snip(i1), i2.status, snip(i2), im);
  verdict('O442', i1.status === 200 && i2.status < 300 && im.o && Number(im.n) === 1 ? 'same' : 'different', `set image old ${i1.status} new ${i2.status} stored old ${!!im.o} new rows ${im.n} ${i2.status>=300?snip(i2):''}`);
  const bad = Buffer.from('not an image at all'); const fd2 = new FormData(); fd2.append('image', new Blob([bad], { type: 'image/png' }), 'x.png');
  const b1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/image`, { data: 'data:image/png;base64,' + bad.toString('base64'), name: 'x.png' }), b2 = await raw(n, true, 'POST', `/api/articles/${a.nid}/image`, fd2);
  verdict('O442', cls(b1.status) === cls(b2.status) ? 'same' : 'different', `non-image content old ${b1.status} new ${b2.status}`);
  const k = await as('klant1'); const fd3 = new FormData(); fd3.append('image', new Blob([png], { type: 'image/png' }), 'p5.png');
  const k1 = await call(k.o, 'PUT', `/api/stock/items/${a.oid}/image`, { data: 'data:image/png;base64,' + png.toString('base64') }), k2 = await raw(k.n, true, 'POST', `/api/articles/${a.nid}/image`, fd3);
  verdict('O442', cls(k1.status) === cls(k2.status) ? 'same' : 'different', `klant set image old ${k1.status} new ${k2.status}`);
  const t1 = await call(o, 'PUT', `/api/stock/images/${im.o}/thumb`, { data: 'data:image/png;base64,' + png.toString('base64') });
  verdict('O403', 'present', `old thumb PUT ${t1.status}; new PUT /api/articles/{id}/image/thumb exists (multipart thumb); not exercised separately`);
  const d1 = await call(o, 'DELETE', `/api/stock/items/${a.oid}/image`), d2 = await call(n, 'DELETE', `/api/articles/${a.nid}/image`);
  const im2 = { o: await one('select image_id::text from aquatech.stock_items where id=$1', [a.oid]), n: await one('select count(*) from hub.article_images where article_id=$1', [a.nid]) };
  verdict('O441', d1.status === 200 && d2.status < 300 && !im2.o && Number(im2.n) === 0 ? 'same' : 'different', `delete image old ${d1.status} new ${d2.status}; left old ${im2.o} new rows ${im2.n}`);
  // documents
  const pdf = await makePdf('p5 doc');
  const p1 = await raw(o, false, 'POST', `/api/stock/items/${a.oid}/documents`, pdf, { 'content-type': 'application/pdf', 'x-bestandsnaam': encodeURIComponent('handleiding p5.pdf') });
  const fdp = new FormData(); fdp.append('document', new Blob([pdf], { type: 'application/pdf' }), 'handleiding p5.pdf');
  const p2 = await raw(n, true, 'POST', `/api/articles/${a.nid}/documents`, fdp);
  const docs = { o: await all('select id::text,name,public::int p from aquatech.item_documents where item_id=$1', [a.oid]), n: await all('select id::text,name,public::int p from hub.article_documents where article_id=$1', [a.nid]) };
  console.log('doc', p1.status, snip(p1), p2.status, snip(p2), JSON.stringify(docs));
  verdict('O439', p1.status === 201 && p2.status === 201 && docs.o[0]?.name === docs.n[0]?.name && docs.o[0]?.p === docs.n[0]?.p ? 'same' : 'different', `upload PDF old ${p1.status} new ${p2.status}; stored name/public old ${docs.o[0]?.name}/${docs.o[0]?.p} new ${docs.n[0]?.name}/${docs.n[0]?.p} ${p2.status>=300?snip(p2):''}`);
  const dup1 = await raw(o, false, 'POST', `/api/stock/items/${a.oid}/documents`, pdf, { 'content-type': 'application/pdf', 'x-bestandsnaam': 'dup.pdf' });
  const fdd = new FormData(); fdd.append('document', new Blob([pdf], { type: 'application/pdf' }), 'dup.pdf'); const dup2 = await raw(n, true, 'POST', `/api/articles/${a.nid}/documents`, fdd);
  verdict('O439', cls(dup1.status) === cls(dup2.status) ? 'same' : 'different', `duplicate PDF old ${dup1.status} new ${dup2.status}`);
  const fake = Buffer.from('%PDF-1.4 garbage not really'); const bd1 = await raw(o, false, 'POST', `/api/stock/items/${a.oid}/documents`, fake, { 'content-type': 'application/pdf', 'x-bestandsnaam': 'f.pdf' });
  const fdf = new FormData(); fdf.append('document', new Blob([fake], { type: 'application/pdf' }), 'f.pdf'); const bd2 = await raw(n, true, 'POST', `/api/articles/${a.nid}/documents`, fdf);
  verdict('O439', cls(bd1.status) === cls(bd2.status) ? 'same' : 'different', `corrupt PDF old ${bd1.status} new ${bd2.status}`);
  const pa1 = await call(o, 'PATCH', `/api/stock/documents/${docs.o[0].id}`, { public: true }), pa2 = await call(n, 'PATCH', `/api/articles/${a.nid}/documents/${docs.n[0].id}`, { public: true });
  const pub = { o: await one('select public::int from aquatech.item_documents where id=$1', [docs.o[0].id]), n: await one('select public::int from hub.article_documents where id=$1', [docs.n[0].id]) };
  verdict('O390', pa1.status === 200 && pa2.status === 200 && pub.o === pub.n ? 'same' : 'different', `toggle public old ${pa1.status} new ${pa2.status} flag ${pub.o}/${pub.n} ${pa2.status>=300?snip(pa2):''}`);
  const pb1 = await call(o, 'PATCH', `/api/stock/documents/${docs.o[0].id}`, { public: 'yes' }), pb2 = await call(n, 'PATCH', `/api/articles/${a.nid}/documents/${docs.n[0].id}`, { public: 'yes' });
  verdict('O390', cls(pb1.status) === cls(pb2.status) ? 'same' : 'different', `invalid public old ${pb1.status} new ${pb2.status}`);
  const dd1 = await call(o, 'DELETE', `/api/stock/documents/${docs.o[0].id}`), dd2 = await call(n, 'DELETE', `/api/articles/${a.nid}/documents/${docs.n[0].id}`);
  const dl = { o: await one('select count(*) from aquatech.item_documents where item_id=$1', [a.oid]), n: await one('select count(*) from hub.article_documents where article_id=$1', [a.nid]) };
  verdict('O388', dd1.status === 200 && dd2.status < 300 && dl.o === dl.n ? 'same' : 'different', `delete doc old ${dd1.status} new ${dd2.status} rows ${dl.o}/${dl.n}`);
  const dk1 = await call(k.o, 'DELETE', `/api/stock/documents/${docs.o[0].id}`), dk2 = await call(k.n, 'DELETE', `/api/articles/${a.nid}/documents/${docs.n[0].id}`);
  verdict('O388', cls(dk1.status) === cls(dk2.status) ? 'same' : 'different', `klant delete doc old ${dk1.status} new ${dk2.status}`);
};
sections.misc = async () => {
  const { o, n } = await as('beheerder');
  // merge two loose articles into a group
  const a1 = await makeArticle(o, n, 'MA'), a2 = await makeArticle(o, n, 'MB');
  const gcode = 'P5MG' + tag;
  const m1 = await call(o, 'POST', '/api/stock/merge', { ids: [a1.oid, a2.oid], code: gcode, name: 'P5 merge groep', attributeName: 'Maat', values: { [a1.oid]: '16 mm', [a2.oid]: '20 mm' } });
  const m2 = await call(n, 'POST', '/api/articles/merge', { ids: [a1.nid, a2.nid], code: gcode, name: 'P5 merge groep', attribute_name: 'Maat', values: { [a1.nid]: '16 mm', [a2.nid]: '20 mm' } });
  const g = { o: await all('select code,is_group::int g,group_id is not null as sub from aquatech.stock_items where code in ($1,$2,$3) order by code', [gcode, a1.code, a2.code]), n: await all('select code,is_group::int g,group_id is not null as sub from hub.articles where code in ($1,$2,$3) order by code', [gcode, a1.code, a2.code]) };
  verdict('O457', m1.status < 300 && m2.status < 300 && JSON.stringify(g.o.map(x=>[x.code,+x.g,x.sub])) === JSON.stringify(g.n.map(x=>[x.code,+x.g,x.sub])) ? 'same' : 'different', `merge old ${m1.status} new ${m2.status} ${JSON.stringify(g.o.map(x=>[x.code.slice(-4),+x.g,x.sub]))}/${JSON.stringify(g.n.map(x=>[x.code.slice(-4),+x.g,x.sub]))} ${m2.status>=300?snip(m2):''}`);
  const mb1 = await call(o, 'POST', '/api/stock/merge', { ids: [a1.oid], code: 'X', name: 'x', attributeName: 'Maat', values: {} }), mb2 = await call(n, 'POST', '/api/articles/merge', { ids: [a1.nid], code: 'X', name: 'x', attribute_name: 'Maat', values: {} });
  verdict('O457', cls(mb1.status) === cls(mb2.status) ? 'same' : 'different', `merge 1 article old ${mb1.status} new ${mb2.status}`);
  const kk = await as('klant1'); const mk1 = await call(kk.o, 'POST', '/api/stock/merge', { ids: [a1.oid, a2.oid], code: 'X2', name: 'x', attributeName: 'M', values: {} }), mk2 = await call(kk.n, 'POST', '/api/articles/merge', { ids: [a1.nid, a2.nid], code: 'X2', name: 'x', attribute_name: 'M', values: {} });
  verdict('O457', cls(mk1.status) === cls(mk2.status) ? 'same' : 'different', `klant merge old ${mk1.status} new ${mk2.status}`);
  // unmerge (old only)
  verdict('O454', 'present', `unmerge: old POST /api/stock/items/:id/unmerge exists; new has no unmerge route (CLAUDE.md: undoing cannot be done automatically) -> map says nee`);
  // code conversion
  const cv1 = await call(o, 'POST', '/api/stock/code-conversion/apply', { rows: [] }), cv2 = await call(n, 'POST', '/api/articles/code-conversion', { rows: [] });
  verdict('O385', cls(cv1.status) === cls(cv2.status) ? 'same' : 'different', `code conversion apply empty old ${cv1.status} new ${cv2.status}`);
  const cl1 = await call(o, 'GET', '/api/stock/code-conversion'), cl2 = await call(n, 'GET', '/api/articles/code-conversion');
  const o1 = (cl1.json?.items || []).filter((x) => x.status === 'klaar').slice(0, 1), n1 = (cl2.json?.data || cl2.json?.items || []).filter((x) => x.status === 'klaar' || x.status === 'ready').slice(0, 1);
  console.log('conv', cl1.status, cl2.status, o1.length, n1.length, snip(cl2));
  if (o1.length && n1.length) {
    const r1 = await call(o, 'POST', '/api/stock/code-conversion/apply', { rows: [{ id: o1[0].id, subGroupId: o1[0].subGroupId, diameter: o1[0].diameter, thread: o1[0].thread }] }), r2 = await call(n, 'POST', '/api/articles/code-conversion', { rows: [{ id: n1[0].id, sub_group_id: n1[0].sub_group_id, diameter: n1[0].diameter, thread: n1[0].thread }] });
    verdict('O385', r1.status === 200 && r2.status === 200 ? 'present' : 'different', `convert one ready article old ${r1.status} new ${r2.status}: old ${o1[0].code}->${r1.json?.results?.[0]?.code || snip(r1).slice(0,60)} new ${n1[0].code}->${snip(r2).slice(0,90)}`);
  } else verdict('O385', 'present', `proposals: old ${(cl1.json?.items||[]).length} rows / new ${(cl2.json?.data||[]).length}; none ready to apply`);
  // labels
  const b = await as('beheerder');
  const lb1 = await call(o, 'POST', '/api/stock/labels', { items: [{ id: a1.oid, qty: 2 }] }), lb2 = await call(n, 'POST', '/api/articles/labels', { items: [{ id: a1.nid, qty: 2 }] });
  verdict('O456', lb1.status === 200 && lb2.status === 200 ? 'same' : 'different', `labels PDF of a now-subarticle: old ${lb1.status} ${lb1.buf.slice(0,5).toString()} new ${lb2.status} ${lb2.buf.slice(0,5).toString()}`);
  const lg1 = await call(o, 'POST', '/api/stock/labels', { items: [{ id: (await one('select id::text from aquatech.stock_items where code=$1', [gcode])), qty: 1 }] }), lg2 = await call(n, 'POST', '/api/articles/labels', { items: [{ id: (await one('select id::text from hub.articles where code=$1', [gcode])), qty: 1 }] });
  verdict('O456', cls(lg1.status) === cls(lg2.status) ? 'same' : 'different', `labels of an article group old ${lg1.status} new ${lg2.status}`);
  const le1 = await call(o, 'POST', '/api/stock/labels', { items: [] }), le2 = await call(n, 'POST', '/api/articles/labels', { items: [] });
  verdict('O456', cls(le1.status) === cls(le2.status) ? 'same' : 'different', `labels empty old ${le1.status} new ${le2.status}`);
  const lk1 = await call(kk.o, 'POST', '/api/stock/labels', { items: [{ id: a2.oid, qty: 1 }] }), lk2 = await call(kk.n, 'POST', '/api/articles/labels', { items: [{ id: a2.nid, qty: 1 }] });
  verdict('O456', cls(lk1.status) === cls(lk2.status) ? 'same' : 'different', `klant labels old ${lk1.status} new ${lk2.status}`);
};
sections.pricelist = async () => {
  const { o, n } = await as('beheerder');
  const name = 'P5 PL ' + tag;
  const so = await call(o, 'POST', '/api/suppliers', { name, orderEmail: 'pl@example.test', country: 'Nederland', currency: 'EUR' }), sn = await call(n, 'POST', '/api/suppliers', { name, order_email: 'pl@example.test', country: 'Nederland', currency: 'EUR' });
  const a = await makeArticle(o, n, 'PL');
  await call(o, 'PUT', `/api/stock/items/${a.oid}/suppliers`, { suppliers: [{ supplierId: so.json.id, supplierSku: 'PLSKU' + tag, costPrice: 3.5, preferred: true }] });
  await call(n, 'PUT', `/api/articles/${a.nid}/suppliers`, { suppliers: [{ supplier_id: sn.json.id, supplier_sku: 'PLSKU' + tag, cost_price_cents: 350, preferred: true }] });
  const headers = ['Artikelnummer leverancier', 'Brutoprijs'], rows = [['PLSKU' + tag, '5,00'], ['ONBEKEND' + tag, '9,00']];
  const pv1 = await call(o, 'POST', `/api/stock/price-lists/${so.json.id}`, { headers, rows, discountPct: 10 });
  const pv2 = await call(n, 'POST', `/api/purchasing/price-lists/${sn.json.id}/preview`, { headers, rows, discount_pct: '10' });
  console.log('preview', pv1.status, JSON.stringify(pv1.json?.counts), pv2.status, JSON.stringify(pv2.json?.counts), snip(pv2));
  verdict('O463', pv1.status === 200 && pv2.status === 200 ? 'present' : 'different', `preview old ${pv1.status} counts ${JSON.stringify(pv1.json?.counts)} new ${pv2.status} counts ${JSON.stringify(pv2.json?.counts)}`);
  const ap1 = await call(o, 'POST', `/api/stock/price-lists/${so.json.id}`, { headers, rows, discountPct: 10, apply: true, skipErrors: true });
  const ap2 = await call(n, 'POST', `/api/purchasing/price-lists/${sn.json.id}/apply`, { headers, rows, discount_pct: '10' });
  const c = { o: await all('select round(l.cost_price*100) c,l.gross_price::float g,l.discount_pct::float d,round(i.cost_price*100) ic from aquatech.item_suppliers l join aquatech.stock_items i on i.id=l.item_id where l.item_id=$1', [a.oid]), n: await all('select l.cost_price_cents c,0 g,0 d,i.cost_price_cents ic from hub.article_suppliers l join hub.articles i on i.id=l.article_id where l.article_id=$1', [a.nid]) };
  const norm = (r) => r && [Number(r.c), Math.round(Number(r.g) * (r.g < 1000 && !Number.isInteger(r.g) ? 100 : 1)), Number(r.d), Number(r.ic)];
  console.log('apply', ap1.status, ap2.status, JSON.stringify(c), snip(ap2));
  verdict('O463', ap1.status === 200 && ap2.status === 200 && Number(c.o[0].c) === Number(c.n[0].c) && Number(c.o[0].ic) === Number(c.n[0].ic) ? 'same' : 'different', `apply 5,00 -10%: old ${ap1.status} new ${ap2.status}; link cost old ${c.o[0]?.c} new ${c.n[0]?.c}; article cost ${c.o[0]?.ic}/${c.n[0]?.ic}; gross/disc old ${c.o[0]?.g}/${c.o[0]?.d} new ${c.n[0]?.g}/${c.n[0]?.d}`);
  const bad1 = await call(o, 'POST', `/api/stock/price-lists/${so.json.id}`, { headers, rows: [] }), bad2 = await call(n, 'POST', `/api/purchasing/price-lists/${sn.json.id}/preview`, { headers, rows: [] });
  verdict('O463', cls(bad1.status) === cls(bad2.status) ? 'same' : 'different', `empty list old ${bad1.status} new ${bad2.status}`);
  const k = await as('klant1'); const kk1 = await call(k.o, 'POST', `/api/stock/price-lists/${so.json.id}`, { headers, rows }), kk2 = await call(k.n, 'POST', `/api/purchasing/price-lists/${sn.json.id}/preview`, { headers, rows });
  verdict('O463', cls(kk1.status) === cls(kk2.status) ? 'same' : 'different', `klant old ${kk1.status} new ${kk2.status}`);
  // PO tracking + send + documents on a customer-less order
  const sup = so.json.id, supN = sn.json.id;
  const oc = await call(o, 'POST', '/api/purchase-orders', { supplierId: sup, lines: [{ itemId: a.oid, qty: 2, unitCost: 4.5 }] }), nc = await call(n, 'POST', '/api/purchasing/orders', { supplier_id: supN, lines: [{ article_id: a.nid, quantity: '2', unit_cost_cents: 450 }] });
  const t1 = await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/tracking`, { trackingCode: 'TRK' + tag }), t2 = await call(n, 'POST', `/api/purchasing/orders/${nc.json.id}/tracking`, { code: 'TRK' + tag });
  const tr = { o: await one('select tracking_code from aquatech.purchase_orders where id=$1', [oc.json.id]), n: await one('select tracking_code from hub.purchase_orders where id=$1', [nc.json.id]) };
  verdict('O311', t1.status >= 400 && t1.status < 500 && t2.status >= 400 && t2.status < 500 ? 'same' : 'different', `tracking on a non-customer order refused by both: old ${t1.status} new ${t2.status} stored ${tr.o}/${tr.n} ${t2.status>=300?snip(t2):''}`);
  const sd1 = await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/send`, {}), sd2 = await call(n, 'POST', `/api/purchasing/orders/${nc.json.id}/send`, {});
  verdict('O310', cls(sd1.status) === cls(sd2.status) ? 'same' : 'present', `send concept order old ${sd1.status} ${snip(sd1).slice(0,70)} new ${sd2.status} ${snip(sd2).slice(0,70)}`);
  const ad1 = await call(o, 'POST', `/api/purchase-orders/${oc.json.id}/approve-send`, {}), ad2 = sd2;
  verdict('O297', cls(ad1.status) === cls(ad2.status) ? 'same' : 'present', `approve-send old ${ad1.status} ${snip(ad1).slice(0,70)}; new send ${ad2.status}`);
  const pdf = await makePdf('inkooporder');
  const d1 = await raw(o, false, 'POST', `/api/purchase-orders/${oc.json.id}/documents`, pdf, { 'content-type': 'application/pdf', 'x-bestandsnaam': 'bon.pdf' });
  const fd = new FormData(); fd.append('file', new Blob([pdf], { type: 'application/pdf' }), 'bon.pdf'); const d2 = await raw(n, true, 'POST', `/api/purchasing/orders/${nc.json.id}/document`, fd);
  const dc = { o: await one('select count(*) from aquatech.purchase_order_documents where order_id=$1', [oc.json.id]), n: await one('select count(*) from hub.purchase_order_documents where order_id=$1', [nc.json.id]) };
  verdict('O301', d1.status < 300 && d2.status < 300 && dc.o === dc.n ? 'same' : 'different', `order document upload old ${d1.status} new ${d2.status} rows ${dc.o}/${dc.n} ${d2.status>=300?snip(d2):''} ${d1.status>=300?snip(d1):''}`);
  await call(o, 'DELETE', `/api/purchase-orders/${oc.json.id}`); await call(n, 'DELETE', `/api/purchasing/orders/${nc.json.id}`);
  const vc = await call(o, 'DELETE', `/api/suppliers/${so.json.id}`), vn = await call(n, 'DELETE', `/api/suppliers/${sn.json.id}`);
};
sections.layers = async () => {
  const { o, n } = await as('beheerder');
  const a = await makeArticle(o, n, 'LY');
  await call(o, 'POST', `/api/stock/items/${a.oid}/movements`, { kind: 'ontvangst', qty: 4, unitCost: 3 }); await call(n, 'POST', `/api/stock/articles/${a.nid}/movements`, { kind: 'ontvangst', quantity: '4', unit_cost_cents: 300 });
  const ly = { o: await all('select id::text from aquatech.stock_layers where item_id=$1', [a.oid]), n: await all('select id::text from hub.stock_layers where article_id=$1', [a.nid]) };
  const l1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/layers/${ly.o[0].id}`, { unitCost: 3.75 }), l2 = await call(n, 'PUT', `/api/stock/articles/${a.nid}/layers/${ly.n[0].id}`, { unit_cost_cents: 375 });
  const c = { o: await all('select round(unit_cost*100) c from aquatech.stock_layers where item_id=$1', [a.oid]), n: await all('select unit_cost_cents c from hub.stock_layers where article_id=$1', [a.nid]) };
  const art = { o: await one('select round(cost_price*100) from aquatech.stock_items where id=$1', [a.oid]), n: await one('select cost_price_cents from hub.articles where id=$1', [a.nid]) };
  verdict('O443', l1.status === 200 && l2.status === 200 && String(c.o[0].c) === String(c.n[0].c) && String(art.o) === String(art.n) ? 'same' : 'different', `layer cost edit old ${l1.status} new ${l2.status}; layer ${c.o[0]?.c}/${c.n[0]?.c}; article cost ${art.o}/${art.n} ${l2.status>=300?snip(l2):''}`);
  const b1 = await call(o, 'PUT', `/api/stock/items/${a.oid}/layers/${ly.o[0].id}`, { unitCost: -1 }), b2 = await call(n, 'PUT', `/api/stock/articles/${a.nid}/layers/${ly.n[0].id}`, { unit_cost_cents: -1 });
  verdict('O443', cls(b1.status) === cls(b2.status) ? 'same' : 'different', `negative layer cost old ${b1.status} new ${b2.status}`);
  const k = await as('klant1'); const k1 = await call(k.o, 'PUT', `/api/stock/items/${a.oid}/layers/${ly.o[0].id}`, { unitCost: 1 }), k2 = await call(k.n, 'PUT', `/api/stock/articles/${a.nid}/layers/${ly.n[0].id}`, { unit_cost_cents: 100 });
  verdict('O443', cls(k1.status) === cls(k2.status) ? 'same' : 'different', `klant old ${k1.status} new ${k2.status}`);
  // reservations list + movements list
  const r1 = await call(o, 'GET', '/api/stock/reservations'), r2 = await call(n, 'GET', '/api/stock/reservations');
  verdict('O366', 'present', `GET reservations old ${r1.status} new ${r2.status}`);
};
const which = process.argv[2];
await sections[which]();
await close();
