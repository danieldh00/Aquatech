// F1 (runs after F3): invoice from the work order that F3 created, on both apps -> finalize -> compare totals and the PDF text -> credit.
import { oldAs, newAs } from '../lib/login.mjs';
import { compare } from '../lib/compare.mjs';
import { one, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
import { record } from './record.mjs';

const tenantId = seed().envId;
const workOrderId = await one("select w.id::text from aquatech.work_orders w where w.tenant_id=$1 and not exists(select 1 from aquatech.invoices i where i.work_order_id=w.id) and exists(select 1 from hub.work_orders h where h.id=w.id) order by w.number desc limit 1", [tenantId]);
if (!workOrderId) { record('F1', 'Invoice from work order', 'not run', 'no work order without invoice in both apps (run F3 first)'); process.exit(0); }
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
const oldCreate = await oldApp.call('POST', '/api/invoices', { workOrderId });
const newCreate = await newApp.call('POST', `/api/workorders/${workOrderId}/invoice`, {});
const oldId = (oldCreate.json?.invoice ?? oldCreate.json)?.id, newId = newCreate.json?.invoice_id ?? (newCreate.json?.data ?? newCreate.json)?.id;
await oldApp.call('POST', `/api/invoices/${oldId}/finalize`, {});
await newApp.call('POST', `/api/invoices/${newId}/finalize`, {});
const oldTotal = await one('select round(total*100)::text from aquatech.invoices where id=$1', [oldId]);
const newTotal = await one('select total_cents::text from hub.invoices where id=$1', [newId]);
const pdf = compare(await oldApp.call('GET', `/api/invoices/${oldId}/pdf`), await newApp.call('GET', `/api/invoices/${newId}/pdf`));
const oldCredit = await oldApp.call('POST', `/api/invoices/${oldId}/credit`, {});
const newCredit = await newApp.call('POST', `/api/invoices/${newId}/credit`, {});
const same = oldTotal === newTotal && pdf.result === 'same' && oldCredit.status < 300 && newCredit.status < 300;
record('F1', 'Invoice from work order, finalize, PDF, credit', same ? 'same' : 'different', `create ${oldCreate.status}/${newCreate.status}; total cents ${oldTotal} vs ${newTotal}; PDF ${pdf.note} missing: ${pdf.missingSample}; credit ${oldCredit.status}/${newCredit.status}`);
await close();
