// S104: quote with reverse-charged VAT (btw verlegd): server must verify the number (VIES) and never trust the browser flag. VIES is unreachable in the sandbox.
import { as, call, snip, cls, verdict, one, all, close, tag } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const lines = (k) => k === 'o' ? [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 100, vat: 21 }] : [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 10000, vat_rate: 21 }];
const oc = await call(o, 'POST', '/api/quotes', { status: 'concept', data: { title: 'P6 verlegd', customer: { name: 'P6 BE bedrijf', email: 'be@voorbeeld.test', vatNumber: 'BE0123456749' }, vatShift: { on: true, number: 'BE0123456749', status: 'geldig', checkedAt: new Date().toISOString() }, lines: lines('o') } });
const nc = await call(n, 'POST', '/api/quotes', { title: 'P6 verlegd', customer: { name: 'P6 BE bedrijf', email: 'be@voorbeeld.test', vat_number: 'BE0123456749' }, vat_reverse_charge: true, lines: lines('n') });
console.log('create', oc.status, snip(oc).slice(0, 200), '|', nc.status, snip(nc).slice(0, 200));
const nid = nc.json?.id ?? nc.json?.data?.id;
const ot = await all("select data->'vatShift' vs from aquatech.quotes where id=$1", [oc.json.id]);
const nt = await all("select vat_reverse_charge, total_cents, vat_cents from hub.quotes where id=$1", [nid]).catch(async () => all("select * from hub.quotes where id=$1", [nid]));
console.log('old stored', JSON.stringify(ot), '\nnew stored', JSON.stringify(nt).slice(0, 400));
const og = await call(o, 'GET', `/api/quotes/${oc.json.id}`), ng = await call(n, 'GET', `/api/quotes/${nid}`);
console.log('old totals', JSON.stringify(og.json?.totals || og.json?.data?.totals || '').slice(0, 200), '\nnew totals', JSON.stringify(ng.json?.totals ?? ng.json?.data?.totals ?? ng.json).slice(0, 400));
await close();
