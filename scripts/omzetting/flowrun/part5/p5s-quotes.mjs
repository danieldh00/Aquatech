// Part 5 sales: quote CRUD, status, share/public respond, copy, delete, rights, refusals on both apps.
import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oldK = await oldAs('klant1').catch(() => null), newK = await newAs('klant1').catch(() => null);
const oldI = await oldAs('installateur'), newI = await newAs('installateur');

const oldBody = { status: 'concept', data: { title: 'P5 test', reference: 'REF1', customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test', phone: '0612345678' }, intro: 'Hallo', terms: 'Voorwaarden',
  internalNote: 'intern', discountType: 'pct', discountPct: 10, paymentDays: 14, language: 'nl', layout: 'specificatie',
  deposit: { on: true, type: 'pct', pct: 30 },
  lines: [{ section: 'materiaal', description: 'Pijp 20mm', qty: 2.5, unit: 'm', price: 10.5, vat: 21 }, { section: 'arbeid', description: 'Montage', qty: 3, unit: 'uur', price: 55, vat: 21 }, { section: 'overig', description: 'Optie', qty: 1, unit: 'st', price: 100, vat: 9, optional: true, selected: false }] } };
const newBody = { title: 'P5 test', reference: 'REF1', customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test', phone: '0612345678' }, intro: 'Hallo', terms: 'Voorwaarden',
  internal_note: 'intern', discount_type: 'pct', discount_bp: 1000, payment_days: 14, language: 'nl', layout: 'specificatie',
  deposit: { on: true, type: 'pct', bp: 3000 },
  lines: [{ section: 'materiaal', description: 'Pijp 20mm', quantity: '2.5', unit: 'm', unit_price_cents: 1050, vat_rate: 21 }, { section: 'arbeid', description: 'Montage', quantity: '3', unit: 'uur', unit_price_cents: 5500, vat_rate: 21 }, { section: 'overig', description: 'Optie', quantity: '1', unit: 'st', unit_price_cents: 10000, vat_rate: 9, optional: true, selected: false }] };

const oc = await o.call('POST', '/api/quotes', oldBody), nc = await n.call('POST', '/api/quotes', newBody);
console.log('create', brief(oc), '\n', brief(nc));
const oid = oc.json?.id, nid = nc.json?.id ?? nc.json?.data?.id;
verdict('O336', oc.status === 201 && nc.status === 201 ? 'same' : 'different', `create valid quote ${oc.status}/${nc.status} ${nc.status>=300?brief(nc):''}`);
if (!oid || !nid) { await close(); process.exit(1); }
// stored state
const oq = await all("select number,status,customer_id,data from aquatech.quotes where id=$1", [oid]);
const nq = await all("select * from hub.quotes where id=$1", [nid]);
console.log(JSON.stringify(oq[0]).slice(0, 700)); console.log(JSON.stringify(nq[0]).slice(0, 1200));
const ogt = await o.call('GET', `/api/quotes/${oid}`), ngt = await n.call('GET', `/api/quotes/${nid}`);
console.log('GET old', JSON.stringify(ogt.json).slice(0, 900)); console.log('GET new', JSON.stringify(ngt.json).slice(0, 1500));
await close();
