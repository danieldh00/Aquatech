// Part 6 webshop: paid guest order -> ship -> customer return request in the shop -> admin decision -> complete (restock) -> credit -> refund.
import fs from 'fs';
import { newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { wait, mollieState, mollieSet, oldMain, new8010, newMails, oldMails, subjectOf, field } from './p6web-lib.mjs';
import { dbs, stockOf, orderOf, placeGuest, startPayment, hook } from './p6web-flow.mjs';
const out = { old: {}, new: {} };
const stamp = Date.now();
const code = 'DRIP-16';
const admin = { old: await oldMain(), new: await new8010() };
const base = await newAs('picker');
const picker = client('http://127.0.0.1:8010', { origin: 'http://localhost:5173', referer: 'http://localhost:5173/' });
for (const [key, value] of base.jar) picker.jar.set(key, value);
for (const side of (process.argv[2] || 'old,new').split(',')) {
  const log = out[side];
  const email = `p6web-ret-${side}${stamp}@voorbeeld.test`;
  const s0 = await stockOf(side, code); log.stock0 = s0;
  const g = await placeGuest(side, { code, qty: 2, email });
  log.placed = g.placed.status;
  if (!g.orderId) { log.err = g.placed.html.slice(0, 200); continue; }
  await startPayment(g.shop, g.orderId);
  const pay = (await mollieState()).payments.at(-1);
  await mollieSet(pay.id, 'paid'); await hook(side, g.orderId, pay.id); await wait(1500);
  log.paid = await orderOf(side, g.orderId);
  // ship everything
  if (side === 'old') {
    const sh = await admin.old.call('POST', `/api/admin/web-orders/${g.orderId}/ship`, {}); log.ship = [sh.status, sh.status >= 300 ? sh.buf.toString().slice(0, 200) : ''];
  } else {
    const view = await picker.call('GET', `/api/orderpick/orders/${g.orderId}`);
    const order = view.json?.order || {};
    const lines = (order.lines || []).map((line) => ({ line_id: line.id, qty: Math.round(Number(line.ready)) }));
    const sh = await picker.call('POST', `/api/orderpick/orders/${g.orderId}/pick`, { lines, shipment_count: order.shipment_count ?? 0 }); log.ship = [sh.status, sh.status >= 300 ? sh.buf.toString().slice(0, 200) : ''];
  }
  await wait(1000);
  log.shipped = await orderOf(side, g.orderId); log.stockShipped = await stockOf(side, code);
  // return form
  const page = await g.shop.page(`/bestelling/${g.orderId}/`);
  const form = page.html.match(/<form[^>]*action="[^"]*retour[^"]*"[\s\S]*?<\/form>/)?.[0] || '';
  log.returnForm = Boolean(form);
  const fields = Object.fromEntries([...form.matchAll(/<input[^>]*name="([^"]+)"[^>]*>/g)].map((m) => [m[1], m[0].match(/value="([^"]*)"/)?.[1] || '']));
  for (const name of Object.keys(fields)) if (name.startsWith('qty:')) fields[name] = '1';
  const reason = form.match(/<select[^>]*name="([^"]+)"/)?.[1]; if (reason) fields[reason] = form.match(/<option value="([^"]+)"/)?.[1] || '';
  fields.note = 'p6web retour';
  await wait(3500);
  const rq = await g.shop.submit(`/bestelling/${g.orderId}/retour/`, fields); log.request = [rq.status, rq.location];
  const ret = side === 'old'
    ? (await dbs.old.all("select id, status, data from aquatech.web_returns where order_id=$1", [g.orderId]).catch(() => []))[0]
    : (await dbs.new.all('select id, status from hub.web_returns where web_order_id=$1', [g.orderId]))[0];
  log.return = ret ? { id: ret.id, status: ret.status } : null;
  if (!ret) { log.dbg = (await dbs.old.all("select table_name from information_schema.tables where table_schema='aquatech' and table_name like '%return%'").catch(() => [])).map((r) => r.table_name); continue; }
  const prefix = side === 'old' ? '/api/admin/web-returns' : '/api/webshop/returns';
  const dec = await admin[side].call('POST', `${prefix}/${ret.id}/decision`, { approve: true, note: 'p6web' }); log.decide = [dec.status, dec.status >= 300 ? dec.buf.toString().slice(0, 200) : ''];
  const cm = await admin[side].call('POST', `${prefix}/${ret.id}/complete`, (side === 'new' && process.argv[3] === 'refund') ? { restock: true, refund_cents: 4046 } : { restock: true }); log.complete = [cm.status, cm.status >= 300 ? cm.buf.toString().slice(0, 200) : ''];
  await wait(1500);
  log.stockAfter = await stockOf(side, code);
  const det = await admin[side].call('GET', `${prefix}/${ret.id}`); log.detail = JSON.stringify(det.json).slice(0, 600);
  // credit + refund
  if (side === 'old') {
    const cr = await admin.old.call('POST', `${prefix}/${ret.id}/credit`, {}); log.credit = [cr.status, cr.status >= 300 ? cr.buf.toString().slice(0, 160) : ''];
    const rf = await admin.old.call('POST', `/api/admin/web-orders/${g.orderId}/refund`, { returnId: ret.id }); log.refund = [rf.status, rf.status >= 300 ? rf.buf.toString().slice(0, 200) : ''];
    log.creditInv = await dbs.old.one("select count(*) from aquatech.invoices where (data->>'creditOf') is not null and data->>'shopOrderId' like '%'||$1", [g.orderId]).catch(() => null);
  } else {
    const rf = await admin.new.call('GET', `/api/webshop/orders/${g.orderId}/refunds`); log.refundsList = JSON.stringify(rf.json).slice(0, 400);
    log.creditInv = await dbs.new.one('select count(*) from hub.invoices where web_order_id=$1 and total_cents<0', [g.orderId]).catch((e) => e.message);
  }
  await wait(1000);
  log.mollie = (await mollieState()).payments.filter((p) => p.id === pay.id).map((p) => ({ amount: p.amount.value, refunded: p.amountRefunded?.value, n: (p.refunds || []).length }));
  log.mails = side === 'old' ? oldMails(email).map(subjectOf) : newMails(email).map(subjectOf);
  log.ret2 = side === 'old' ? (await dbs.old.all('select status from aquatech.web_returns where id=$1', [ret.id]))[0] : (await dbs.new.all('select status from hub.web_returns where id=$1', [ret.id]))[0];
}
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/return-result.json', JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
