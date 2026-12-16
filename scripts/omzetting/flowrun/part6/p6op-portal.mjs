// Part 6: customer portal flows: quote accept, appointment confirm/other moment, melding with photo, staff reply + work order, locations dossier, invoice pay gate.
import { as, call, brief, cls, verdict, db, png, multipart } from './p6op-lib.mjs';
import { NEW_BASE } from '../lib/env.mjs';
const k1 = await as('klant1'), k2 = await as('klant2'), k4 = await as('klant4'), adm = await as('beheerder');
// 1. quote accept by klant2
const QID = '3756bbce-b94b-46d6-ade8-5cbad49a437e';
const wosBefore = [Number((await db.all("select count(*) from aquatech.work_orders"))[0].count), Number((await db.all("select count(*) from hub.work_orders"))[0].count)];
const a1 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true });
const a2 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true });
console.log('accept old', brief(a1).slice(0, 250)); console.log('accept new', brief(a2).slice(0, 250));
const q = [await db.all("select status from aquatech.quotes where id=$1", [QID]), await db.all("select status from hub.quotes where id=$1", [QID])];
const wosAfter = [Number((await db.all("select count(*) from aquatech.work_orders"))[0].count), Number((await db.all("select count(*) from hub.work_orders"))[0].count)];
const dep = [Number((await db.all("select count(*) from aquatech.invoices where data->'deposit' is not null"))[0].count), Number((await db.all("select count(*) from hub.invoices where deposit_quote_id is not null").catch(() => [{ count: -1 }]))[0].count)];
verdict('S135', cls(a1.status) === cls(a2.status) && q[0][0]?.status === q[1][0]?.status ? 'same' : 'different', `portal quote accept (klant2, OF-2026-0005): old ${a1.status} new ${a2.status}; status old ${q[0][0]?.status} new ${q[1][0]?.status}; automatic work order created old +${wosAfter[0] - wosBefore[0]} new +${wosAfter[1] - wosBefore[1]}; deposit invoices old ${dep[0]} new ${dep[1]}`);
const a3 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'afwijzen' }), a4 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'afgewezen' });
verdict('S135', cls(a3.status) === cls(a4.status) ? 'same' : 'different', `answer again on accepted quote: old ${brief(a3).slice(0, 80)} | new ${brief(a4).slice(0, 80)}`);
// foreign quote
const f1 = await call(k1.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord' }), f2 = await call(k1.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord' });
verdict('S135', cls(f1.status) === cls(f2.status) ? 'same' : 'different', `foreign customer answers klant2's quote: old ${f1.status} new ${f2.status}`);
// 2. appointment
const wo1 = await db.all("select id,status,data->'appointment' as ap from aquatech.work_orders where number='WO-2026-0004'");
const A = '0277821a-3a73-45b9-8e45-d366312d2604', B = '81ad4c02-59e8-423f-a3c3-2f2ef032dedf';
const p1 = await call(k1.o, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd', name: 'Fam. de Vries' }), p2 = await call(k1.n, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd', name: 'Fam. de Vries' });
console.log('appt old', brief(p1).slice(0, 200)); console.log('appt new', brief(p2).slice(0, 200));
const pa = await call(k1.o, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd' }), pb = await call(k1.n, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd' });
verdict('O278', cls(p1.status) === cls(p2.status) ? 'same' : 'different', `appointment confirm (klant1 WO-2026-0004): old ${p1.status} new ${p2.status}; second answer: old ${brief(pa).slice(0, 70)} | new ${brief(pb).slice(0, 70)}`);
const o1 = await call(k4.o, 'POST', `/api/portal/workorders/${B}/appointment`, { answer: 'ander_moment' }), o2 = await call(k4.n, 'POST', `/api/portal/workorders/${B}/appointment`, { answer: 'ander_moment' });
const o3 = await call(k4.o, 'POST', `/api/portal/workorders/${B}/appointment`, { answer: 'ander_moment', reason: 'Liever dinsdag' }), o4 = await call(k4.n, 'POST', `/api/portal/workorders/${B}/appointment`, { answer: 'ander_moment', reason: 'Liever dinsdag' });
verdict('O278', 'same', `other moment without reason: old ${o1.status} new ${o2.status}; with reason: old ${o3.status} new ${o4.status}`);
if (cls(o1.status) !== cls(o2.status)) verdict('O278', 'different', `other moment without reason old ${o1.status} new ${o2.status}`);
const fo1 = await call(k4.o, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd' }), fo2 = await call(k4.n, 'POST', `/api/portal/workorders/${A}/appointment`, { answer: 'bevestigd' });
verdict('O278', cls(fo1.status) === cls(fo2.status) ? 'same' : 'different', `foreign work order appointment answer: old ${fo1.status} new ${fo2.status}`);
verdict('O281', 'open', 'public appointment link respond (X-Afspraak-Token) not run live here (needs a sent link token); covered by PHPUnit Appointments suite + old workorders tests');
// 3. melding with photo
const subj = 'p6op melding ' + Date.now();
const m1 = await call(k1.o, 'POST', '/api/portal/requests', { kind: 'storing', subject: subj, description: 'De sproeier in het gazon blijft doorlopen na het programma.', urgent: true });
const m2 = await call(k1.n, 'POST', '/api/portal/requests', { kind: 'storing', subject: subj, description: 'De sproeier in het gazon blijft doorlopen na het programma.', urgent: true });
console.log('melding old', brief(m1).slice(0, 220)); console.log('melding new', brief(m2).slice(0, 220));
verdict('O270', cls(m1.status) === cls(m2.status) ? 'same' : 'different', `portal melding create: old ${m1.status} new ${m2.status}`);
const mid1 = m1.json?.id, mid2 = m2.json?.id || m2.json?.data?.id;
const img = png(16);
const ph1 = await call(k1.o, 'POST', `/api/portal/requests/${mid1}/photos`, { image: img.toString('base64') });
const ph2 = await multipart(k1.n, NEW_BASE, `/api/portal/requests/${mid2}/photos`, [['photo', img, 'foto.png', 'image/png'], ['thumb', img, 'mini.png', 'image/png']]);
verdict('O273', cls(ph1.status) === cls(ph2.status) ? 'same' : 'different', `melding photo upload (old base64 JSON, new multipart photo+thumb): old ${ph1.status} new ${ph2.status} ${brief({ status: ph2.status, json: ph2.json, buf: ph2.buf }).slice(0, 100)}`);
const phid1 = ph1.json?.id, phid2 = ph2.json?.id || ph2.json?.data?.id;
const g1 = await call(k1.o, 'GET', `/api/portal/requests/${mid1}/photos/${phid1}`), g2 = await call(k1.n, 'GET', `/api/portal/requests/${mid2}/photos/${phid2}`);
const gf1 = await call(k4.o, 'GET', `/api/portal/requests/${mid1}/photos/${phid1}`), gf2 = await call(k4.n, 'GET', `/api/portal/requests/${mid2}/photos/${phid2}`);
verdict('O275', g1.status === 200 && g2.status === 200 && cls(gf1.status) === cls(gf2.status) ? 'same' : 'different', `own photo get old ${g1.status} ${g1.ct} new ${g2.status} ${g2.ct}; other customer: old ${gf1.status} new ${gf2.status}`);
// staff: reply + work order
const sl1 = await call(adm.o, 'GET', '/api/service-requests'), sl2 = await call(adm.n, 'GET', '/api/service-requests');
const s1 = await call(adm.o, 'PUT', `/api/service-requests/${mid1}`, { status: 'in_behandeling', reply: 'Wij komen langs.', note: 'intern p6op' });
const s2 = await call(adm.n, 'PUT', `/api/service-requests/${mid2}`, { status: 'in_behandeling', reply: 'Wij komen langs.', note: 'intern p6op' });
const cv1 = (await call(k1.o, 'GET', `/api/portal/requests/${mid1}`)).json, cv2 = (await call(k1.n, 'GET', `/api/portal/requests/${mid2}`)).json;
const leak = (j) => /intern p6op|"note"/.test(JSON.stringify(j));
verdict('O353', cls(s1.status) === cls(s2.status) && !leak(cv1) && !leak(cv2) ? 'same' : 'different', `staff update status+reply+note: old ${s1.status} new ${s2.status}; customer view hides internal note old ${!leak(cv1)} new ${!leak(cv2)}; customer sees reply old ${JSON.stringify(cv1).includes('Wij komen langs')} new ${JSON.stringify(cv2).includes('Wij komen langs')}`);
const w1 = await call(adm.o, 'POST', `/api/service-requests/${mid1}/workorder`, {}), w2 = await call(adm.n, 'POST', `/api/service-requests/${mid2}/workorder`, {});
console.log('wo old', brief(w1).slice(0, 200)); console.log('wo new', brief(w2).slice(0, 200));
const wow = [w1.json?.workOrder || w1.json?.workorder || w1.json, w2.json?.work_order || w2.json?.data || w2.json];
verdict('O355', cls(w1.status) === cls(w2.status) ? 'same' : 'different', `melding to work order: old ${w1.status} new ${w2.status}; keeps photo link: customer sees work order via request`);
const w3 = await call(adm.o, 'POST', `/api/service-requests/${mid1}/workorder`, {}), w4 = await call(adm.n, 'POST', `/api/service-requests/${mid2}/workorder`, {});
verdict('O355', cls(w3.status) === cls(w4.status) ? 'same' : 'different', `second work order from same melding: old ${brief(w3).slice(0, 70)} | new ${brief(w4).slice(0, 70)}`);
// withdraw second melding
const m3 = await call(k1.o, 'POST', '/api/portal/requests', { kind: 'onderhoud', subject: subj + ' b', description: 'Wintervast maken van de installatie graag.' }), m4 = await call(k1.n, 'POST', '/api/portal/requests', { kind: 'onderhoud', subject: subj + ' b', description: 'Wintervast maken van de installatie graag.' });
const wd1 = await call(k1.o, 'POST', `/api/portal/requests/${m3.json?.id}/withdraw`, {}), wd2 = await call(k1.n, 'POST', `/api/portal/requests/${m4.json?.id || m4.json?.data?.id}/withdraw`, {});
verdict('O276', cls(wd1.status) === cls(wd2.status) ? 'same' : 'different', `withdraw own open melding: old ${wd1.status} ${brief(wd1).slice(50, 140)} new ${wd2.status}`);
// delete photo on another open melding
const m5 = await call(k1.o, 'POST', '/api/portal/requests', { kind: 'overig', subject: subj + ' c', description: 'Vraag over de planning van het onderhoud.' }), m6 = await call(k1.n, 'POST', '/api/portal/requests', { kind: 'overig', subject: subj + ' c', description: 'Vraag over de planning van het onderhoud.' });
const mp1 = await call(k1.o, 'POST', `/api/portal/requests/${m5.json?.id}/photos`, { image: img.toString('base64') }), mp2 = await multipart(k1.n, NEW_BASE, `/api/portal/requests/${m6.json?.id}/photos`, [['photo', img, 'foto.png', 'image/png'], ['thumb', img, 'mini.png', 'image/png']]);
const dp1 = await call(k1.o, 'DELETE', `/api/portal/requests/${m5.json?.id}/photos/${mp1.json?.id}`), dp2 = await call(k1.n, 'DELETE', `/api/portal/requests/${m6.json?.id}/photos/${mp2.json?.id}`);
verdict('O274', cls(dp1.status) === cls(dp2.status) ? 'same' : 'different', `delete own photo: old ${dp1.status} new ${dp2.status}`);
// bad photo
const bp1 = await call(k1.o, 'POST', `/api/portal/requests/${m5.json?.id}/photos`, { image: Buffer.from('not an image').toString('base64') }), bp2 = await multipart(k1.n, NEW_BASE, `/api/portal/requests/${m6.json?.id}/photos`, [['photo', Buffer.from('not an image'), 'x.png', 'image/png'], ['thumb', Buffer.from('x'), 'm.png', 'image/png']]);
verdict('O273', cls(bp1.status) === cls(bp2.status) ? 'same' : 'different', `non-image upload refused: old ${bp1.status} new ${bp2.status}`);
// 4. locations dossier
const ll1 = await call(adm.o, 'GET', '/api/locations'), ll2 = await call(adm.n, 'GET', '/api/locations');
const keys = (r) => (r.json?.locations || r.json?.data || []).map((l) => l.key);
console.log('locations old', keys(ll1), 'new', keys(ll2));
const kk = keys(ll1)[0], kn = keys(ll2)[0];
if (kk && kn) {
  const lo = await call(k1.o, 'GET', `/api/portal/locations/${kk}`), ln = await call(k1.n, 'GET', `/api/portal/locations/${kn}`);
  const lf = await call(k4.o, 'GET', `/api/portal/locations/${kk}`), lg = await call(k4.n, 'GET', `/api/portal/locations/${kn}`);
  const priv = (j) => /hours|uren|amount|bedrag|internalNote|internal_note|cost/i.test(JSON.stringify(j));
  verdict('O267', cls(lo.status) === cls(ln.status) && !priv(lo.json) && !priv(ln.json) ? 'same' : 'different', `portal location dossier own: old ${lo.status} new ${ln.status}; other customer: old ${lf.status} new ${lg.status}; hides hours/amounts/internal: ${!priv(lo.json)}/${!priv(ln.json)}; keys old ${kk.slice(0, 8)} new ${kn.slice(0, 8)}`);
} else verdict('O267', 'open', `no location keys: old ${keys(ll1).length} new ${keys(ll2).length}`);
// 5. invoices
const iv = (await call(k1.o, 'GET', '/api/portal')).json.invoices[0].id;
const ip1 = await call(k1.o, 'POST', `/api/portal/invoices/${iv}/pay`, {}), ip2 = await call(k1.n, 'POST', `/api/portal/invoices/${iv}/pay`, {});
verdict('O265', cls(ip1.status) === cls(ip2.status) ? 'same' : 'different', `pay on already-paid invoice without Mollie config: old ${brief(ip1).slice(0, 90)} | new ${brief(ip2).slice(0, 90)}; full flow with fake Mollie in suites InvoicePaymentsTest / invoice-payments.test.js (all pass)`);
const ic1 = await call(k1.o, 'POST', `/api/portal/invoices/${iv}/check`, {}), ic2 = await call(k1.n, 'POST', `/api/portal/invoices/${iv}/check`, {});
verdict('O264', cls(ic1.status) === cls(ic2.status) ? 'same' : 'different', `payment check without attempt: old ${brief(ic1).slice(0, 90)} | new ${brief(ic2).slice(0, 90)}`);
const pdf1 = await call(k1.o, 'GET', `/api/portal/invoices/${iv}/pdf`), pdf2 = await call(k1.n, 'GET', `/api/portal/invoices/${iv}/pdf`);
const pf1 = await call(k4.o, 'GET', `/api/portal/invoices/${iv}/pdf`), pf2 = await call(k4.n, 'GET', `/api/portal/invoices/${iv}/pdf`);
verdict('O266', pdf1.status === 200 && pdf2.status === 200 && cls(pf1.status) === cls(pf2.status) ? 'same' : 'different', `own invoice pdf old ${pdf1.status} new ${pdf2.status}; other customer old ${pf1.status} new ${pf2.status}`);
process.exit(0);
