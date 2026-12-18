import { as, call, brief, cls, verdict, db } from './p6op-lib.mjs';
import zlib from 'zlib';
import { png } from './p6op-lib.mjs';
const k1 = await as('klant1'), k2 = await as('klant2');
// noisy PNG > 100 bytes: random pixels do not compress
const noisy = (() => { const b = png(40); return b; })();
import crypto from 'crypto';
// build a PNG with random rows by reusing png() header and replacing IDAT is complex; use many distinct chunk text instead
const base = png(16); const text = Buffer.concat([Buffer.from([0,0,1,0]), Buffer.from('tEXt'), Buffer.alloc(256, 65), Buffer.alloc(4)]);
const sigBuf = Buffer.concat([base.subarray(0, base.length - 12), text, base.subarray(base.length - 12)]);
const sig = 'data:image/png;base64,' + sigBuf.toString('base64');
const QID = '3756bbce-b94b-46d6-ade8-5cbad49a437e';
const cnt = async () => [Number((await db.all("select count(*) from aquatech.work_orders"))[0].count), Number((await db.all("select count(*) from hub.work_orders"))[0].count), Number((await db.all("select count(*) from aquatech.invoices"))[0].count), Number((await db.all("select count(*) from hub.invoices"))[0].count)];
const ver = [(await call(k2.o, 'GET', `/api/quotes/${QID}`)).json.version, (await call(k2.n, 'GET', `/api/portal/quotes/${QID}`)).json.version];
const b = await cnt();
const noName1 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord', terms: true, signature: sig, version: ver[0] }), noName2 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord', terms: true, signature: sig });
console.log('noName', noName1.status, noName2.status, brief(noName1).slice(0, 100), brief(noName2).slice(0, 100));
const noTerms1 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', signature: sig }), noTerms2 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', signature: sig });
console.log('noTerms', noTerms1.status, noTerms2.status, brief(noTerms1).slice(0, 100), brief(noTerms2).slice(0, 100));
const a1 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true, signature: sig, version: ver[0] });
const a2 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true, signature: sig, version: ver[1] });
console.log('accept old', brief(a1).slice(0, 200)); console.log('accept new', brief(a2).slice(0, 200));
const st = [(await db.all("select status from aquatech.quotes where id=$1", [QID]))[0]?.status, (await db.all("select status from hub.quotes where id=$1", [QID]))[0]?.status];
const af = await cnt();
const wo = [(await db.all("select number,status from aquatech.work_orders where quote_id=$1", [QID])).map(r=>r.number+':'+r.status), (await db.all("select number,status from hub.work_orders where quote_id=$1", [QID])).map(r=>r.number+':'+r.status)];
verdict('S135', cls(a1.status) === cls(a2.status) && st[0] === st[1] && wo[0].length === wo[1].length ? 'same' : 'different', `portal quote accept by customer (name+terms+signature): old ${a1.status} new ${a2.status}; status old ${st[0]} new ${st[1]}; missing name old ${noName1.status} new ${noName2.status}; missing terms old ${noTerms1.status} new ${noTerms2.status}; work orders old ${wo[0]} new ${wo[1]}; invoices old +${af[2] - b[2]} new +${af[3] - b[3]}`);
const a3 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'afgewezen', version: ver[0] }), a4 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'afgewezen', version: ver[1] });
verdict('S135', cls(a3.status) === cls(a4.status) ? 'same' : 'different', `answer again on accepted quote: old ${brief(a3).slice(0, 80)} | new ${brief(a4).slice(0, 80)}`);
process.exit(0);
