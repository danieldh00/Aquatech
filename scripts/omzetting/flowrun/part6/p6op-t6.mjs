import { as, call, brief } from './p6op-lib.mjs';
for (const role of ['klant1','klant2','klant3','klant4']) {
const k = await as(role);
const o = (await call(k.o,'GET','/api/portal')).json, n = (await call(k.n,'GET','/api/portal')).json;
const cnt = (j) => Object.fromEntries(Object.entries(j).filter(([,v]) => Array.isArray(v)).map(([k,v]) => [k, v.length]));
console.log(role,'old',JSON.stringify(cnt(o)),'new',JSON.stringify(cnt(n)));
console.log('  old wo', JSON.stringify((o.workOrders||[]).map(w=>[w.id,w.number,w.status,w.appointment?.state||w.scheduledDate])).slice(0,300));
console.log('  new wo', JSON.stringify((n.work_orders||[]).map(w=>[w.id,w.number,w.status,w.appointment?.state||w.scheduled_date])).slice(0,300));
console.log('  old q', JSON.stringify((o.quotes||[]).map(w=>[w.id,w.number,w.status])).slice(0,300));
console.log('  inv old', JSON.stringify((o.invoices||[]).map(w=>[w.id,w.number,w.status])).slice(0,200), 'new keys', Object.keys(n));
}
process.exit(0);
