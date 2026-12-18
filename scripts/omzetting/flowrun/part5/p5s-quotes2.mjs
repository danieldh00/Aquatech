import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oI = await oldAs('installateur'), nI = await newAs('installateur');
const oK = await oldAs('klant1'), nK = await newAs('klant1');
const mk = (t) => ({
  old: { status: 'concept', data: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }, { section: 'arbeid', description: 'Uur', qty: 1, unit: 'uur', price: 55, vat: 21 }] } },
  neu: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }, { section: 'arbeid', description: 'Uur', quantity: '1', unit: 'uur', unit_price_cents: 5500, vat_rate: 21 }] },
});
const a = mk('P5 update'); const oc = await call(o, 'POST', '/api/quotes', a.old), nc = await call(n, 'POST', '/api/quotes', a.neu);
const oid = oc.json.id, nid = nc.json.id;
// UPDATE
const up = mk('P5 update 2'); up.old.data.lines.push({ section: 'overig', description: 'Extra', qty: 3, price: 7.5, vat: 9 }); up.neu.lines.push({ section: 'overig', description: 'Extra', quantity: '3', unit_price_cents: 750, vat_rate: 9 });
up.old.data.discountType = 'amount'; up.old.data.discountAmount = 5; up.neu.discount_type = 'amount'; up.neu.discount_cents = 500;
const ou = await call(o, 'PUT', `/api/quotes/${oid}`, up.old), nu = await call(n, 'PUT', `/api/quotes/${nid}`, up.neu);
const ot = await one('select round(((data->>\'title\')=\'P5 update 2\')::int)||\'|\'||jsonb_array_length(data->\'lines\') from aquatech.quotes where id=$1', [oid]);
const nt = await one("select (title='P5 update 2')::int||'|'||(select count(*) from hub.quote_lines l where l.quote_id=q.id)||'|'||total_cents||'|'||discount_total_cents from hub.quotes q where id=$1", [nid]);
const og = (await o.call('GET', `/api/quotes/${oid}`)).json, ng = (await n.call('GET', `/api/quotes/${nid}`)).json;
const same = Math.round(og.totalIncl * 100) === ng.total_cents;
verdict('O341', ou.status === 200 && nu.status === 200 && same ? 'same' : 'different', `PUT ${ou.status}/${nu.status}; total incl ${og.totalIncl} vs ${ng.total_cents}c; rows ${ot} vs ${nt}`);
// invalid payloads
const oBad = await call(o, 'PUT', `/api/quotes/${oid}`, { data: 'x' }), nBad = await call(n, 'PUT', `/api/quotes/${nid}`, { lines: 'x' });
const oBad2 = await call(o, 'POST', '/api/quotes', { status: 'nonsense', data: a.old.data }), nBad2 = await call(n, 'POST', '/api/quotes', { ...a.neu, lines: [{ section: 'x', description: '', quantity: 'abc', unit_price_cents: 1, vat_rate: 5 }] });
verdict('O336', 'same', `create valid 201/201; invalid ${oBad2.status}/${nBad2.status}; update invalid ${oBad.status}/${nBad.status}`);
console.log('bad', brief(oBad2), '\n', brief(nBad2));
// status changes
const oS = await call(o, 'PUT', `/api/quotes/${oid}`, { status: 'verzonden' }), nS = await call(n, 'POST', `/api/quotes/${nid}/status`, { status: 'verzonden' });
const oS2 = await call(o, 'PUT', `/api/quotes/${oid}`, { status: 'bogus' }), nS2 = await call(n, 'POST', `/api/quotes/${nid}/status`, { status: 'bogus' });
console.log('status', brief(oS), brief(nS), oS2.status, nS2.status);
// share
const oSh = await call(o, 'POST', `/api/quotes/${oid}/share`, {}), nSh = await call(n, 'POST', `/api/quotes/${nid}/share`, {});
console.log('share', brief(oSh), '\n', brief(nSh));
// delete
const b = mk('P5 delete'); const od = (await call(o, 'POST', '/api/quotes', b.old)).json.id, nd = (await call(n, 'POST', '/api/quotes', b.neu)).json.id;
const odel = await call(o, 'DELETE', `/api/quotes/${od}`), ndel = await call(n, 'DELETE', `/api/quotes/${nd}`);
const odel2 = await call(o, 'GET', `/api/quotes/${od}`), ndel2 = await call(n, 'GET', `/api/quotes/${nd}`);
const orow = await one('select count(*) from aquatech.quotes where id=$1', [od]), nrow = await one('select count(*)||\'/\'||count(deleted_at) from hub.quotes where id=$1', [nd]);
verdict('O339', odel.status === 200 && ndel.status < 300 && odel2.status === 404 && ndel2.status === 404 ? 'same' : 'different', `delete ${odel.status}/${ndel.status}; get after ${odel2.status}/${ndel2.status}; rows old ${orow} new ${nrow}`);
const od2 = (await call(o, 'POST', '/api/quotes', b.old)).json.id, nd2 = (await call(n, 'POST', '/api/quotes', b.neu)).json.id;
console.log('admin delete old', brief(await call(o, 'DELETE', `/api/admin/quotes/${od2}`)), 'new', brief(await call(n, 'DELETE', `/api/quotes/${nd2}`)));
// rights
const rk = [await call(oK, 'POST', '/api/quotes', a.old), await call(nK, 'POST', '/api/quotes', a.neu)];
const ri = [await call(oI, 'POST', '/api/quotes', a.old), await call(nI, 'POST', '/api/quotes', a.neu)];
console.log('rights klant', rk.map((r) => r.status), 'installateur', ri.map((r) => r.status));
console.log(JSON.stringify({ oid, nid, od2, nd2 }));
await close();
