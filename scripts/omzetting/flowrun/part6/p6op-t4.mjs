import { as, call, brief } from './p6op-lib.mjs';
const p = await as('picker');
let r = await call(p.o,'GET','/api/orderpick/counts/open'); console.log(brief(r).slice(0,700));
r = await call(p.n,'GET','/api/stock-counts/open'); console.log(brief(r).slice(0,300));
const a = await as('beheerder');
r = await call(a.o,'GET','/api/stock-counts'); console.log(brief(r).slice(0,600));
process.exit(0);
