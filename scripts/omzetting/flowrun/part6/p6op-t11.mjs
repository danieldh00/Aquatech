import { as, call, brief } from './p6op-lib.mjs';
import { db } from './p6op-lib.mjs';
const adm = await as('beheerder');
const rid=(await db.all("select id from aquatech.web_returns where number='RET-P6OP-1'"))[0].id, nid=(await db.all("select id from hub.web_returns where number='RET-P6OP-1'"))[0].id;
const o=await call(adm.o,'GET','/api/admin/web-returns/'+rid); console.log(JSON.stringify(o.json).slice(-700));
const n=await call(adm.n,'GET','/api/webshop/returns/'+nid); console.log(JSON.stringify(n.json).slice(-700));
process.exit(0);
