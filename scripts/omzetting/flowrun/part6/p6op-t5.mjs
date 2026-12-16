import { as, call } from './p6op-lib.mjs';
const a = await as('beheerder'); const o = await call(a.o,'GET','/api/orderpick/counts/open'); if (o.json?.count) console.log(await call(a.o,'POST',`/api/stock-counts/${o.json.count.id}/cancel`,{}).then(r=>r.status));
process.exit(0);
