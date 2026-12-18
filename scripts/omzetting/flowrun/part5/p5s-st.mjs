import { oldAs, newAs } from '../lib/login.mjs';
import { call, brief } from './p5s-lib.mjs';
import { close } from '../lib/db.mjs';
const [ow, nw, st] = process.argv.slice(2);
const o = await oldAs('beheerder'), n = await newAs('beheerder');
console.log(brief(await call(o, 'PUT', `/api/workorders/${ow}`, { status: st })).slice(0, 120), brief(await call(n, 'PUT', `/api/workorders/${nw}`, { status: st })).slice(0, 120));
await close();
