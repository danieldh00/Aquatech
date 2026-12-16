import { as, call } from './p6op-lib.mjs';
const p = await as('picker');
const id='748f27ce-c24d-4bfe-81f6-8d2438778442';
const o=(await call(p.o,'GET','/api/orderpick/orders/'+id)).json.order, n=(await call(p.n,'GET','/api/orderpick/orders/'+id)).json.order;
console.log('OLD'); for (const l of o.lines.slice(0,50)) console.log(l.index,l.code,'|',l.location,'|',l.ordered,l.ready,l.backorder,JSON.stringify(l.scanCodes));
console.log('NEW'); for (const l of n.lines.slice(0,50)) console.log(l.code,'|',l.location,'|',l.ordered,l.ready,JSON.stringify(l.scan_codes));
process.exit(0);
