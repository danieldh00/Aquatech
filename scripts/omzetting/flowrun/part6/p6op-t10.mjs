import { as, call, brief } from './p6op-lib.mjs';
const k2 = await as('klant2'); const QID='3756bbce-b94b-46d6-ade8-5cbad49a437e';
let o=await call(k2.o,'GET','/api/portal'); console.log(JSON.stringify(o.json.quotes[0]).slice(0,500));
o=await call(k2.o,'GET','/api/quotes/'+QID); console.log(Object.keys(o.json), o.json.version||o.json.contentHash);
let n=await call(k2.n,'GET','/api/portal/quotes/'+QID); console.log(Object.keys(n.json), n.json.version);
process.exit(0);
