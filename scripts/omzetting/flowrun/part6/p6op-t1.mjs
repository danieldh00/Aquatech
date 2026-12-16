import { newAs, oldAs } from '../lib/login.mjs';
const n = await newAs('beheerder'); const o = await oldAs('beheerder');
let r = await n.call('GET','/api/me'); console.log(r.status, JSON.stringify(r.json).slice(0,300));
r = await o.call('GET','/api/me'); console.log(r.status, JSON.stringify(r.json).slice(0,200));
r = await n.call('GET','/api/admin/users'); console.log(r.status, r.buf.toString().slice(0,200));
