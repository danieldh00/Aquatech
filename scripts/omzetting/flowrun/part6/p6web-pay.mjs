// Part 6 webshop: guest checkout + online payment with the fake Mollie on both sides, same page flow (old shop on :3310,
// Node shop on the new API :3311). Scenarios: paid, failed, expired(+stock release), webhook for open payment, refund.
// Usage: node p6web-pay.mjs
import { wait, mollieState, mollieSet, newMails, oldMails, subjectOf } from './p6web-lib.mjs';

import { SIDES, dbs, stockOf, orderOf, placeGuest, startPayment, hook } from './p6web-flow.mjs';
const out = {};
for (const side of (process.argv[2] || 'old,new').split(',')) {
  const log = (out[side] = {});
  const stamp = Date.now();
  const code = 'DRIP-PIN';
  const before = await stockOf(side, code);
  log.stockBefore = before;
  // --- A: paid
  const mailStartOld = oldMails('').length;
  const a = await placeGuest(side, { code, qty: 2, email: `p6web-gast-a${stamp}@voorbeeld.test` });
  log.aPlaced = { status: a.placed.status, location: a.placed.location, orderId: a.orderId };
  if (!a.orderId) { log.aErr = a.placed.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 400); continue; }
  log.aOrder0 = await orderOf(side, a.orderId);
  log.aStock1 = await stockOf(side, code);
  const start = await startPayment(a.shop, a.orderId); log.aStart = start;
  const state = await mollieState();
  const payment = state.payments.at(-1); log.aPayment = { id: payment?.id, amount: payment?.amount, meta: payment?.metadata, redirect: payment?.redirectUrl, webhook: payment?.webhookUrl, status: payment?.status };
  log.aOrder1 = await orderOf(side, a.orderId);
  // open payment webhook: must stay open
  log.aHookOpen = await hook(side, a.orderId, payment.id); log.aOrder1b = await orderOf(side, a.orderId);
  await mollieSet(payment.id, 'paid');
  log.aHookPaid = await hook(side, a.orderId, payment.id); await wait(1500);
  log.aOrder2 = await orderOf(side, a.orderId); log.aStock2 = await stockOf(side, code);
  log.aHookAgain = await hook(side, a.orderId, payment.id); log.aOrder3 = await orderOf(side, a.orderId);
  const thanks = await a.shop.page(`/bestelling/${a.orderId}/?betaald=1`); log.aThanks = { status: thanks.status, paid: /betaald|Betaling ontvangen/i.test(thanks.html) };
  log.aInvoice = side === 'old' ? await dbs.old.one("select number from aquatech.invoices where data->>'shopOrderId' like '%'||$1 limit 1", [a.orderId]).catch(() => null) : await dbs.new.one('select number from hub.invoices where web_order_id=$1 limit 1', [a.orderId]).catch(() => null);
  await wait(1500);
  log.aMails = side === 'old' ? oldMails(`p6web-gast-a${stamp}`).map(subjectOf) : newMails(`p6web-gast-a${stamp}`).map(subjectOf);
  // --- B: failed
  const b = await placeGuest(side, { code, qty: 1, email: `p6web-gast-b${stamp}@voorbeeld.test` });
  log.bPlaced = b.placed.status;
  await startPayment(b.shop, b.orderId);
  const pb = (await mollieState()).payments.at(-1);
  await mollieSet(pb.id, 'failed'); log.bHook = await hook(side, b.orderId, pb.id); await wait(800);
  log.bOrder = await orderOf(side, b.orderId); log.bStock = await stockOf(side, code);
  const retryB = await startPayment(b.shop, b.orderId); log.bRetry = retryB;
  log.bPaymentsAfterRetry = (await mollieState()).payments.length;
  // --- C: expired
  const c = await placeGuest(side, { code, qty: 1, email: `p6web-gast-c${stamp}@voorbeeld.test` });
  await startPayment(c.shop, c.orderId);
  const pc = (await mollieState()).payments.at(-1);
  await mollieSet(pc.id, 'expired'); log.cHook = await hook(side, c.orderId, pc.id); await wait(800);
  log.cOrder = await orderOf(side, c.orderId); log.cStock = await stockOf(side, code);
  // --- D: refund of A through admin
  log.ids = { a: a.orderId, b: b.orderId, c: c.orderId };
}
console.log(JSON.stringify(out, null, 1));
import fs from 'fs'; fs.writeFileSync(`/tmp/p6web/pay-result-${process.argv[2] || 'both'}.json`, JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
