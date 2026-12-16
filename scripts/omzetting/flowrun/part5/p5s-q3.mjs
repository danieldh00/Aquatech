import { oldAs, newAs } from '../lib/login.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oid='810353ab-c931-4860-843c-9305e65ebf3d', nid='01a27e83-fe14-7c7e-a85c-23394566f816';
for (const u of ['http://localhost:3300/app/', 'http://localhost:3300', 'https://aquatech.den-hollander.com/app/']) { const r = await call(o,'POST',`/api/quotes/${oid}/share`,{url:u}); console.log(u, brief(r)); if (r.status===200){console.log(JSON.stringify(r.json).slice(0,2000)); break;} }
const r = await call(n,'POST',`/api/quotes/${nid}/share`,{}); console.log(JSON.stringify(r.json).match(/"share[^}]*/g));
console.log(await all("select key from hub.settings where key ilike '%url%' or key ilike '%public%' limit 5").catch(e=>e.message));
await close();
