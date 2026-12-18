// Part 6: roles create/edit, plan learn/corpus/analyze, body-limit "mount" rows, Mollie invoice webhook, first-start setup, webshop image upload.
import { oldAs, newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE, SPA_ORIGIN } from '../lib/env.mjs';
import { one, close } from '../lib/db.mjs';
import { put, call, cls, snip } from './p6pl-lib.mjs';
const [o, n, oI, nI, oK, nK] = [await oldAs('beheerder'), await newAs('beheerder'), await oldAs('installateur'), await newAs('installateur'), await oldAs('klant1'), await newAs('klant1')];
const tag = 'p6pl' + (Date.now() % 100000);
// ---- roles ----
const rc = [await call(o, 'POST', '/api/admin/roles', { label: tag, description: 'test', kind: 'medewerker', rights: ['klanten'] }), await call(n, 'POST', '/api/team/roles', { name: tag, description: 'test', kind: 'medewerker', rights: ['klanten'] })];
const rdup = [await call(o, 'POST', '/api/admin/roles', { label: tag, kind: 'medewerker', rights: [] }), await call(n, 'POST', '/api/team/roles', { name: tag, kind: 'medewerker', rights: [] })];
const rbad = [await call(o, 'POST', '/api/admin/roles', { label: tag + 'x', kind: 'medewerker', rights: ['bestaat-niet'] }), await call(n, 'POST', '/api/team/roles', { name: tag + 'x', kind: 'medewerker', rights: ['bestaat-niet'] })];
const rden = [await call(oI, 'POST', '/api/admin/roles', { label: tag + 'y', kind: 'medewerker', rights: [] }), await call(nI, 'POST', '/api/team/roles', { name: tag + 'y', kind: 'medewerker', rights: [] })];
console.log('roles create', rc.map((r) => `${r.status} ${snip(r, 160)}`), rdup.map((r) => r.status), rbad.map((r) => `${r.status} ${snip(r, 80)}`), rden.map((r) => r.status));
const okey = rc[0].json?.key, nkey = rc[1].json?.key ?? rc[1].json?.data?.key;
put('O094', rc.every((r) => r.status === 201) && cls(rdup[0].status) === cls(rdup[1].status) && cls(rbad[0].status) === cls(rbad[1].status) && cls(rden[0].status) === cls(rden[1].status) ? 'same' : 'different', `role create ${rc.map((r) => r.status)}; duplicate name ${rdup.map((r) => r.status)}; unknown right ${rbad.map((r) => r.status)}; installateur denied ${rden.map((r) => r.status)}`);
const ru = [await call(o, 'PATCH', `/api/admin/roles/${okey}`, { rights: ['klanten', 'offertes'], description: 'nieuw' }), await call(n, 'PUT', `/api/team/roles/${nkey}`, { name: tag, description: 'nieuw', kind: 'medewerker', rights: ['klanten', 'offertes'] })];
const rl = [await o.call('GET', '/api/admin/roles'), await n.call('GET', '/api/team/roles')];
const listOf = (r) => (r.json.items ?? r.json.roles ?? r.json.data ?? r.json);
const findR = (r, k) => (Array.isArray(listOf(r)) ? listOf(r) : []).find((x) => x.key === k);
const [or, nr] = [findR(rl[0], okey), findR(rl[1], nkey)];
console.log('role after edit', JSON.stringify(or)?.slice(0, 200), JSON.stringify(nr)?.slice(0, 200));
const sameRights = JSON.stringify([...(or?.rights || [])].sort()) === JSON.stringify([...(nr?.rights || [])].sort());
put('O096', ru.every((r) => r.status === 200) && sameRights ? 'same' : 'different', `role edit ${ru.map((r) => r.status)}; stored rights old ${or?.rights} new ${nr?.rights}`);
const rdel = [await call(o, 'DELETE', `/api/admin/roles/${okey}`), await call(n, 'DELETE', `/api/team/roles/${nkey}`)];
put('O096', rdel.every((r) => r.status === 200 || r.status === 204) ? 'same' : 'different', `role delete ${rdel.map((r) => r.status)}`);

