// Part 6: planner API on both apps: plan lifecycle (create/update/history/delete/purge), review per role, BOM parity of quote-from-plan,
// sprinkler library override/reset, catalog prices, public planner endpoints.
import { oldAs, newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE } from '../lib/env.mjs';
import { all, one, close } from '../lib/db.mjs';
import { put, call, cls, snip } from './p6pl-lib.mjs';
const [o, n, oI, nI, oK, nK] = [await oldAs('beheerder'), await newAs('beheerder'), await oldAs('installateur'), await newAs('installateur'), await oldAs('klant1'), await newAs('klant1')];
const idOf = (r) => r.json?.id ?? r.json?.data?.id ?? r.json?.plan?.id;
const real = (await one("select data::text from aquatech.plans where id='9d171e63-e650-4dfe-a4c2-55b5b3cda633'"));
const base = JSON.parse(real);

// ---- lifecycle as installateur (own plan) ----
const oc = await call(oI, 'POST', '/api/plans', { data: { ...base, meta: { ...base.meta, name: 'P6PL levenscyclus' } } });
const nc = await call(nI, 'POST', '/api/plans', { data: { ...base, meta: { ...base.meta, name: 'P6PL levenscyclus' } } });
const [oid, nid] = [idOf(oc), idOf(nc)];
put('O240', oc.status === 201 && nc.status === 201 ? 'same' : 'different', `create real plan as installateur ${oc.status}/${nc.status}; ids ${!!oid}/${!!nid}`);
const sizes = [await one('select pg_column_size(data) from aquatech.plans where id=$1', [oid]), await one('select pg_column_size(data) from hub.plans where id=$1', [nid])];
const u1 = [await call(oI, 'PUT', `/api/plans/${oid}`, { data: { ...base, meta: { ...base.meta, name: 'P6PL v2' } } }), await call(nI, 'PUT', `/api/plans/${nid}`, { data: { ...base, meta: { ...base.meta, name: 'P6PL v2' } } })];
const u2 = [await call(oI, 'PUT', `/api/plans/${oid}`, { data: { ...base, meta: { ...base.meta, name: 'P6PL v3' } } }), await call(nI, 'PUT', `/api/plans/${nid}`, { data: { ...base, meta: { ...base.meta, name: 'P6PL v3' } } })];
const g = [await oI.call('GET', `/api/plans/${oid}`), await nI.call('GET', `/api/plans/${nid}`)];
const title = [g[0].json?.title ?? g[0].json?.plan?.title, g[1].json?.title ?? g[1].json?.data?.title];
const dataName = [g[0].json?.data?.meta?.name ?? g[0].json?.plan?.data?.meta?.name, g[1].json?.data?.meta?.name ?? g[1].json?.plan?.data?.meta?.name];
put('O244', u1[0].status === 200 && u1[1].status === 200 && u2[1].status === 200 && title[0] === title[1] && (dataName[0] === dataName[1]) ? 'same' : 'different', `update x2 ${u1.map((x) => x.status)}/${u2.map((x) => x.status)}; title read back ${title}, data.meta.name ${dataName}`);
put('O243', g[0].status === 200 && g[1].status === 200 ? 'same' : 'different', `read own plan ${g[0].status}/${g[1].status}`);
// foreign access: klant reads/changes installateur's plan
const f = [[await oK.call('GET', `/api/plans/${oid}`), await nK.call('GET', `/api/plans/${nid}`)], [await oK.call('PUT', `/api/plans/${oid}`, { data: base }), await nK.call('PUT', `/api/plans/${nid}`, { data: base })], [await oK.call('DELETE', `/api/plans/${oid}`), await nK.call('DELETE', `/api/plans/${nid}`)]];
put('O243', f.every(([a, b]) => cls(a.status) === cls(b.status)) ? 'same' : 'different', `klant on foreign plan GET/PUT/DELETE old ${f.map(([a]) => a.status)} new ${f.map(([, b]) => b.status)}`);
// history (beheer only)
const h = [await o.call('GET', `/api/admin/plans/${oid}/history`), await n.call('GET', `/api/plans/${nid}/history`)];
const hist = [h[0].json?.items ?? h[0].json?.history, h[1].json?.items ?? h[1].json?.data ?? h[1].json?.history];
const hdb = [(await one('select count(*) from aquatech.plan_history where plan_id=$1', [oid])), (await one('select count(*) from hub.plan_history where plan_id=$1', [nid]))];
const hI = [await oI.call('GET', `/api/admin/plans/${oid}/history`), await nI.call('GET', `/api/plans/${nid}/history`)];
put('O080', h[0].status === 200 && h[1].status === 200 && hist[0]?.length === hist[1]?.length && cls(hI[0].status) === cls(hI[1].status) ? 'same' : 'different', `history entries api ${hist[0]?.length}/${hist[1]?.length}, db rows ${hdb} (create+2 updates, merge rule); installateur denied ${hI[0].status}/${hI[1].status}`);
if (hist[0]?.[0] && hist[1]?.[0]) {
  const one1 = [await o.call('GET', `/api/admin/plans/${oid}/history/${hist[0][0].id}`), await n.call('GET', `/api/plans/${nid}/history/${hist[1][0].id}`)];
  put('O080', one1[0].status === 200 && one1[1].status === 200 ? 'same' : 'different', `single history snapshot ${one1[0].status}/${one1[1].status}`);
}
// list admin view, plan-requests
const la = [await o.call('GET', '/api/admin/plans'), await n.call('GET', '/api/plans?all=1&deleted=1')];
const lq = [await o.call('GET', '/api/admin/plans?q=P6PL'), await n.call('GET', '/api/admin/plan-requests?q=P6PL')];
put('O077', la[0].status === 200 && la[1].status === 200 && la[0].json.items.length === la[1].json.items.length ? 'same' : 'different', `admin plans list old ${la[0].json?.items?.length} new ${la[1].json?.items?.length} (same seed + my plan)`);
put('O061', lq[1].status === 200 ? 'present' : 'different', `plan-requests search P6PL old(/api/admin/plans?q) ${lq[0].status} items ${lq[0].json?.items?.length}; new ${lq[1].status} items ${lq[1].json?.items?.length ?? lq[1].json?.data?.length}`);
const x = await n.call('GET', '/api/admin/plan-requests.xlsx');
put('M065', x.status === 200 && x.buf.slice(0, 2).toString() === 'PK' ? 'present' : 'different', `new plan-requests.xlsx ${x.status} ${x.buf.length} bytes zip=${x.buf.slice(0, 2).toString() === 'PK'}`);
// soft delete by owner, then listings
const d = [await call(oI, 'DELETE', `/api/plans/${oid}`), await call(nI, 'DELETE', `/api/plans/${nid}`)];
const own = [await oI.call('GET', '/api/plans'), await nI.call('GET', '/api/plans')];
const seen = [own[0].json.items.some((i) => i.id === oid), own[1].json.items.some((i) => i.id === nid)];
const adminDel = [await o.call('GET', '/api/admin/plans?deleted=1'), await n.call('GET', '/api/plans?all=1&deleted=1')];
const inDel = [adminDel[0].json.items.find((i) => i.id === oid), adminDel[1].json.items.find((i) => i.id === nid)];
const rd = [await oI.call('GET', `/api/plans/${oid}`), await nI.call('GET', `/api/plans/${nid}`)];
const d2 = [await call(oI, 'DELETE', `/api/plans/${oid}`), await call(nI, 'DELETE', `/api/plans/${nid}`)];
put('O242', d[0].status === 200 && d[1].status < 300 && !seen[0] && !seen[1] && !!inDel[0] && !!inDel[1] ? 'same' : 'different', `soft delete ${d.map((x) => x.status)}; gone from own list ${!seen[0]}/${!seen[1]}; visible to admin with deleted=1 ${!!inDel[0]}/${!!inDel[1]}; owner read after delete ${rd[0].status}/${rd[1].status}; delete twice ${d2.map((x) => x.status)}`);
// purge: installateur denied, beheerder ok, history gone
const pI = [await oI.call('DELETE', `/api/admin/plans/${oid}`), await nI.call('DELETE', `/api/plans/${nid}/purge`)];
const pb = [await o.call('DELETE', `/api/admin/plans/${oid}`), await n.call('DELETE', `/api/plans/${nid}/purge`)];
const left = [await one('select count(*) from aquatech.plans where id=$1', [oid]), await one('select count(*) from hub.plans where id=$1', [nid])];
const lefth = [await one('select count(*) from aquatech.plan_history where plan_id=$1', [oid]), await one('select count(*) from hub.plan_history where plan_id=$1', [nid])];
put('O078', cls(pI[0].status) === cls(pI[1].status) && pb[0].status === 200 && pb[1].status < 300 && left[0] === left[1] && String(left[0]) === '0' && lefth.every((v) => String(v) === '0') ? 'same' : 'different', `purge installateur ${pI.map((x) => x.status)}; beheerder ${pb.map((x) => x.status)}; plan rows left ${left}, history rows left ${lefth}`);
// purge of a not-deleted plan
const t = [await call(oI, 'POST', '/api/plans', { data: base }), await call(nI, 'POST', '/api/plans', { data: base })];
const pn = [await o.call('DELETE', `/api/admin/plans/${idOf(t[0])}`), await n.call('DELETE', `/api/plans/${idOf(t[1])}/purge`)];
put('O078', cls(pn[0].status) === cls(pn[1].status) ? 'same' : 'different', `purge of a plan that was not soft-deleted first: old ${pn[0].status} new ${pn[1].status} ${snip(pn[1], 80)}`);
for (const [c, a] of [[o, '/api/admin/plans/'], [n, '/api/plans/']]) { const id = idOf(t[c === o ? 0 : 1]); await c.call('DELETE', a + id + (c === n ? '/purge' : '')); }

