import { as, call, brief, db } from './p6op-lib.mjs';
const p = await as('picker');
let r = await call(p.o,'GET','/api/orderpick/orders'); console.log('old', brief(r));
r = await call(p.n,'GET','/api/orderpick/orders'); console.log('new', brief(r));
for (const t of ['web_orders','purchase_orders','stock_counts','work_orders','service_requests','web_returns','invoices','quotes']) {
  const a = await db.all(`select count(*) from aquatech.${t}`).catch(e=>[{count:'x'}]); const b = await db.all(`select count(*) from hub.${t}`).catch(e=>[{count:'x'}]); console.log(t, a[0].count, b[0].count);
}
process.exit(0);
