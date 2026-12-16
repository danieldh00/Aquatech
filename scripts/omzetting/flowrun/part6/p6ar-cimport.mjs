// O164: customer import from Excel (old {headers,rows}, new .xlsx), same cells.
import { as, call, snip, cls, verdict, one, all, close, tag, rawNew, xlsx } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
const H = ['Naam', 'E-mail', 'Telefoon', 'Adres', 'Bedrijfsnaam', 'KvK-nummer', 'Btw-nummer', 'Klantgroep', 'Betaaltermijn (dagen)', 'Documenttaal'];
const e1 = `p6imp1.${tag}@voorbeeld.test`, e2 = `p6imp2.${tag}@voorbeeld.test`;
const rows = [['P6 Import Een', e1, '0611111111', '', '', '', '', 'particulier', 21, 'nl'], ['P6 Import Twee', e2, '0622222222', '', '', '', '', 'particulier', '', 'en'], ['', 'geen-naam@voorbeeld.test', '', '', '', '', '', '', '', '']];
const send = async (rr, oldx = {}, newx = {}) => {
  const a = await call(o, 'POST', '/api/customers/import', { headers: H, rows: rr, ...oldx });
  const fd = new FormData(); fd.append('file', new Blob([await xlsx([H, ...rr])]), 'k.xlsx'); for (const [k, v] of Object.entries(newx)) fd.append(k, v);
  return [a, await rawNew(n, 'POST', '/api/customers/import', fd)];
};
const st = async () => ({ o: await all("select email,display_name,payment_days,document_language from aquatech.users where email=any($1) order by email", [[e1, e2]]), n: await all("select email,name display_name,payment_days,document_language from hub.users where email=any($1) order by email", [[e1, e2]]).catch(async () => all("select email,name display_name,payment_days,document_language from hub.customers where email=any($1) order by email", [[e1, e2]])) });
let [a, b] = await send(rows);
console.log('preview', a.status, snip(a).slice(0, 220), '\n', b.status, snip(b).slice(0, 220));
[a, b] = await send(rows, { apply: true }, { apply: '1' });
console.log('apply no skip', a.status, snip(a).slice(0, 150), b.status, snip(b).slice(0, 150));
[a, b] = await send(rows, { apply: true, skipErrors: true }, { apply: '1', skip_errors: '1' });
const s = await st(); console.log('apply skip', a.status, snip(a).slice(0, 150), b.status, snip(b).slice(0, 150), JSON.stringify(s));
const same = JSON.stringify(s.o.map((x) => [x.email, x.display_name, x.payment_days ?? null, x.document_language])) === JSON.stringify(s.n.map((x) => [x.email, x.display_name, x.payment_days ?? null, x.document_language]));
verdict('O164', a.status === 200 && b.status === 200 && same ? 'same' : 'different', `customers Excel import (2 good + 1 no-name line, skip errors): old ${a.status} ${snip(a).slice(0, 70)} new ${b.status} ${snip(b).slice(0, 70)}; stored old ${JSON.stringify(s.o.map((x) => [x.display_name, x.payment_days, x.document_language]))} new ${JSON.stringify(s.n.map((x) => [x.display_name, x.payment_days, x.document_language]))}`);
[a, b] = await send(rows.slice(0, 2), { apply: true }, { apply: '1' });
verdict('O164', a.status === b.status || (a.status === 200 && b.status === 200) ? 'same' : 'different', `second import of same rows (update/unchanged): old ${a.status} ${snip(a).slice(0, 80)} new ${b.status} ${snip(b).slice(0, 80)}`);
const k = await as('klant1'); const kd = await call(k.o, 'POST', '/api/customers/import', { headers: H, rows }); const fk = new FormData(); fk.append('file', new Blob([await xlsx([H, ...rows])]), 'k.xlsx'); const kn = await rawNew(k.n, 'POST', '/api/customers/import', fk);
verdict('O164', cls(kd.status) === cls(kn.status) ? 'same' : 'different', `klant: old ${kd.status} new ${kn.status}`);
await close();