// ---- review: klant requests, installateur approves; klant edits approved -> back to ter_controle; quote only when approved ----
const kc = [await call(oK, 'POST', '/api/plans', { data: base }), await call(nK, 'POST', '/api/plans', { data: base })];
const [ok1, nk1] = [idOf(kc[0]), idOf(kc[1])];
const rs = async (sch, id) => one(`select review_status from ${sch}.plans where id=$1`, [id]);
const st0 = [await rs('aquatech', ok1), await rs('hub', nk1)];
const qBefore = [await oI.call('POST', '/api/quotes', { planId: ok1, customer: { name: 'x' }, lines: [] }), await nI.call('POST', '/api/quotes/from-plan', { plan_id: nk1 })];
const rr = [await call(oK, 'POST', `/api/plans/${ok1}/review-request`, { question: 'Klopt dit?' }), await call(nK, 'POST', `/api/plans/${nk1}/review-request`, { question: 'Klopt dit?' })];
const st1 = [await rs('aquatech', ok1), await rs('hub', nk1)];
const ap = [await call(oI, 'POST', `/api/plans/${ok1}/review`, { action: 'approve' }), await call(nI, 'POST', `/api/plans/${nk1}/review`, { action: 'approve' })];
const st2 = [await rs('aquatech', ok1), await rs('hub', nk1)];
const ed = [await call(oK, 'PUT', `/api/plans/${ok1}`, { data: { ...base, meta: { ...base.meta, name: 'klant wijzigt' } } }), await call(nK, 'PUT', `/api/plans/${nk1}`, { data: { ...base, meta: { ...base.meta, name: 'klant wijzigt' } } })];
const st3 = [await rs('aquatech', ok1), await rs('hub', nk1)];
put('O246', rr.every((r) => r.status === 200 || r.status === 201) && st0.join() === 'concept,concept' && st1.join() === 'ter_controle,ter_controle' ? 'same' : 'different', `klant review-request ${rr.map((x) => x.status)} status ${st0} -> ${st1}`);
put('O245', ap.every((r) => r.status === 200) && st2.join() === 'goedgekeurd,goedgekeurd' && st3.join() === 'ter_controle,ter_controle' ? 'same' : 'different', `installateur approve ${ap.map((x) => x.status)} -> ${st2}; klant edits approved plan ${ed.map((x) => x.status)} -> ${st3} (back to ter_controle on both)`);
// BOM parity
const bomRows = [];
for (const [planId, quoteId] of [['9d171e63-e650-4dfe-a4c2-55b5b3cda633', '082fa3db-9212-4404-8935-faaeeac5bb86'], ['2dee493c-073f-4c3c-8bd3-522792e0f769', '7d59fc43-6fff-45ef-b0c1-db15513c7abd'], ['fb5af46a-df5e-47c8-a6e0-2a358dc1e80a', '97364021-03f8-4dbc-b0a6-4cf4a4b6489b'], ['c4d95364-bb4f-4d9b-a446-2a7bfb9f904f', 'a50aa894-05c3-47b3-abd0-376c2ef2e33f'], ['8f09a233-0a2f-45fc-9567-1f8235a8146a', '3756bbce-b94b-46d6-ade8-5cbad49a437e'], ['1c90fb88-aa94-4a43-8a43-105cf57757fa', '95fd226e-812c-4659-b364-970cfd225315']]) {
  const old = (await one("select data::text from aquatech.quotes where id=$1", [quoteId]));
  const oldLines = JSON.parse(old).lines;
  const r = await call(n, 'POST', '/api/quotes/from-plan', { plan_id: planId });
  const qid = r.json?.id;
  const full = qid ? await n.call('GET', `/api/quotes/${qid}`) : r;
  const lines = full.json?.lines ?? full.json?.data?.lines ?? [];
  const sum = (list, f) => list.filter(f).reduce((m, l) => { const k = l.code || l.description || l.name; m[k] = (m[k] || 0) + Number(l.qty ?? l.quantity ?? 0); return m; }, {});
  const om = sum(oldLines, (l) => l.section === 'materiaal'), nm = sum(lines, (l) => (l.section ?? 'materiaal') === 'materiaal' && l.code);
  const keys = [...new Set([...Object.keys(om), ...Object.keys(nm)])];
  const diff = keys.filter((k) => om[k] !== nm[k]).map((k) => `${k}:${om[k]}/${nm[k]}`);
  const oldExcl = Math.round(oldLines.reduce((s, l) => s + (l.optional && !l.selected ? 0 : Number(l.qty) * Number(l.price)), 0) * 100);
  bomRows.push({ planId, oldLines: oldLines.length, newLines: lines.length, oldExcl, newExcl: r.json?.excl_cents, diff, status: r.status });
  if (qid) await n.call('DELETE', `/api/quotes/${qid}`);
}
console.log(JSON.stringify(bomRows, null, 1));
const bomOk = bomRows.every((b) => b.status === 201 && b.diff.length === 0);
put('S210', bomOk ? 'same' : 'different', `quote-from-plan on 6 approved seed plans: material code+qty identical to old stored quotes: ${bomRows.map((b) => `${b.oldLines}/${b.newLines} lines diff[${b.diff.slice(0, 3)}] excl ${b.oldExcl}/${b.newExcl}`).join('; ').slice(0, 220)}`);
// unapproved plan
const un = await n.call('POST', '/api/quotes/from-plan', { plan_id: '62762a61-d94d-47d5-b180-4ef105ced092' });
const unOld = await o.call('POST', '/api/quotes', { planId: '62762a61-d94d-47d5-b180-4ef105ced092', customer: { name: 'x' }, title: 'x', lines: [] });
put('S210', un.status === 409 && unOld.status === 409 ? 'same' : 'different', `quote from unapproved plan old ${unOld.status} ${unOld.json?.error} new ${un.status} ${un.json?.code ?? un.json?.error}`);
// cleanup klant plans
for (const [c, ids, p] of [[o, [ok1], '/api/admin/plans/'], [n, [nk1], '/api/plans/']]) for (const id of ids) { await c.call('DELETE', `/api/plans/${id}`); await c.call('DELETE', p + id + (c === n ? '/purge' : '')); }

