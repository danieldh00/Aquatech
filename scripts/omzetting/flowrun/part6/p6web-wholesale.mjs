// Part 6 webshop: wholesale window. Business customer approved as wholesale (old: customerGroup zakelijk + wholesale + discount;
// new: price group Groothandel), then the quick-order form with pasted lines, unknown code, quantity limits.
import fs from 'fs';
import { shopClient, OLD, NEWSHOP, customer, wait, oldMain, new8010, db, field } from './p6web-lib.mjs';
const strip = (h) => h.replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
const dbs = { old: await db('old'), new: await db('new') };
const old = await oldMain(); const n = await new8010();
const out = { old: {}, new: {} };
for (const [side, base] of [['old', OLD], ['new', NEWSHOP]]) {
  const log = out[side];
  const c = await customer(side, 'ws');
  const acc = await c.shop.page('/account/'); await wait(3500);
  await c.shop.submit('/account/zakelijk/', { companyName: 'P6web Groothandel BV', kvkNumber: '12345678', vatNumber: '', opened: field(acc.html, 'opened') });
  await wait(1000);
  log.beforeApproval = (await c.shop.page('/groothandel/')).status;
  if (side === 'old') {
    const id = await dbs.old.one('select id from aquatech.users where lower(email)=lower($1)', [c.email]);
    log.approve = (await old.call('PATCH', `/api/customers/${id}`, { customerGroup: 'zakelijk', companyName: 'P6web Groothandel BV', kvkNumber: '12345678', wholesale: true, wholesaleDiscount: 15 })).status;
  } else {
    const su = (await n.call('GET', '/api/price-agreements/sign-ups')).json; const mine = su.data.find((x) => x.email === c.email);
    log.approve = (await n.call('POST', `/api/price-agreements/sign-ups/${mine.id}`, { price_group_id: su.groups.find((g) => g.name === 'Groothandel').id })).status;
  }
  await wait(1500);
  const w = await c.shop.page('/groothandel/'); log.window = [w.status, strip(w.html.slice(w.html.indexOf('<main'))).slice(0, 160)];
  const formHtml = w.html.match(/<form[^>]*action="[^"]*"[^>]*method="post"[\s\S]*?<\/form>|<form[^>]*method="post"[\s\S]*?<\/form>/g)?.find((x) => /textarea/.test(x)) || '';
  const fields = Object.fromEntries([...formHtml.matchAll(/<(?:input|textarea)[^>]*name="([^"]+)"[^>]*>/g)].map((m) => [m[1], m[0].match(/value="([^"]*)"/)?.[1] || '']));
  log.fields = Object.keys(fields);
  const textName = formHtml.match(/<textarea[^>]*name="([^"]+)"/)?.[1] || 'lijst';
  const post = await c.shop.submit('/groothandel/', { ...fields, action: 'paste', [textName]: 'DRIP-PIN 12\nCAB-7 3\nXX-NOPE 2\nDRIP-16;5' });
  log.post = [post.status, post.location, post.status === 200 ? strip(post.html.slice(post.html.indexOf('<main'))).slice(0, 400) : ''];
  const cart = await c.shop.page('/winkelwagen/');
  log.cart = strip(cart.html.slice(cart.html.indexOf('<main'))).slice(0, 700);
}
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/wholesale-result.json', JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
