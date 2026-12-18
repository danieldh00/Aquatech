import { as, call, brief } from './p6op-lib.mjs';
const adm = await as('beheerder'); const k1 = await as('klant1');
console.log(brief(await call(adm.o,'GET','/api/locations')).slice(0,400)); console.log(brief(await call(adm.n,'GET','/api/locations')).slice(0,400));
const q = await call(k1.n,'GET','/api/portal/requests'); console.log(brief(q).slice(0,500));
const id = q.json?.data?.[0]?.id || q.json?.requests?.[0]?.id; if(id){ const d = await call(k1.n,'GET','/api/portal/requests/'+id); console.log(JSON.stringify(d.json).slice(0,700)); }
process.exit(0);
