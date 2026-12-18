// Part 6 webshop: stock hold release of an unpaid online order: hold in the past, round runs, reservation gone, order stays payable
// (retry payment re-reserves). Step 1 sets the hold in the past and runs the round; step 2 (later) reads the old side.
import fs from 'fs';
import { db, shopClient, OLD, NEWSHOP, wait } from './p6web-lib.mjs';
import { execFileSync } from 'child_process';
const ids = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const dbs = { old: await db('old'), new: await db('new') };
const step = process.argv[3] || '1';
const resOld = async (id) => Number(await dbs.old.one('select coalesce(sum(qty),0) from aquatech.stock_reservations where order_id=$1 or web_order_id=$1', [id]).catch(async () => dbs.old.one("select coalesce(sum(qty),0) from aquatech.stock_reservations where source like '%'||$1||'%'", [id])));
const resNew = async (id) => Number(await dbs.new.one('select coalesce(sum(quantity),0) from hub.stock_reservations where web_order_id=$1', [id]));
if (step === '1') {
  const b = { old: ids.old.ids.b, new: ids.new.ids.b };
  console.log('before', await resOld(b.old).catch((e) => e.message), await resNew(b.new));
  await dbs.old.exec(`update aquatech.web_orders set data = jsonb_set(data,'{stockHoldUntil}','"2020-01-01T00:00:00.000Z"') where id=$1`, [b.old]);
  await dbs.new.exec(`update hub.web_orders set stock_hold_until = now() - interval '1 hour' where id=$1`, [b.new]);
  const env = { ...process.env, https_proxy: 'http://127.0.0.1:9912', HTTPS_PROXY: 'http://127.0.0.1:9912', SSL_CERT_FILE: '/tmp/p6web/bundle.crt' };
  console.log(execFileSync('php', ['-d', 'curl.cainfo=/tmp/p6web/bundle.crt', 'artisan', 'schedule:test', '--name=webshop-voorraad-vrijgeven', '--no-ansi'], { cwd: 'backend', env }).toString().trim().slice(-200));
  console.log('new after', await resNew(b.new), (await dbs.new.all('select status, pay_status, reserved_until from hub.web_orders where id=$1', [b.new]))[0]);
} else {
  const b = { old: ids.old.ids.b, new: ids.new.ids.b };
  const row = (await dbs.old.all("select status, data->>'reservationReleasedAt' as released, data->'pay'->>'status' as pay from aquatech.web_orders where id=$1", [b.old]))[0];
  console.log('old after', await resOld(b.old).catch((e) => e.message), row);
}
await dbs.old.close(); await dbs.new.close();
