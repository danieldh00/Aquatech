import { as, call, brief, db } from './p6op-lib.mjs';
const adm = await as('beheerder');
const oq = (await call(adm.o,'GET','/api/quotes')).json; const nq = (await call(adm.n,'GET','/api/quotes')).json;
console.log(Object.keys(oq), JSON.stringify((oq.quotes||oq.items||[])[0]).slice(0,300));
console.log(Object.keys(nq), JSON.stringify((nq.data||nq.items||[])[0]).slice(0,300));
const id = (await db.all("select id from aquatech.quotes where number='OF-2026-0004'"))[0].id;
const o = await call(adm.o,'GET','/api/quotes/'+id); console.log(Object.keys(o.json), JSON.stringify(o.json).slice(0,800));
const n = await call(adm.n,'GET','/api/quotes/'+id); console.log(Object.keys(n.json), JSON.stringify(n.json).slice(0,800));
process.exit(0);
