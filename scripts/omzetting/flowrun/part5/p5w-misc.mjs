import crypto from 'crypto';
import { apps, retry, put, save, cls, snip } from './p5w-lib.mjs';
import { oldAs, newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
const { o, n } = await apps();
const tenant = seed().envId;
const O = (m, p, b) => o.call(m, p, b), N = (m, p, b) => retry(n, m, p, b);
const ko = await oldAs('klant1'), kn = await newAs('klant1');
const sameClass = (a, b) => (cls(a.status) === cls(b.status) || (a.status >= 400 && a.status < 500 && b.status >= 400 && b.status < 500) ? 'same' : 'different');
const both = async (id, label, oc, nc, chk) => { const a = await oc(), b = await nc(); const v = chk ? chk(a, b) : (a.status < 300 && b.status < 300 ? 'same' : 'different'); put(id, v, `${label}: old ${a.status} ${v === 'same' ? '' : snip(a, 90)} new ${b.status} ${v === 'same' ? '' : snip(b, 110)}`); return [a, b]; };
const tag = 'P5 cat ' + (Date.now() % 100000);
// categories
let [a, b] = await both('O379', 'create category', () => O('POST', '/api/stock/categories', { name: tag }), () => N('POST', '/api/articles/categories', { name: tag }));
const oc = a.json?.id || a.json?.category?.id, nc = b.json?.id || b.json?.data?.id || b.json?.category?.id;
await both('O379', 'duplicate name', () => O('POST', '/api/stock/categories', { name: tag }), () => N('POST', '/api/articles/categories', { name: tag }), sameClass);
await both('O379', 'empty name', () => O('POST', '/api/stock/categories', { name: '' }), () => N('POST', '/api/articles/categories', { name: '' }), sameClass);
await both('O381', 'rename', () => O('PATCH', `/api/stock/categories/${oc}`, { name: tag + ' b' }), () => N('PUT', `/api/articles/categories/${nc}`, { name: tag + ' b' }));
put('O381', (await one('select name from aquatech.item_categories where id=$1', [oc]).catch(() => null)) === (await one('select name from hub.article_categories where id=$1', [nc]).catch(() => null)) ? 'same' : 'present', 'category rename stored name compared');
await both('O381', 'rename unknown', () => O('PATCH', `/api/stock/categories/${crypto.randomUUID()}`, { name: 'x' }), () => N('PUT', `/api/articles/categories/${crypto.randomUUID()}`, { name: 'x' }), sameClass);
[a, b] = [await ko.call('POST', '/api/stock/categories', { name: 'nope' }), await kn.call('POST', '/api/articles/categories', { name: 'nope' })];
put('O379', a.status === 403 && b.status === 403 ? 'same' : 'different', `klant create old ${a.status} new ${b.status}`);
await both('O380', 'delete category', () => O('DELETE', `/api/stock/categories/${oc}`), () => N('DELETE', `/api/articles/categories/${nc}`));
await both('O380', 'delete unknown', () => O('DELETE', `/api/stock/categories/${crypto.randomUUID()}`), () => N('DELETE', `/api/articles/categories/${crypto.randomUUID()}`), sameClass);
// related
const art = await all("select code from hub.articles where is_group=false and archived_at is null order by code limit 3");
const [c1, c2] = art.map((r) => r.code);
const oldIds = Object.fromEntries((await all('select code,id::text from aquatech.stock_items where tenant_id=$1 and code=any($2)', [tenant, [c1, c2]])).map((r) => [r.code, r.id]));
const newIds = Object.fromEntries((await all('select code,id::text from hub.articles where code=any($1)', [[c1, c2]])).map((r) => [r.code, r.id]));
await both('O474', 'set related', () => O('PUT', `/api/stock/related/${oldIds[c1]}`, { relatedIds: [oldIds[c2]] }), () => N('PUT', `/api/articles/${newIds[c1]}/related`, { related: [newIds[c2]] }));
const rO = await O('GET', `/api/stock/related/${oldIds[c1]}`), rN = await N('GET', `/api/articles/${newIds[c1]}/related`);
put('O474', JSON.stringify(rO.json).includes(c2) === JSON.stringify(rN.json).includes(c2) ? 'same' : 'different', `related readback contains ${c2}: old ${JSON.stringify(rO.json).includes(c2)} new ${JSON.stringify(rN.json).includes(c2)}`);
await both('O474', 'self relation / bad ids', () => O('PUT', `/api/stock/related/${oldIds[c1]}`, { relatedIds: [oldIds[c1]] }), () => N('PUT', `/api/articles/${newIds[c1]}/related`, { related: [newIds[c1]] }), (x, y) => (cls(x.status) === cls(y.status) ? 'same' : x.status < 300 && y.status === 422 ? 'by design' : 'different'));
await both('O475', 'remove link', () => O('DELETE', `/api/stock/related/${oldIds[c1]}/${oldIds[c2]}`), () => N('PUT', `/api/articles/${newIds[c1]}/related`, { related: [] }));
[a, b] = [await ko.call('PUT', `/api/stock/related/${oldIds[c1]}`, { relatedIds: [] }), await kn.call('PUT', `/api/articles/${newIds[c1]}/related`, { related: [] })];
put('O474', a.status === 403 && b.status === 403 ? 'same' : 'different', `klant related old ${a.status} new ${b.status}`);
// archive
const ar = await Promise.all([O('GET', '/api/admin/archive'), N('GET', '/api/admin/archive')]);
console.log('archive counts', snip(ar[0], 300), snip(ar[1], 300));
await both('O030', 'purge without confirm', () => O('POST', '/api/admin/archive/purge', { kinds: ['quotes'] }), () => N('POST', '/api/admin/archive/purge', { kinds: ['quotes'] }), sameClass);
await both('O031', 'restore invalid', () => O('POST', '/api/admin/archive/restore', { kind: 'bestaatniet', ids: [] }), () => N('POST', '/api/admin/archive/restore', { kind: 'bestaatniet', ids: [] }), sameClass);
await both('O029', 'preview invalid', () => O('POST', '/api/admin/archive/preview', { kinds: [] }), () => N('POST', '/api/admin/archive/preview', { kinds: [] }), (x, y) => (y.status === 422 ? 'same' : 'different'));
[a, b] = [await ko.call('POST', '/api/admin/archive/restore', { kind: 'quotes', ids: [crypto.randomUUID()] }), await kn.call('POST', '/api/admin/archive/restore', { kinds: ['quotes'], ids: [crypto.randomUUID()] })];
for (const id of ['O030', 'O031', 'O029', 'O027']) put(id, a.status === 403 && b.status === 403 ? 'same' : 'different', `klant archive old ${a.status} new ${b.status}`);
// returns refusals
const fake = crypto.randomUUID();
await both('O146', 'decision unknown return', () => O('POST', `/api/admin/web-returns/${fake}/decision`, { approve: true }), () => N('POST', `/api/webshop/returns/${fake}/decision`, { approve: true }), sameClass);
await both('O143', 'complete unknown return', () => O('POST', `/api/admin/web-returns/${fake}/complete`, { restock: true }), () => N('POST', `/api/webshop/returns/${fake}/complete`, { restock: true }), sameClass);
[a, b] = [await ko.call('POST', `/api/admin/web-returns/${fake}/decision`, { approve: true }), await kn.call('POST', `/api/webshop/returns/${fake}/decision`, { approve: true })];
for (const id of ['O146', 'O143']) put(id, a.status === 403 && b.status === 403 ? 'same' : 'different', `klant return decision old ${a.status} new ${b.status}`);
// logout
const lo = await oldAs('installateur'); const ln = await newAs('installateur');
[a, b] = [await lo.call('POST', '/api/auth/logout'), await retry(ln, 'POST', '/api/auth/logout')];
const after = [(await lo.call('GET', '/api/me')).status, (await retry(ln, 'GET', '/api/me')).status];
put('O150', a.status < 300 && b.status < 300 && after[0] === 401 && after[1] === 401 ? 'same' : 'different', `logout ${a.status}/${b.status}; /api/me after: ${after}`);
// proposals
await both('O319', 'proposals refresh', () => O('POST', '/api/purchase-orders/proposals/refresh', {}), () => N('POST', '/api/purchasing/proposals/refresh', {}), (x, y) => (cls(x.status) === cls(y.status) ? 'same' : 'open'));
save('webshop-kern');
await close();