// ---- sprinkler library ----
const lib = { bodies: [{ key: 'p6pl-body', brand: 'P6', name: 'P6PL behuizing', code: 'P6-B', popup: 10, mount: 'sproeikop', regBar: 2.5, minBar: 1.5, maxBar: 5, price: 3.5, active: true }], nozzles: [{ key: 'p6pl-noz', brand: 'P6', name: 'P6PL nozzle', code: 'P6-N', mount: 'sproeikop', group: 'spray', arcs: '90-210; 360', perf: [{ bar: 2, r: 4, q: 300 }, { bar: 3, r: 5, q: 380 }], price: 1.2, active: true }, { key: 'bad key!', group: 'spray' }] };
const sb = [await call(o, 'PUT', '/api/sprinkler-library', lib), await call(n, 'PUT', '/api/sprinkler-library', lib)];
const sg = [await o.call('GET', '/api/sprinkler-library'), await n.call('GET', '/api/sprinkler-library')];
const keysOf = (r) => JSON.stringify([(r.json.own?.bodies || []).map((e) => e.key), (r.json.own?.nozzles || []).map((e) => e.key)]);
const nozOwn = (r) => (r.json.own?.nozzles || []).find((e) => e.key === 'p6pl-noz');
put('O360', sb.every((r) => r.status === 200) && keysOf(sg[0]) === keysOf(sg[1]) && JSON.stringify(nozOwn(sg[0])?.perf) === JSON.stringify(nozOwn(sg[1])?.perf) ? 'same' : 'different', `PUT 1 body + 1 nozzle (+1 invalid key) ${sb.map((x) => x.status)}; stored keys old ${keysOf(sg[0])} new ${keysOf(sg[1])}; problems old ${JSON.stringify(sb[0].json?.problems)} new ${JSON.stringify(sb[1].json?.problems)}`);
const empty = [await o.call('PUT', '/api/sprinkler-library', { bodies: [], nozzles: [] }), await n.call('PUT', '/api/sprinkler-library', { bodies: [], nozzles: [] })];
put('O360', cls(empty[0].status) === cls(empty[1].status) ? 'same' : 'different', `PUT empty library old ${empty[0].status} new ${empty[1].status}`);
put('O359', sg.every((r) => r.status === 200) ? 'same' : 'different', `library read after override ${sg.map((x) => x.status)}; own present ${!!sg[0].json.own}/${!!sg[1].json.own}`);
const rsx = [await o.call('DELETE', '/api/sprinkler-library'), await n.call('DELETE', '/api/sprinkler-library')];
const sg2 = [await o.call('GET', '/api/sprinkler-library'), await n.call('GET', '/api/sprinkler-library')];
put('O358', rsx.every((r) => r.status === 200) && !sg2[0].json.own && !sg2[1].json.own ? 'same' : 'different', `reset ${rsx.map((x) => x.status)}; own after reset ${JSON.stringify(sg2[0].json.own)}/${JSON.stringify(sg2[1].json.own)}`);

