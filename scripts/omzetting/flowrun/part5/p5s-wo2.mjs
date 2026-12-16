import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call, cls } from './p5s-lib.mjs';
const [ow, nw] = process.argv.slice(2);
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oI = await oldAs('installateur'), nI = await newAs('installateur');
const oK = await oldAs('klant1'), nK = await newAs('klant1');
const today = new Date().toISOString().slice(0, 10);
// HOURS
const oh = await call(o, 'POST', `/api/workorders/${ow}/hours`, { workDate: today, startTime: '08:00', endTime: '12:30', breakMinutes: 30, kind: 'werk', note: 'ochtend', clientId: 'p5-h-' + Date.now() });
const nh = await call(n, 'POST', `/api/workorders/${nw}/hours`, { work_date: today, start_time: '08:00', end_time: '12:30', break_minutes: 30, kind: 'werk', note: 'ochtend', client_id: 'p5-h-' + Date.now() });
console.log('hours', brief(oh).slice(0, 300), '\n', brief(nh).slice(0, 400));
const ohId = oh.json?.id, nhId = nh.json?.id ?? nh.json?.data?.id ?? nh.json?.entry?.id;
const orow = await one("select minutes||'|'||kind||'|'||note from aquatech.work_order_hours where id=$1", [ohId]), nrow = await one("select minutes||'|'||kind||'|'||note from hub.work_order_hours where id=$1", [nhId]);
// invalid, future
const hb = [await call(o, 'POST', `/api/workorders/${ow}/hours`, { workDate: 'x' }), await call(n, 'POST', `/api/workorders/${nw}/hours`, { work_date: 'x' })];
const hf = [await call(o, 'POST', `/api/workorders/${ow}/hours`, { workDate: '2030-01-01', minutes: 60 }), await call(n, 'POST', `/api/workorders/${nw}/hours`, { work_date: '2030-01-01', minutes: 60 })];
const hk = [await call(oK, 'POST', `/api/workorders/${ow}/hours`, { workDate: today, minutes: 60 }), await call(nK, 'POST', `/api/workorders/${nw}/hours`, { work_date: today, minutes: 60 })];
verdict('O528', oh.status === 201 && nh.status === 201 && orow === nrow && cls(hb[0].status) === cls(hb[1].status) && cls(hk[0].status) === cls(hk[1].status) ? 'same' : 'different', `hours POST ${oh.status}/${nh.status} stored '${orow}' vs '${nrow}'; invalid ${hb[0].status}/${hb[1].status}; future ${hf[0].status}/${hf[1].status}; klant ${hk[0].status}/${hk[1].status}`);
// update
const ohu = await call(o, 'PUT', `/api/workorders/${ow}/hours/${ohId}`, { workDate: today, minutes: 90, kind: 'meerwerk', note: 'x' });
const nhu = await call(n, 'PUT', `/api/workorders/${nw}/hours/${nhId}`, { work_date: today, minutes: 90, kind: 'meerwerk', note: 'x' });
const orow2 = await one("select minutes||'|'||kind||'|'||note from aquatech.work_order_hours where id=$1", [ohId]), nrow2 = await one("select minutes||'|'||kind||'|'||note from hub.work_order_hours where id=$1", [nhId]);
const ohu2 = await call(o, 'PUT', `/api/workorders/${ow}/hours/${ohId}`, { workDate: 'x' }), nhu2 = await call(n, 'PUT', `/api/workorders/${nw}/hours/${nhId}`, { work_date: 'x' });
verdict('O530', ohu.status === 200 && nhu.status === 200 && orow2 === nrow2 && cls(ohu2.status) === cls(nhu2.status) ? 'same' : 'different', `hours PUT ${ohu.status}/${nhu.status} stored '${orow2}' vs '${nrow2}' (new with start/end cleared? check); invalid ${ohu2.status}/${nhu2.status}`);
const ohd = await call(o, 'DELETE', `/api/workorders/${ow}/hours/${ohId}`), nhd = await call(n, 'DELETE', `/api/workorders/${nw}/hours/${nhId}`);
const cnt = [await one("select count(*) from aquatech.work_order_hours where id=$1", [ohId]), await one("select count(*) from hub.work_order_hours where id=$1", [nhId])];
const ohd2 = await call(o, 'DELETE', `/api/workorders/${ow}/hours/${ohId}`), nhd2 = await call(n, 'DELETE', `/api/workorders/${nw}/hours/${nhId}`);
verdict('O529', ohd.status === 200 && nhd.status < 300 && cnt[0] === cnt[1] && cls(ohd2.status) === cls(nhd2.status) ? 'same' : 'different', `hours DELETE ${ohd.status}/${nhd.status} rows left ${cnt}; again ${ohd2.status}/${nhd2.status}`);
// MATERIALS
const om = await call(o, 'POST', `/api/workorders/${ow}/materials`, { usedOn: today, code: '', description: 'Koppeling 25mm', unit: 'st', qty: 3, note: 'n', clientId: 'p5-m-' + Date.now() });
const nm = await call(n, 'POST', `/api/workorders/${nw}/materials`, { used_on: today, code: '', description: 'Koppeling 25mm', unit: 'st', quantity_hundredths: 300, note: 'n', client_id: 'p5-m-' + Date.now() });
console.log('mat', brief(om).slice(0, 250), '\n', brief(nm).slice(0, 400));
const omId = om.json?.id, nmId = nm.json?.id ?? nm.json?.entry?.id ?? nm.json?.data?.id;
const omr = await one("select qty::text||'|'||description from aquatech.work_order_materials where id=$1", [omId]), nmr = await one("select quantity_hundredths::text||'|'||description from hub.work_order_materials where id=$1", [nmId]);
const mb = [await call(o, 'POST', `/api/workorders/${ow}/materials`, { usedOn: today, qty: 0, description: 'x' }), await call(n, 'POST', `/api/workorders/${nw}/materials`, { used_on: today, quantity_hundredths: 0, description: 'x' })];
const mn = [await call(o, 'POST', `/api/workorders/${ow}/materials`, { usedOn: today, qty: 1 }), await call(n, 'POST', `/api/workorders/${nw}/materials`, { used_on: today, quantity_hundredths: 100 })];
const mk = [await call(oK, 'POST', `/api/workorders/${ow}/materials`, { usedOn: today, qty: 1, description: 'x' }), await call(nK, 'POST', `/api/workorders/${nw}/materials`, { used_on: today, quantity_hundredths: 100, description: 'x' })];
verdict('O531', om.status === 201 && nm.status === 201 && omr.split('|')[0] * 100 == nmr.split('|')[0] && cls(mb[0].status) === cls(mb[1].status) && cls(mk[0].status) === cls(mk[1].status) ? 'same' : 'different', `material POST ${om.status}/${nm.status} stored '${omr}' vs '${nmr}'; qty 0 ${mb[0].status}/${mb[1].status}; no code/description ${mn[0].status}/${mn[1].status}; klant ${mk[0].status}/${mk[1].status}`);
const omu = await call(o, 'PUT', `/api/workorders/${ow}/materials/${omId}`, { usedOn: today, description: 'Koppeling 32mm', unit: 'st', qty: -1, note: '' });
const nmu = await call(n, 'PUT', `/api/workorders/${nw}/materials/${nmId}`, { used_on: today, description: 'Koppeling 32mm', unit: 'st', quantity_hundredths: -100, note: '' });
const omr2 = await one("select qty::text||'|'||description from aquatech.work_order_materials where id=$1", [omId]), nmr2 = await one("select quantity_hundredths::text||'|'||description from hub.work_order_materials where id=$1", [nmId]);
verdict('O533', omu.status === 200 && nmu.status === 200 && omr2.split('|')[1] === nmr2.split('|')[1] && omr2.split('|')[0] * 100 == nmr2.split('|')[0] ? 'same' : 'different', `material PUT (return -1) ${omu.status}/${nmu.status} stored '${omr2}' vs '${nmr2}'`);
const omd = await call(o, 'DELETE', `/api/workorders/${ow}/materials/${omId}`), nmd = await call(n, 'DELETE', `/api/workorders/${nw}/materials/${nmId}`);
const omd2 = await call(o, 'DELETE', `/api/workorders/${ow}/materials/${omId}`), nmd2 = await call(n, 'DELETE', `/api/workorders/${nw}/materials/${nmId}`);
verdict('O532', omd.status === 200 && nmd.status < 300 && cls(omd2.status) === cls(nmd2.status) ? 'same' : 'different', `material DELETE ${omd.status}/${nmd.status}; again ${omd2.status}/${nmd2.status}`);
await close();
