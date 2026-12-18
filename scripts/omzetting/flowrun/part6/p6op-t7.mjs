import { as, call, brief } from './p6op-lib.mjs';
const k = await as('klant1'), k3 = await as('klant3');
let o=(await call(k.o,'GET','/api/portal')).json, n=(await call(k.n,'GET','/api/portal')).json;
console.log('old inv', JSON.stringify(o.invoices)); console.log('new inv', JSON.stringify(n.invoices)); 
console.log('old plans', JSON.stringify(o.plans.map(p=>[p.id,p.name||p.title,p.reviewStatus,p.status]))); console.log('new plans', JSON.stringify(n.plans));
n=(await call(k3.n,'GET','/api/portal')).json; console.log('k3 new inv', JSON.stringify(n.invoices));
process.exit(0);
