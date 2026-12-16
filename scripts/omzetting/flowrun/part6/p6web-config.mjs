// Part 6 webshop: configure both apps for Mollie sandbox flows (fake Mollie), mail capture, shop client, Node shop on :3311.
import fs from 'fs';
import path from 'path';
import { spawn } from 'child_process';
import { oldMain, new8010, OLD, NEWAPI, NEWSHOP, wait } from './p6web-lib.mjs';
const KEY = ['test', 'p6webkey0123456789abcdefghij'].join('_');
const old = await oldMain();
const settings = await old.call('PUT', '/api/admin/settings', { storefront: true, shopOrdering: true, mollieApiKey: KEY, shopPayment: { online: true, publicUrl: `${OLD}/`, onAccount: 'iedereen', holdHours: 24, accountHoldDays: 14, guestCheckout: true, paymentReminder: true, quoteRequest: true, quoteRequestMin: 500 } });
console.log('old settings', settings.status, settings.status >= 300 ? settings.buf.toString().slice(0, 300) : '');
const mail = await old.call('PUT', '/api/admin/mail', { config: { mode: 'smtp', host: 'localhost', port: 2526, secure: false, user: 'u', from: 'Aquatech Oud <oud@voorbeeld.test>', replyTo: '' }, password: 'x' });
console.log('old mail', mail.status, mail.status >= 300 ? mail.buf.toString().slice(0, 200) : '');
const n = await new8010();
const mods = await n.call('GET', '/api/admin/modules');
await n.call('PUT', '/api/admin/modules', { flags: { ...Object.fromEntries(mods.json.data.map((module) => [module.key, module.on])), webshop: true, 'webshop-bestellen': true } });
const ns = await n.call('PUT', '/api/admin/settings', { shopPublicUrl: NEWSHOP, mollieApiKey: KEY });
console.log('new settings', ns.status, ns.status >= 300 ? ns.buf.toString().slice(0, 300) : '');
const np = await n.call('PUT', '/api/webshop/payment', { online: true, on_account: 'iedereen', hold_hours: 24, payment_reminder: true, account_hold_days: 14 });
console.log('new payment', np.status, np.status >= 300 ? np.buf.toString().slice(0, 300) : '');
const keyFile = '/tmp/p6web/shop-key';
if (!fs.existsSync(keyFile)) { const created = await n.call('POST', '/api/webshop/clients', { name: 'p6web-shop' }); fs.writeFileSync(keyFile, created.json.token, { mode: 0o600 }); }
if (!(await fetch(`${NEWSHOP}/api/health`).then((response) => response.ok).catch(() => false))) {
  const log = fs.openSync('/tmp/p6web/shop.log', 'a');
  const shop = spawn('node', ['src/server.js'], { cwd: '/home/user/Aquatech/hub/backend', detached: true, stdio: ['ignore', log, log],
    env: { ...process.env, NODE_OPTIONS: '', DATABASE_URL: 'postgres://postgres:pw@localhost:5432/parity', DATA_DIR: '/tmp/p6web/shopdata', PORT: '3311', RUN_AS_ROOT: '1', SETUP_CODE: 'setup123', ADMIN_TOTP_REQUIRED: '0', CAPTCHA_DISABLED: '1', MULTITENANCY: '1', SHOP_API_URL: `${NEWAPI}/api/`, SHOP_API_KEY_FILE: keyFile } });
  shop.unref();
  for (let i = 0; i < 30 && !(await fetch(`${NEWSHOP}/api/health`).then((response) => response.ok).catch(() => false)); i++) await wait(1000);
}
console.log('shop3311', (await fetch(`${NEWSHOP}/`, { redirect: 'manual' })).status, 'old shop', (await fetch(`${OLD}/`, { redirect: 'manual' })).status);
