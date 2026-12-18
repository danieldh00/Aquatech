// F6: server-side PDFs that exist in both apps (purchase order, stock count statement and blind form) compared on text tokens,
// plus a smoke run of every Excel export of the new app (status 200 and rows in the workbook).
import fs from 'fs';
import { oldAs, newAs } from '../lib/login.mjs';
import { compare, textOf } from '../lib/compare.mjs';
import { one, close } from '../lib/db.mjs';
import { seed, WORK } from '../lib/env.mjs';
import { record } from './record.mjs';

const tenantId = seed().envId;
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
const order = await one('select id::text from aquatech.purchase_orders where tenant_id=$1 order by number limit 1', [tenantId]);
// The count closed by F5 in each app (numbers can differ: the takeover does not bring old counts, TAK-0098).
const oldCount = await one("select id::text from aquatech.stock_counts where tenant_id=$1 and status='afgesloten' order by created_at desc limit 1", [tenantId]);
const newCount = await one("select id::text from hub.stock_counts where status='afgesloten' order by created_at desc limit 1");
const pairs = [
  ['Purchase order PDF', `/api/purchase-orders/${order}/pdf`, `/api/purchasing/orders/${order}/pdf`],
  ['Stock count statement PDF', `/api/stock-counts/${oldCount}/telstaat.pdf`, `/api/stock-counts/${newCount}/statement.pdf`],
  ['Blind count form PDF', `/api/stock-counts/${oldCount}/telformulier.pdf`, `/api/stock-counts/${newCount}/form.pdf`],
];
for (const [label, oldPath, newPath] of pairs) {
  const result = compare(await oldApp.call('GET', oldPath), await newApp.call('GET', newPath));
  record('F6', label, result.result, `${result.oldStatus}/${result.newStatus} ${result.note} missing: ${result.missingSample}`);
}
const exportsList = JSON.parse(fs.readFileSync(new URL('../exports.json', import.meta.url)));
const workOrder = await one("select id::text from hub.work_orders order by number limit 1");
for (const path of exportsList) {
  const filled = path.replace('{order}', order).replace('{count}', newCount).replace('{workOrder}', workOrder);
  const answer = await newApp.call('GET', filled);
  const rows = answer.status === 200 ? textOf(answer).split('\n').filter(Boolean).length : 0;
  record('F6', `Excel ${path}`, answer.status === 200 && rows > 1 ? 'present' : 'different', `${answer.status}, ${rows} lines`);
}
fs.writeFileSync(`${WORK}/.f6-done`, new Date().toISOString());
await close();