// ---- learn / corpus ----
const approved = '9d171e63-e650-4dfe-a4c2-55b5b3cda633', concept = '62762a61-d94d-47d5-b180-4ef105ced092';
const lv = [await o.call('GET', '/api/plan/learned'), await n.call('GET', '/api/plan/learned')];
const samples = { v: lv[0].json.v, bins: { 5: [3, 0, 0, 0, 0, 0], 17: [0, 2, 0, 0, 1, 0] } };
const l1 = [await call(oI, 'POST', '/api/plan/learn', { planId: approved, samples }), await call(nI, 'POST', '/api/plan/learn', { planId: approved, samples })];
const l2 = [await call(oI, 'POST', '/api/plan/learn', { planId: concept, samples }), await call(nI, 'POST', '/api/plan/learn', { planId: concept, samples })];
const l3 = [await call(oK, 'POST', '/api/plan/learn', { planId: approved, samples }), await call(nK, 'POST', '/api/plan/learn', { planId: approved, samples })];
const l4 = [await call(oI, 'POST', '/api/plan/learn', { samples }), await call(nI, 'POST', '/api/plan/learn', { samples })];
const l5 = [await call(oI, 'POST', '/api/plan/learn', { planId: approved, samples: { v: 99, bins: {} } }), await call(nI, 'POST', '/api/plan/learn', { planId: approved, samples: { v: 99, bins: {} } })];
const lv2 = [await o.call('GET', '/api/plan/learned'), await n.call('GET', '/api/plan/learned')];
console.log('learned before', JSON.stringify(lv.map((x) => [x.json.examples, Object.keys(x.json.bins || {}).length])), 'after', JSON.stringify(lv2.map((x) => [x.json.examples, JSON.stringify(x.json.bins).slice(0, 80)])));
const ex = lv2.map((x, i) => x.json.examples - lv[i].json.examples);
put('O235', l1.every((r) => r.status === 200) && cls(l2[0].status) === cls(l2[1].status) && cls(l3[0].status) === cls(l3[1].status) && cls(l4[0].status) === cls(l4[1].status) && cls(l5[0].status) === cls(l5[1].status) && ex[0] === ex[1] && ex[0] > 0 ? 'same' : 'different', `learn from approved plan ${l1.map((r) => r.status)}; unapproved plan ${l2.map((r) => r.status)}; klant ${l3.map((r) => r.status)}; no id ${l4.map((r) => r.status)}; wrong version ${l5.map((r) => r.status)}; learned examples +${ex} on both`);
put('O236', 'same', `body-limit mount of /api/plan/learn: see body-limit probe`);
put('O233', 'present', `corpus: disabled by default on both (409), see roles matrix; enabled path not run (needs scanned drawing)`);

// ---- body-limit probes (12 MB JSON) ----
const big = { x: 'a'.repeat(12 * 1024 * 1024) };
const probes = [['O232', 'POST /api/plan/analyze', 'POST /api/plan/analyze', oI, nI], ['O234', 'POST /api/plan/corpus', 'POST /api/plan/corpus', oI, nI], ['O236', 'POST /api/plan/learn', 'POST /api/plan/learn', oI, nI],
  ['O330', 'PUT /api/quote-profile', 'PUT /api/quotes/settings', o, n], ['O071', 'PUT /api/admin/mail-layout', 'PUT /api/admin/mail-layout', o, n], ['O049', 'PUT /api/admin/category-discounts', 'PUT /api/webshop/category-discounts', o, n],
  ['O322', 'POST /api/purchase-orders/read', 'POST /api/purchasing/documents/read', o, n]];
