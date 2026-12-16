// Part 6 webshop: unpaid online order, no payment started: hold in the past, round releases the reservation, order stays payable.
import { wait, mollieState } from './p6web-lib.mjs';
import { dbs, stockOf, orderOf, placeGuest, startPayment } from './p6web-flow.mjs';
import { execFileSync } from 'child_process';
const out = {};
const stamp = Date.now();
const placed = {};
for (const side of ['old', 'new']) {
  const log = (out[side] = {});
  log.before = await stockOf(side, 'DRIP-16');
  const h = await placeGuest(side, { code: 'DRIP-16', qty: 3, email: `p6web-gast-h${stamp}@voorbeeld.test` });
  placed[side] = h; log.placed = h.placed.status; log.afterPlace = await stockOf(side, 'DRIP-16');
  if (side === 'old') await dbs.old.exec(`update aquatech.web_orders set data = jsonb_set(data,'{stockHoldUntil}','"2020-01-01T00:00:00.000Z"') where id=$1`, [h.orderId]);
  else await dbs.new.exec(`update hub.web_orders set stock_hold_until = now() - interval '1 hour' where id=$1`, [h.orderId]);
}
const env = { ...process.env, https_proxy: 'http://127.0.0.1:9912', HTTPS_PROXY: 'http://127.0.0.1:9912' };
console.log(execFileSync('php', ['-d', 'curl.cainfo=/tmp/p6web/bundle.crt', 'artisan', 'schedule:test', '--name=webshop-voorraad-vrijgeven', '--no-ansi'], { cwd: 'backend', env }).toString().trim().slice(-120));
out.newReleased = { stock: await stockOf('new', 'DRIP-16'), order: await orderOf('new', placed.new.orderId) };
// old: wait for its in-process round (every 5 minutes), poll up to 6 minutes
let oldDone = false;
for (let i = 0; i < 40 && !oldDone; i++) { await wait(10000); const o = await orderOf('old', placed.old.orderId); if (o.reservationReleasedAt) { oldDone = true; out.oldReleased = { stock: await stockOf('old', 'DRIP-16'), order: o, secs: (i + 1) * 10 }; } }
if (!oldDone) out.oldReleased = { timeout: true, stock: await stockOf('old', 'DRIP-16'), order: await orderOf('old', placed.old.orderId) };
// payable afterwards: start payment re-reserves
for (const side of ['old', 'new']) { const st = await startPayment(placed[side].shop, placed[side].orderId); out[side].startAfterRelease = st; out[side].stockAfterStart = await stockOf(side, 'DRIP-16'); }
console.log(JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