// ---- catalog (assortment + prices) ----
const cat = [await o.call('GET', '/api/catalog'), await n.call('GET', '/api/catalog')];
const oa = cat[0].json.articles, na = cat[1].json.articles;
const common = Object.keys(oa).filter((k) => k in na);
const priceDiff = common.filter((k) => Math.abs(oa[k].price - na[k].price) > 0.005).map((k) => `${k}:${oa[k].price}/${na[k].price}`);
put('O287', common.length ? 'present' : 'different', `catalog articles old ${Object.keys(oa).length} new ${Object.keys(na).length}, common codes ${common.length}, price diffs ${priceDiff.length} ${priceDiff.slice(0, 4)}; assortment old ${cat[0].json.assortment?.length} new ${cat[1].json.assortment?.length}; old overlays WooCommerce sync (configured ${cat[0].json.configured}), new reads own articles`);
console.log('only old', Object.keys(oa).filter((k) => !(k in na)).slice(0, 20), 'only new', Object.keys(na).filter((k) => !(k in oa)).slice(0, 20));
const pub = [await client(OLD_BASE).call('GET', '/api/public/planner-catalog'), await client(NEW_BASE, { origin: 'http://localhost:5173' }).call('GET', '/api/public/planner-catalog')];
put('O287', pub[0].status === 200 && pub[1].status === 200 ? 'same' : 'different', `public planner catalog old ${pub[0].status} ${JSON.stringify(pub[0].json)} new ${pub[1].status} ${JSON.stringify(pub[1].json)}`);
const pd = [await client(OLD_BASE).call('GET', '/api/public/drawing?org=default-pariteit'), await client(NEW_BASE, { origin: 'http://localhost:5173' }).call('GET', '/api/public/drawing?org=default-pariteit')];
put('O282', pd[0].status === 200 && pd[1].status === 200 ? 'same' : 'different', `public drawing form info old ${pd[0].status} ${snip(pd[0], 80)} new ${pd[1].status} ${snip(pd[1], 80)}`);
await close();