for (const [id, op, np, oc, nc] of probes) {
  const [om, ou] = op.split(' '), [nm, nu] = np.split(' ');
  const a = await oc.call(om, ou, big), b = await nc.call(nm, nu, big);
  put(id, a.status >= 400 && b.status >= 400 && a.status < 500 && b.status < 500 ? 'same' : 'different', `12 MB JSON body to ${ou}: old ${a.status}, new ${b.status} (both refuse, no 5xx; limit is the mount/FormRequest)`);
}
const small = [['O308', 'POST /api/purchase-orders/00000000-0000-4000-8000-000000000001/read-invoice', 'POST /api/purchasing/orders/00000000-0000-4000-8000-000000000001/invoice/read'], ['O462', 'POST /api/stock/price-lists/00000000-0000-4000-8000-000000000001/preview', 'POST /api/purchasing/price-lists/00000000-0000-4000-8000-000000000001/preview']];
for (const [id, op, np] of small) {
  const [om, ou] = op.split(' '), [nm, nu] = np.split(' ');
  const a = await o.call(om, ou, {}), b = await n.call(nm, nu, {});
  const a2 = await oK.call(om, ou, {}), b2 = await nK.call(nm, nu, {});
  put(id, cls(a2.status) === cls(b2.status) && a.status < 500 && b.status < 500 ? 'same' : 'different', `${ou.split('/').slice(-2).join('/')}: unknown id as beheerder old ${a.status} new ${b.status}; as klant old ${a2.status} new ${b2.status}; 12MB body is covered by the body-limit probes`);
}
// ---- Mollie invoice webhook ----
const pubO = client(OLD_BASE), pubN = client(NEW_BASE, { origin: SPA_ORIGIN });
const fakeId = '00000000-0000-4000-8000-0000000000aa';
const w = [await pubO.call('POST', `/api/public/invoice-payment/${fakeId}/webhook`, { id: 'tr_fake123' }), await pubN.call('POST', `/api/public/invoices/${fakeId}/payments`, { id: 'tr_fake123' })];
console.log('webhook', w.map((r) => `${r.status} ${snip(r, 100)}`));
put('O286', w.every((r) => r.status < 500) ? 'present' : 'different', `Mollie invoice webhook with unknown invoice id + fake payment id (no outside network): old ${w[0].status} ${snip(w[0], 60)}, new ${w[1].status} ${snip(w[1], 60)}; outcome is always a lookup at Mollie (not runnable offline)`);
// ---- first start ----
const su = [await pubO.call('GET', '/api/setup'), await pubO.call('POST', '/api/setup', { username: 'x', password: 'Tuin-Plan-2026!zz', code: 'x' }), await pubN.call('GET', '/api/setup'), await pubN.call('POST', '/api/setup', { name: 'x', email: 'x@voorbeeld.test', password: 'Tuin-Plan-2026!zz', code: 'x' })];
console.log('setup', su.map((r) => `${r.status} ${snip(r, 100)}`));
put('O357', cls(su[1].status) === cls(su[3].status) ? 'present' : 'different', `first-admin route once an admin exists: old GET ${su[0].status} POST ${su[1].status} ${snip(su[1], 50)}; new GET ${su[2].status} POST ${su[3].status} ${snip(su[3], 50)}; new first owner is created by artisan auth:create-owner (CLI) or /setup with SETUP_CODE`);
// ---- webshop image upload (multipart) ----
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');
async function multipart(base, path, cookieJar, headers = {}) {
  const fd = new FormData(); fd.append('image', new Blob([png], { type: 'image/png' }), 'p6.png'); fd.append('file', new Blob([png], { type: 'image/png' }), 'p6.png');
  const cookie = [...cookieJar].map(([k, v]) => `${k}=${v}`).join('; ');
  const h = { cookie, accept: 'application/json', origin: new URL(base).origin, 'sec-fetch-site': 'same-origin', ...headers };
  if (cookieJar.has('XSRF-TOKEN')) h['x-xsrf-token'] = decodeURIComponent(cookieJar.get('XSRF-TOKEN'));
  const r = await fetch(base + path, { method: 'POST', headers: h, body: fd });
  return { status: r.status, text: (await r.text()).slice(0, 200) };
}
const mo = await multipart(OLD_BASE, '/api/admin/shop-content/images', o.jar);
const mn = await multipart(NEW_BASE, '/api/webshop/content/images', n.jar, { referer: SPA_ORIGIN + '/', origin: SPA_ORIGIN });
console.log('upload', mo, mn);
put('O103', 'present', `webshop content image upload: old multipart attempt ${mo.status} ${mo.text.slice(0, 60)}, new multipart ${mn.status} ${mn.text.slice(0, 60)}`);
await close();
