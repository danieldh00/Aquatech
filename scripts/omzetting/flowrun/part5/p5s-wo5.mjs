import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const [ow, nw, oq, nq] = process.argv.slice(2);
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oI = await oldAs('installateur'), nI = await newAs('installateur'), oK = await oldAs('klant1'), nK = await newAs('klant1'), oP = await oldAs('planner'), nP = await newAs('planner');
// create from quote when a WO already exists
const c1 = [await call(o, 'POST', '/api/workorders', { quoteId: oq }), await call(n, 'POST', '/api/workorders', { quote_id: nq })];
console.log('create dup', c1.map((r) => brief(r).slice(0, 200)));
// delete -> restore -> create anew
const d = [await call(o, 'DELETE', `/api/workorders/${ow}`), await call(n, 'DELETE', `/api/workorders/${nw}`)];
const del = [await one("select (deleted_at is not null)::text from aquatech.work_orders where id=$1", [ow]).catch(() => null), await one("select (deleted_at is not null)::text from hub.work_orders where id=$1", [nw])];
const g = [await call(o, 'GET', `/api/workorders/${ow}`), await call(n, 'GET', `/api/workorders/${nw}`)];
const dk = [await call(oK, 'DELETE', `/api/workorders/${ow}`), await call(nK, 'DELETE', `/api/workorders/${nw}`)];
verdict('O524', d[0].status === 200 && d[1].status < 300 && cls(dk[0].status) === cls(dk[1].status) ? 'same' : 'different', `WO soft delete ${d[0].status}/${d[1].status} deleted flag ${del}; GET after ${g[0].status}/${g[1].status}; klant ${dk[0].status}/${dk[1].status}`);
const r = [await call(o, 'POST', `/api/workorders/${ow}/restore`, {}), await call(n, 'POST', `/api/workorders/${nw}/restore`, {})];
const r2 = [await call(o, 'POST', `/api/workorders/${ow}/restore`, {}), await call(n, 'POST', `/api/workorders/${nw}/restore`, {})];
const g2 = [await call(o, 'GET', `/api/workorders/${ow}`), await call(n, 'GET', `/api/workorders/${nw}`)];
const rI = [await call(oI, 'POST', `/api/workorders/${ow}/restore`, {}), await call(nI, 'POST', `/api/workorders/${nw}/restore`, {})];
verdict('O539', r[0].status === 200 && r[1].status < 300 && g2[0].status === 200 && g2[1].status === 200 && cls(r2[0].status) === cls(r2[1].status) ? 'same' : 'different', `restore ${r[0].status}/${r[1].status}; GET after ${g2[0].status}/${g2[1].status}; restore not-deleted ${r2[0].status}/${r2[1].status}; installateur ${rI[0].status}/${rI[1].status}`);
// create WO from quote: delete+purge then POST
const p = [await call(o, 'DELETE', `/api/workorders/${ow}`), await call(n, 'DELETE', `/api/workorders/${nw}`)];
const pp = [await call(oI, 'DELETE', `/api/admin/workorders/${ow}`), await call(nI, 'DELETE', `/api/admin/workorders/${nw}`)];
const pu = [await call(o, 'DELETE', `/api/admin/workorders/${ow}`), await call(n, 'DELETE', `/api/admin/workorders/${nw}`)];
const left = [await one("select count(*) from aquatech.work_orders where id=$1", [ow]), await one("select count(*) from hub.work_orders where id=$1", [nw])];
console.log('purge', pp.map((x) => x.status), pu.map((x) => x.status), left);
const c2 = [await call(o, 'POST', '/api/workorders', { quoteId: oq }), await call(n, 'POST', '/api/workorders', { quote_id: nq })];
console.log('create after purge', c2.map((r) => brief(r).slice(0, 250)));
const ow2 = c2[0].json?.id, nw2 = c2[1].json?.id;
const row = [await one("select number||'|'||status||'|'||jsonb_array_length(data->'steps')||'|'||jsonb_array_length(data->'materials') from aquatech.work_orders where id=$1", [ow2]), await one("select number||'|'||status||'|'||jsonb_array_length(data->'steps')||'|'||jsonb_array_length(data->'materials') from hub.work_orders where id=$1", [nw2])];
const cbad = [await call(o, 'POST', '/api/workorders', {}), await call(n, 'POST', '/api/workorders', {})];
const cK = [await call(oK, 'POST', '/api/workorders', { quoteId: oq }), await call(nK, 'POST', '/api/workorders', { quote_id: nq })];
verdict('O521', c2[0].status === 201 && c2[1].status === 201 && cls(cbad[0].status) === cls(cbad[1].status) && cls(cK[0].status) === cls(cK[1].status) ? 'same' : 'different', `create from accepted quote ${c2[0].status}/${c2[1].status} rows ${row}; existing WO dup ${c1[0].status}/${c1[1].status}; invalid ${cbad[0].status}/${cbad[1].status}; klant ${cK[0].status}/${cK[1].status}`);
verdict('O148', pu[0].status === 200 && pu[1].status < 300 && left[0] === left[1] ? 'same' : 'different', `admin purge ${pu[0].status}/${pu[1].status} rows left ${left}; installateur ${pp[0].status}/${pp[1].status}`);
console.log(JSON.stringify({ ow2, nw2 }));
await close();
