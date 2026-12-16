// Part 6 webshop: books a receipt of 500 on the shop test articles on both sides (the new side's free stock was used up by reservations of other runs).
import { oldMain, new8010, db } from './p6web-lib.mjs';
const dbs = { old: await db('old'), new: await db('new') };
const old = await oldMain(); const n = await new8010();
for (const code of process.argv.slice(process.argv[2] === '--new' ? 3 : 2)) {
  const oid = await dbs.old.one('select id from aquatech.stock_items where code=$1', [code]);
  const nid = await dbs.new.one('select id from hub.articles where code=$1', [code]);
  const a = process.argv[2] === '--new' ? { status: 0, buf: Buffer.from('') } : await old.call('POST', `/api/stock/items/${oid}/movements`, { kind: 'ontvangst', qty: 500, quantity: 500, note: 'p6web' });
  const b = await n.call('POST', `/api/stock/articles/${nid}/movements`, { kind: 'ontvangst', quantity: 500, note: 'p6web', unit_cost_cents: 100 });
  console.log(code, a.status, a.status >= 300 ? a.buf.toString().slice(0, 150) : '', b.status, b.status >= 300 ? b.buf.toString().slice(0, 200) : '');
}
await dbs.old.close(); await dbs.new.close();
