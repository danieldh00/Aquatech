// Part 6 webshop: voorraadmelding. Old: shop form POST /voorraadmelding/ + app.locals job (hourly: not triggerable, polled);
// new: shop API /api/shop/stock-alerts (the Node shop has no form for it) + scheduled job webshop-voorraadmelding via schedule:test.
import fs from 'fs';
import { execFileSync } from 'child_process';
import { shopClient, OLD, wait, oldMails, newMails, subjectOf, new8010, oldMain, db, field, NEWAPI } from './p6web-lib.mjs';
const dbs = { old: await db('old'), new: await db('new') };
const stamp = Date.now();
const K = fs.readFileSync('/tmp/p6web/shop-key', 'utf8').trim();
const out = {};
const oldEmail = `p6web-alert-old${stamp}@voorbeeld.test`, newEmail = `p6web-alert-new${stamp}@voorbeeld.test`;
// old: out-of-stock BACKFLOW
const s = shopClient(OLD);
const p = await s.page('/product/terugstroombeveiliging-klasse-volgens-nen-en-1717-waterwerkblad-backflow/');
const f = p.html.match(/<form[^>]*voorraadmelding[\s\S]*?<\/form>/)?.[0] || '';
await wait(3500);
const sub = await s.submit('/voorraadmelding/', { code: 'BACKFLOW', email: oldEmail, website: '', opened: field(p.html, 'opened'), ...Object.fromEntries([...f.matchAll(/<input[^>]*name="([^"]+)"[^>]*>/g)].map((m) => [m[1], m[0].match(/value="([^"]*)"/)?.[1] || '']).filter(([k]) => !['email', 'website'].includes(k))), email: oldEmail });
out.oldSubscribe = [sub.status, sub.location];
out.oldAlertRows = await dbs.old.all('select * from aquatech.stock_alerts').then((r) => r.length).catch((e) => e.message);
// new: API
const api = await fetch(`${NEWAPI}/api/shop/stock-alerts`, { method: 'POST', headers: { authorization: `Bearer ${K}`, 'content-type': 'application/json', accept: 'application/json' }, body: JSON.stringify({ code: 'TAPE', email: newEmail }) });
out.newSubscribe = [api.status, (await api.text()).slice(0, 100)];
const api2 = await fetch(`${NEWAPI}/api/shop/stock-alerts`, { method: 'POST', headers: { authorization: `Bearer ${K}`, 'content-type': 'application/json', accept: 'application/json' }, body: JSON.stringify({ code: 'DRIP-16', email: newEmail }) });
out.newInStock = [api2.status, (await api2.text()).slice(0, 100)];
// restock both
const old = await oldMain(); const n = await new8010();
const oid = await dbs.old.one("select id from aquatech.stock_items where code='BACKFLOW'"); const nid = await dbs.new.one("select id from hub.articles where code='TAPE'");
out.restock = [(await old.call('POST', `/api/stock/items/${oid}/movements`, { kind: 'ontvangst', qty: 50, quantity: 50, note: 'p6web' })).status, (await n.call('POST', `/api/stock/articles/${nid}/movements`, { kind: 'ontvangst', quantity: 50, note: 'p6web', unit_cost_cents: 100 })).status];
const env = { ...process.env, https_proxy: 'http://127.0.0.1:9912', HTTPS_PROXY: 'http://127.0.0.1:9912', MAIL_FROM_ADDRESS: 'hub@voorbeeld.test', GRAPH_TENANT_ID: 'd', GRAPH_CLIENT_ID: 'd', GRAPH_CLIENT_SECRET: 'dummy-secret-value', MAIL_SETTINGS_WIN: 'false' };
out.job = execFileSync('php', ['-d', 'curl.cainfo=/tmp/p6web/bundle.crt', 'artisan', 'schedule:test', '--name=webshop-voorraadmelding', '--no-ansi'], { cwd: 'backend', env }).toString().trim().slice(-100);
await wait(1500);
out.newMails = newMails(newEmail).map(subjectOf);
out.oldMails0 = oldMails(oldEmail).map(subjectOf);
console.log(JSON.stringify(out, null, 1));
fs.writeFileSync('/tmp/p6web/alert-result.json', JSON.stringify(out, null, 1));
await dbs.old.close(); await dbs.new.close();
