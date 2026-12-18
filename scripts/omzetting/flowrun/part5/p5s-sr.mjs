import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { NEW_BASE } from '../lib/env.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
import { pngBytes, multipart } from './p5s-png.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder'), oK = await oldAs('klant1'), nK = await newAs('klant1'), oI = await oldAs('installateur'), nI = await newAs('installateur');
const body = { kind: 'storing', urgent: true, subject: 'Zone 2 lekt', description: 'Er komt water uit de grond bij zone 2.', phone: '0612345678', email: 'klant1@voorbeeld.test', preferred: 'ochtend' };
const oc = await call(oK, 'POST', '/api/portal/requests', body), nc = await call(nK, 'POST', '/api/portal/requests', body);
console.log(brief(oc).slice(0, 200), '\n', brief(nc).slice(0, 300));
const oid = oc.json?.id, nid = nc.json?.id ?? nc.json?.data?.id;
const orow = await all("select kind,urgent,subject,status,phone from aquatech.service_requests where id=$1", [oid]), nrow = await all("select kind,urgent,subject,status,phone from hub.service_requests where id=$1", [nid]);
const bad = [await call(oK, 'POST', '/api/portal/requests', { subject: '' }), await call(nK, 'POST', '/api/portal/requests', { subject: '' })];
const stf = [await call(o, 'POST', '/api/portal/requests', body), await call(n, 'POST', '/api/portal/requests', body)];
console.log(JSON.stringify(orow), JSON.stringify(nrow), 'bad', bad.map((r) => r.status), 'staff create', stf.map((r) => r.status));
verdict('O270', oc.status === 201 && nc.status === 201 && orow[0].subject === nrow[0].subject && orow[0].status === nrow[0].status && cls(bad[0].status) === cls(bad[1].status) && cls(stf[0].status) === cls(stf[1].status) ? 'same' : 'different', `portal create ${oc.status}/${nc.status} stored ${JSON.stringify(orow[0])} vs ${JSON.stringify(nrow[0])}; invalid ${bad[0].status}/${bad[1].status}; staff account ${stf[0].status}/${stf[1].status}`);
// photo
const png = pngBytes(), thumb = pngBytes(20, 20);
const op = await call(oK, 'POST', `/api/portal/requests/${oid}/photos`, { image: png.toString('base64'), thumb: thumb.toString('base64') });
const np = await multipart(nK, NEW_BASE, `/api/portal/requests/${nid}/photos`, {}, { photo: png, thumb });
console.log('photo', brief(op).slice(0, 150), brief(np).slice(0, 200));
const opid = op.json?.id, npid = np.json?.id ?? np.json?.photo?.id;
const pb = [await call(oK, 'POST', `/api/portal/requests/${oid}/photos`, { image: 'AAAA' }), await multipart(nK, NEW_BASE, `/api/portal/requests/${nid}/photos`, {}, { photo: Buffer.from('x'), thumb: Buffer.from('x') })];
verdict('O273', op.status === 201 && np.status === 201 && cls(pb[0].status) === cls(pb[1].status) ? 'same' : 'different', `portal request photo ${op.status}/${np.status}; invalid ${pb[0].status}/${pb[1].status}`);
const pd = [await call(oK, 'DELETE', `/api/portal/requests/${oid}/photos/${opid}`), await call(nK, 'DELETE', `/api/portal/requests/${nid}/photos/${npid}`)];
const pd2 = [await call(oK, 'DELETE', `/api/portal/requests/${oid}/photos/${opid}`), await call(nK, 'DELETE', `/api/portal/requests/${nid}/photos/${npid}`)];
verdict('O274', pd[0].status === 200 && pd[1].status < 300 && cls(pd2[0].status) === cls(pd2[1].status) ? 'same' : 'different', `portal photo delete ${pd[0].status}/${pd[1].status}; again ${pd2[0].status}/${pd2[1].status}`);
// staff update
const u = [await call(o, 'PUT', `/api/service-requests/${oid}`, { status: 'in_behandeling', reply: 'We komen langs', note: 'intern' }), await call(n, 'PUT', `/api/service-requests/${nid}`, { status: 'in_behandeling', reply: 'We komen langs', note: 'intern' })];
console.log('upd', u.map((r) => brief(r).slice(0, 160)));
const ur = [await one("select status||'|'||reply||'|'||note from aquatech.service_requests where id=$1", [oid]), await one("select status||'|'||reply||'|'||note from hub.service_requests where id=$1", [nid])];
const ub = [await call(o, 'PUT', `/api/service-requests/${oid}`, { status: 'zzz' }), await call(n, 'PUT', `/api/service-requests/${nid}`, { status: 'zzz' })];
const uk = [await call(oK, 'PUT', `/api/service-requests/${oid}`, { status: 'afgehandeld' }), await call(nK, 'PUT', `/api/service-requests/${nid}`, { status: 'afgehandeld' })];
verdict('O353', u[0].status === 200 && u[1].status === 200 && ur[0] === ur[1] && cls(ub[0].status) === cls(ub[1].status) && cls(uk[0].status) === cls(uk[1].status) ? 'same' : 'different', `staff PUT ${u[0].status}/${u[1].status} stored '${ur[0]}' vs '${ur[1]}'; invalid status ${ub[0].status}/${ub[1].status}; klant ${uk[0].status}/${uk[1].status}`);
// to work order
const sid = await one("select id::text from aquatech.users where username='default-pariteit.installateur'");
const w = [await call(o, 'POST', `/api/service-requests/${oid}/workorder`, { assigneeId: sid }), await call(n, 'POST', `/api/service-requests/${nid}/workorder`, { assigneeId: sid })];
const w2 = [await call(o, 'POST', `/api/service-requests/${oid}/workorder`, {}), await call(n, 'POST', `/api/service-requests/${nid}/workorder`, {})];
console.log('wo', w.map((r) => brief(r).slice(0, 260)), w2.map((r) => r.status));
const wr = [await one("select w.number||'|'||w.status||'|'||coalesce(w.data->>'title','') from aquatech.work_orders w join aquatech.service_requests s on s.work_order_id=w.id where s.id=$1", [oid]), await one("select w.number||'|'||w.status||'|'||w.title from hub.work_orders w join hub.service_requests s on s.work_order_id=w.id where s.id=$1", [nid])];
const wk = [await call(oK, 'POST', `/api/service-requests/${oid}/workorder`, {}), await call(nK, 'POST', `/api/service-requests/${nid}/workorder`, {})];
verdict('O355', w[0].status === 201 && w[1].status === 201 && cls(w2[0].status) === cls(w2[1].status) && cls(wk[0].status) === cls(wk[1].status) ? 'same' : 'different', `to work order ${w[0].status}/${w[1].status} (${wr}); again ${w2[0].status}/${w2[1].status}; klant ${wk[0].status}/${wk[1].status}`);
// withdraw on another request
const c2 = [await call(oK, 'POST', '/api/portal/requests', body), await call(nK, 'POST', '/api/portal/requests', body)];
const wd = [await call(oK, 'POST', `/api/portal/requests/${c2[0].json.id}/withdraw`, {}), await call(nK, 'POST', `/api/portal/requests/${c2[1].json.id ?? c2[1].json.data?.id}/withdraw`, {})];
const wd2 = [await call(oK, 'POST', `/api/portal/requests/${c2[0].json.id}/withdraw`, {}), await call(nK, 'POST', `/api/portal/requests/${c2[1].json.id ?? c2[1].json.data?.id}/withdraw`, {})];
const wdo = [await call(oK, 'POST', `/api/portal/requests/${oid}/withdraw`, {}), await call(nK, 'POST', `/api/portal/requests/${nid}/withdraw`, {})];
verdict('O276', wd[0].status === 200 && wd[1].status === 200 && cls(wd2[0].status) === cls(wd2[1].status) && cls(wdo[0].status) === cls(wdo[1].status) ? 'same' : 'different', `withdraw ${wd[0].status}/${wd[1].status}; again ${wd2[0].status}/${wd2[1].status}; with work order ${wdo[0].status}/${wdo[1].status}`);
await close();
