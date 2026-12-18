// F5: interim stock count on the first warehouse location on both apps: count the first line +2 and the rest as expected,
// close with "open lines unchanged" and compare status, the booked count movements and stock on hand.
import { oldAs, newAs } from '../lib/login.mjs';
import { one, close } from '../lib/db.mjs';
import { seed } from '../lib/env.mjs';
import { record } from './record.mjs';

const { envId: tenantId, password } = seed();
const location = await one("select location from aquatech.stock_items where tenant_id=$1 and location<>'' and on_hand>0 order by location limit 1", [tenantId]);
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
// Only one count may run at a time: cancel what is open (the old seed has one; the takeover does not bring it, TAK-0098).
const oldOpen = await one("select id::text from aquatech.stock_counts where tenant_id=$1 and status not in ('afgesloten','geannuleerd')", [tenantId]);
if (oldOpen) await oldApp.call('POST', `/api/stock-counts/${oldOpen}/cancel`, {});
const newOpen = await one("select id::text from hub.stock_counts where status not in ('afgesloten','geannuleerd')");
if (newOpen) await newApp.call('POST', `/api/stock-counts/${newOpen}/cancel`, {});
const today = new Date().toISOString().slice(0, 10);
const oldStart = await oldApp.call('POST', '/api/stock-counts', { kind: 'tussentijds', referenceDate: today, locations: [location] });
const newStart = await newApp.call('POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: today, locations: [location] });
const oldId = oldStart.json?.count?.id, newId = newStart.json?.id ?? newStart.json?.data?.id;
const byCode = (left, right) => (left.code < right.code ? -1 : 1);
const oldLines = ((await oldApp.call('GET', `/api/stock-counts/${oldId}/lines`)).json?.lines ?? (await oldApp.call('GET', `/api/stock-counts/${oldId}/lines`)).json?.items ?? []).sort(byCode);
const newLines = ((await newApp.call('GET', `/api/stock-counts/${newId}/lines`)).json?.data ?? []).sort(byCode);
for (let i = 0; i < Math.min(oldLines.length, newLines.length); i++) {
  const quantity = Number(oldLines[i].expectedQty) + (i === 0 ? 2 : 0);
  await oldApp.call('POST', `/api/orderpick/counts/${oldId}/lines/${oldLines[i].id}/count`, { qty: quantity, clientId: `flowrun-old-${i}-${Date.now()}` });
  await newApp.call('POST', `/api/stock-counts/${newId}/lines/${newLines[i].id}/count`, { quantity, client_id: `flowrun-new-${i}-${Date.now()}` });
}
const oldClose = await oldApp.call('POST', `/api/stock-counts/${oldId}/close`, { password, open: 'ongewijzigd' });
const newClose = await newApp.call('POST', `/api/stock-counts/${newId}/close`, { password, open: 'ongewijzigd' });
const code = oldLines[0]?.code;
const oldState = await one("select round(on_hand,3)::text from aquatech.stock_items where tenant_id=$1 and code=$2", [tenantId, code]);
const newState = await one('select round(s.on_hand,3)::text from hub.articles i join hub.stock_levels s on s.article_id=i.id where i.code=$1', [code]);
const same = oldClose.status === 200 && newClose.status === 200 && oldLines.length === newLines.length && oldState === newState;
record('F5', `Interim stock count on ${location}, +2 on first line, close`, same ? 'same' : 'different', `lines ${oldLines.length}/${newLines.length}; close ${oldClose.status}/${newClose.status}; ${code} on hand ${oldState} vs ${newState}`);
await close();
