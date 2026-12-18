import { as, call, snip, close } from './p6ar-lib.mjs';
const { o, n } = await as('beheerder');
for (const [m,p] of [['GET','/api/me']]) console.log(snip(await call(n,m,p)).slice(0,150));
console.log(snip(await call(o,'GET','/api/stock/items?limit=1')).slice(0,200));
console.log(snip(await call(n,'GET','/api/articles?per_page=1')).slice(0,400));
await close();
