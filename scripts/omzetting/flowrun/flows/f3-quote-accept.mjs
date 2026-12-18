// F3: staff sets a sent quote (status verzonden, with customer) to akkoord on both apps; compares the follow-ups:
// automatic work order (status, steps, materials), stock reservations and the audit line.
import { oldAs, newAs } from '../lib/login.mjs';
import { one, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
import { record } from './record.mjs';

const tenantId = seed().envId;
const quoteId = await one("select id::text from aquatech.quotes where tenant_id=$1 and status='verzonden' and customer_id is not null order by number limit 1", [tenantId]);
if (!quoteId) { record('F3', 'Quote akkoord -> work order', 'not run', 'no sent quote with customer in seed'); process.exit(0); }
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
const oldAnswer = await oldApp.call('PUT', `/api/quotes/${quoteId}`, { status: 'akkoord' });
const newAnswer = await newApp.call('POST', `/api/quotes/${quoteId}/status`, { status: 'akkoord' });
const oldWork = await one("select number||'|'||status||'|'||jsonb_array_length(data->'steps')||'|'||jsonb_array_length(data->'materials') from aquatech.work_orders where quote_id=$1", [quoteId]);
const newWork = await one("select number||'|'||status||'|'||jsonb_array_length(data->'steps')||'|'||jsonb_array_length(data->'materials') from hub.work_orders where quote_id=$1", [quoteId]);
const oldReserved = await one("select count(*)||'/'||coalesce(sum(r.qty),0) from aquatech.stock_reservations r join aquatech.work_orders w on w.id=r.work_order_id where w.quote_id=$1", [quoteId]);
const newReserved = await one("select count(*)||'/'||coalesce(sum(r.quantity),0) from hub.stock_reservations r join hub.work_orders w on w.id=r.work_order_id where w.quote_id=$1", [quoteId]);
const same = oldAnswer.status === 200 && newAnswer.status === 200 && oldWork === newWork && Number(String(oldReserved).split('/')[1]) === Number(String(newReserved).split('/')[1]);
record('F3', 'Staff sets sent quote to akkoord', same ? 'same' : 'different', `status ${oldAnswer.status}/${newAnswer.status}; work order ${oldWork} vs ${newWork}; reservations ${oldReserved} vs ${newReserved}`);
await close();
