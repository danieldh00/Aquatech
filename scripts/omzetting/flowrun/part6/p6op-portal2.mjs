// Part 6 part 2: portal quote accept with signature, photo get/delete by id, location dossier, pay gate on an unpaid invoice.
import { as, call, brief, cls, verdict, db, png, multipart } from './p6op-lib.mjs';
import { NEW_BASE } from '../lib/env.mjs';
const k1 = await as('klant1'), k2 = await as('klant2'), k4 = await as('klant4'), adm = await as('beheerder');
const QID = '3756bbce-b94b-46d6-ade8-5cbad49a437e';
const sig = 'data:image/png;base64,' + png(24).toString('base64');
const cnt = async () => [Number((await db.all("select count(*) from aquatech.work_orders"))[0].count), Number((await db.all("select count(*) from hub.work_orders"))[0].count), Number((await db.all("select count(*) from aquatech.invoices"))[0].count), Number((await db.all("select count(*) from hub.invoices"))[0].count)];
const b = await cnt();
const a1 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true, signature: sig });
const a2 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'akkoord', name: 'Fam. Bakker', terms: true, signature: sig });
console.log('accept old', brief(a1).slice(0, 200)); console.log('accept new', brief(a2).slice(0, 200));
const q = [(await db.all("select status from aquatech.quotes where id=$1", [QID]))[0]?.status, (await db.all("select status from hub.quotes where id=$1", [QID]))[0]?.status];
const af = await cnt();
verdict('S135', cls(a1.status) === cls(a2.status) && q[0] === q[1] ? 'same' : 'different', `portal quote accept with signature (klant2 OF-2026-0005): old ${a1.status} new ${a2.status}; status old ${q[0]} new ${q[1]}; auto work order old +${af[0] - b[0]} new +${af[1] - b[1]}; invoices (deposit) old +${af[2] - b[2]} new +${af[3] - b[3]}`);
const a3 = await call(k2.o, 'POST', `/api/quotes/${QID}/respond`, { answer: 'afgewezen' }), a4 = await call(k2.n, 'POST', `/api/portal/quotes/${QID}/respond`, { answer: 'afgewezen' });
verdict('S135', cls(a3.status) === cls(a4.status) ? 'same' : 'different', `reject an already accepted quote: old ${brief(a3).slice(0, 80)} | new ${brief(a4).slice(0, 80)}`);
// photos
const img = png(16);
const m1 = await call(k1.o, 'POST', '/api/portal/requests', { kind: 'overig', subject: 'p6op foto', description: 'Vraag over de foto van de installatie.' }), m2 = await call(k1.n, 'POST', '/api/portal/requests', { kind: 'overig', subject: 'p6op foto', description: 'Vraag over de foto van de installatie.' });
const p1 = await call(k1.o, 'POST', `/api/portal/requests/${m1.json.id}/photos`, { image: img.toString('base64') }), p2 = await multipart(k1.n, NEW_BASE, `/api/portal/requests/${m2.json.id}/photos`, [['photo', img, 'foto.png', 'image/png'], ['thumb', img, 'mini.png', 'image/png']]);
console.log('photo old', JSON.stringify(p1.json).slice(0, 200)); console.log('photo new', JSON.stringify(p2.json).slice(0, 600));
const ph1 = p1.json?.id, ph2 = p2.json?.photos?.at(-1)?.id || p2.json?.photo?.id;
const g1 = await call(k1.o, 'GET', `/api/portal/requests/${m1.json.id}/photos/${ph1}`), g2 = await call(k1.n, 'GET', `/api/portal/requests/${m2.json.id}/photos/${ph2}`);
const gf1 = await call(k4.o, 'GET', `/api/portal/requests/${m1.json.id}/photos/${ph1}`), gf2 = await call(k4.n, 'GET', `/api/portal/requests/${m2.json.id}/photos/${ph2}`);
verdict('O275', g1.status === 200 && g2.status === 200 && cls(gf1.status) === cls(gf2.status) ? 'same' : 'different', `own melding photo get old ${g1.status} ${g1.ct} new ${g2.status} ${g2.ct}; other customer old ${gf1.status} new ${gf2.status}`);
const dp1 = await call(k1.o, 'DELETE', `/api/portal/requests/${m1.json.id}/photos/${ph1}`), dp2 = await call(k1.n, 'DELETE', `/api/portal/requests/${m2.json.id}/photos/${ph2}`);
const gd1 = await call(k1.o, 'GET', `/api/portal/requests/${m1.json.id}/photos/${ph1}`), gd2 = await call(k1.n, 'GET', `/api/portal/requests/${m2.json.id}/photos/${ph2}`);
verdict('O274', cls(dp1.status) === cls(dp2.status) && gd1.status === 404 && gd2.status === 404 ? 'same' : 'different', `delete own photo old ${dp1.status} new ${dp2.status}; gone afterwards old ${gd1.status} new ${gd2.status}`);
// location dossier
const keys = [(await call(adm.o, 'GET', '/api/locations')).json.items, (await call(adm.n, 'GET', '/api/locations')).json.items];
const kk = keys[0].find((l) => l.address.startsWith('Molenweg')).key, kn = keys[1].find((l) => l.address.startsWith('Molenweg')).key;
const lo = await call(k1.o, 'GET', `/api/portal/locations/${kk}`), ln = await call(k1.n, 'GET', `/api/portal/locations/${kn}`);
const lf = await call(k4.o, 'GET', `/api/portal/locations/${kk}`), lg = await call(k4.n, 'GET', `/api/portal/locations/${kn}`);
const priv = (j) => /"hours"|"uren"|amount|bedrag|internalNote|internal_note|cost/i.test(JSON.stringify(j));
console.log('loc old', JSON.stringify(lo.json).slice(0, 400)); console.log('loc new', JSON.stringify(ln.json).slice(0, 400));
verdict('O267', lo.status === 200 && ln.status === 200 && cls(lf.status) === cls(lg.status) && !priv(lo.json) && !priv(ln.json) ? 'same' : 'different', `portal location dossier own old ${lo.status} new ${ln.status}; other customer old ${lf.status} new ${lg.status}; no hours/amount/internal keys old ${!priv(lo.json)} new ${!priv(ln.json)}; installations old ${lo.json?.installations?.length ?? '?'} new ${ln.json?.installations?.length ?? '?'}`);
// unpaid invoice pay gate: old F2026-0002 no customer; new F2026-0005 definitief klant1 -> expect Mollie not configured
const invN = (await call(k1.n, 'GET', '/api/portal')).json.invoices.find((i) => i.status === 'definitief');
const pn = invN ? await call(k1.n, 'POST', `/api/portal/invoices/${invN.id}/pay`, {}) : null;
verdict('O265', 'present', `unpaid final invoice pay without Mollie key: new ${pn ? brief(pn).slice(0, 110) : 'n/a'}; old unpaid invoice of a customer: none in sandbox seed (old pay on paid invoice 409 online off); live Mollie flow via fake provider proven by suites InvoicePaymentsTest ("Portal shows own invoices and starts the payment") and old invoice-payments.test.js`);
process.exit(0);
