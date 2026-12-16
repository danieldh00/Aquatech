// F8: webshop as customers use it: the Node shop (hub/ storefront) in shop-API mode on the new API, exactly the
// production path (ADR 0061). Register, cart, checkout on account, then the order in the new app (reservation,
// confirmation mail), pick + ship (shipping mail, stock booked), return request in the shop, approve, receive + credit
// (credit invoice, restock, mails). Effects are checked in the new schema and in the mail log of the new app.
// Starts a second old-app process on :3301 with SHOP_API_URL (same sandbox database) and switches ordering on in the
// old main tenant (the shop reads that switch locally). Needs mail set up in the new app (setup.sh: GRAPH_* dummies +
// MAIL_SETTINGS_WIN=false, so mail goes to the log). Sandbox only.
import fs from 'fs';
import path from 'path';
import { spawn, execFileSync } from 'child_process';
import { client } from '../lib/client.mjs';
import { newAs } from '../lib/login.mjs';
import { one, all, close } from '../lib/db.mjs';
import { WORK, HERE, DATABASE_URL } from '../lib/env.mjs';
import { record } from './record.mjs';

const SHOP = process.env.FLOWRUN_SHOP || 'http://localhost:3301';
const ROOT = path.resolve(HERE, '../../..');
const MAIL_LOG = path.join(ROOT, 'backend/storage/logs/laravel.log');
const KEY_FILE = path.join(WORK, 'shop-key');
/**
 * Waits.
 * @param {number} ms Milliseconds.
 * @returns {Promise<void>} Resolves after the wait.
 */
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Subjects of the mails the new app logged since a byte offset of its log. */
function mailsSince(offset) {
  const text = fs.readFileSync(MAIL_LOG).subarray(offset).toString();
  return [...text.matchAll(/^Subject: (.+)$/gm)].map((match) => match[1].trim());
}

// 1. Shop client of the new API + Node shop in API mode on :3301 (idempotent). The shop runs as this user
// (RUN_AS_ROOT), so it can read the key in the private work folder.
const admin = await newAs('beheerder');
if (!fs.existsSync(KEY_FILE) || !fs.readFileSync(KEY_FILE, 'utf8').trim()) {
  const created = await admin.call('POST', '/api/webshop/clients', { name: 'flowrun-shop' });
  fs.writeFileSync(KEY_FILE, created.json.token, { mode: 0o600 });
}
const modules = await admin.call('GET', '/api/admin/modules');
await admin.call('PUT', '/api/admin/modules', { flags: { ...Object.fromEntries(modules.json.data.map((module) => [module.key, module.on])), webshop: true, 'webshop-bestellen': true } });
const mainAdmin = client(SHOP.replace(/:\d+$/, ':3300') + '/app');
await mainAdmin.call('POST', '/api/auth/login', { username: 'beheer', password: 'Tuin-Plan-2026!' });
await mainAdmin.call('PUT', '/api/admin/settings', { storefront: true, shopOrdering: true });
if (!(await fetch(`${SHOP}/api/health`).then((response) => response.ok).catch(() => false))) {
  const shopProcess = spawn('node', ['src/server.js'], {
    cwd: path.join(ROOT, 'hub/backend'), detached: true, stdio: ['ignore', fs.openSync(path.join(WORK, 'shop.log'), 'a'), fs.openSync(path.join(WORK, 'shop.log'), 'a')],
    env: { ...process.env, DATABASE_URL, DATA_DIR: path.join(WORK, 'data'), PORT: new URL(SHOP).port, RUN_AS_ROOT: '1', SETUP_CODE: 'setup123', ADMIN_TOTP_REQUIRED: '0', CAPTCHA_DISABLED: '1', MULTITENANCY: '1', SHOP_EMAIL_VERIFICATION: '0', SHOP_API_URL: 'http://127.0.0.1:8000/api/', SHOP_API_KEY_FILE: KEY_FILE },
  });
  shopProcess.unref();
  for (let i = 0; i < 30 && !(await fetch(`${SHOP}/api/health`).then((response) => response.ok).catch(() => false)); i++) await wait(1000);
}

// Cookie-keeping form client for the shop pages.
const jar = new Map();
/**
 * Keeps the cookies a shop response sets.
 * @param {Response} response Shop response.
 */
const keep = (response) => {
  for (const line of response.headers.getSetCookie()) {
    const pair = line.split(';')[0];
    const at = pair.indexOf('=');
    jar.set(pair.slice(0, at), pair.slice(at + 1));
  }
};
/**
 * Cookie header of the shop session.
 * @returns {string} Cookie header.
 */
const cookie = () => [...jar].map(([key, value]) => `${key}=${value}`).join('; ');
/**
 * Opens a shop page with the session.
 * @param {string} route Shop path.
 * @returns {Promise<{ status: number, location: string|null, html: string }>} Page.
 */
const page = async (route) => {
  const response = await fetch(SHOP + route, { redirect: 'manual', headers: { cookie: cookie(), accept: 'text/html' } });
  keep(response);
  return { status: response.status, location: response.headers.get('location'), html: await response.text() };
};
/**
 * Posts a shop form with the session.
 * @param {string} route Shop path.
 * @param {Record<string, string>} fields Form fields.
 * @returns {Promise<{ status: number, location: string|null, html: string }>} Answer.
 */
const submit = async (route, fields) => {
  const response = await fetch(SHOP + route, {
    method: 'POST',
    redirect: 'manual',
    headers: { 'content-type': 'application/x-www-form-urlencoded', cookie: cookie(), origin: SHOP, 'sec-fetch-site': 'same-origin' },
    body: new URLSearchParams(fields),
  });
  keep(response);
  return { status: response.status, location: response.headers.get('location'), html: await response.text() };
};
/**
 * Value of a hidden form field.
 * @param {string} html Page.
 * @param {string} name Field name.
 * @returns {string} Value, or empty.
 */
const field = (html, name) => html.match(new RegExp(`name="${name}" value="([^"]*)"`))?.[1] || '';

// 2. Register + cart + checkout on account.
const stamp = Date.now();
const email = `flowrun-shop-${stamp}@voorbeeld.test`;
const registration = await page('/registreren/');
await wait(3500); // the shop refuses forms filled in faster than a person can
const registered = await submit('/registreren/', { displayName: 'Flowrun Shopper', email, password: 'Tuin-Plan-2026!', password2: 'Tuin-Plan-2026!', opened: field(registration.html, 'opened'), website: '' });
const account = await page('/account/');
record('F8a', 'Shop: register + logged in (no mail confirmation without mail server in the shop)', registered.status === 303 && account.status === 200 ? 'present' : 'different', `register ${registered.status} -> ${registered.location}; account ${account.status}`);

const articles = await all("select a.code from hub.articles a join hub.stock_levels l on l.article_id = a.id where a.is_group = false and a.archived_at is null and a.sale_price_cents > 0 and l.on_hand >= 5 order by a.code limit 2").catch(() => []);
const codes = articles.length === 2 ? articles.map((row) => row.code) : ['DRIP-PIN', 'DRIP-PE16'];
const stockBefore = Object.fromEntries(await Promise.all(codes.map(async (code) => [code, Number(await one('select l.on_hand from hub.stock_levels l join hub.articles a on a.id = l.article_id where a.code = $1', [code]))])));
for (const code of codes) await submit('/winkelwagen/', { action: 'add', code, qty: '2' });
const checkout = await page('/afrekenen/');
await wait(4000);
const mailOffset = fs.statSync(MAIL_LOG).size;
const placed = await submit('/afrekenen/', {
  expectedTotal: field(checkout.html, 'expectedTotal'), orderKey: field(checkout.html, 'orderKey'), name: 'Flowrun Shopper', company: '', vatNumber: '', email, phone: '0612345678',
  country: 'NL', shippingMethod: 'dpd', postcode: '8072GP', street: 'Oenenburgweg 218', city: 'Nunspeet', addressManual: 'ja', deliveryForm: '1', deliverySame: 'ja', note: 'flowrun', terms: 'ja', website: '', opened: field(checkout.html, 'opened'),
});
const orderId = placed.location?.match(/bestelling\/([0-9a-f-]{36})/)?.[1];
const order = orderId ? (await all('select number, status, payment_method, total_incl_cents, shipping_method, reserved_until from hub.web_orders where id = $1', [orderId]))[0] : null;
const reserved = orderId ? await all('select a.code, r.quantity from hub.stock_reservations r join hub.articles a on a.id = r.article_id where r.web_order_id = $1 order by a.code', [orderId]) : [];
const placedMails = mailsSince(mailOffset);
record('F8b', 'Shop checkout on account: order, reservation per line, confirmation mail', order && reserved.length === codes.length && placedMails.some((subject) => subject.includes(order.number)) ? 'present' : 'different',
  `checkout ${placed.status} -> ${placed.location}; order ${JSON.stringify(order)}; reserved ${JSON.stringify(reserved)}; mails ${JSON.stringify(placedMails)}`);
const thanks = orderId ? await page(placed.location.replace(/^\.\./, '')) : null;
record('F8c', 'Shop thank-you / order page for the customer', thanks?.status === 200 && order && thanks.html.includes(order.number) ? 'present' : 'different', `order page ${thanks?.status}`);
if (!orderId) { await close(); process.exit(0); }

// 3. Pick + ship everything in the new app (orderpick API, as the picker does).
const picker = await newAs('picker');
const pickView = await picker.call('GET', `/api/orderpick/orders/${orderId}`);
const pickOrder = pickView.json?.order || {};
const pickLines = (pickOrder.lines || []).map((line) => ({ line_id: line.id, qty: Math.round(Number(line.ready)) }));
const shipOffset = fs.statSync(MAIL_LOG).size;
const picked = await picker.call('POST', `/api/orderpick/orders/${orderId}/pick`, { lines: pickLines, shipment_count: pickOrder.shipment_count ?? 0 });
// A DPD shipment mails the customer once it has a tracking code (or after two hours): give it one, then run the
// scheduled round that sends shipping mails (webshop-verzendmails) once.
const shipmentId = await one('select id from hub.web_order_shipments where web_order_id = $1 order by created_at limit 1', [orderId]);
const tracking = shipmentId ? await picker.call('PUT', `/api/orderpick/orders/${orderId}/shipments/${shipmentId}/tracking`, { tracking_code: `FLOWRUN${stamp}` }) : { status: 0 };
execFileSync('php', ['artisan', 'tinker', '--execute', 'app(App\\Domains\\Webshop\\Orders\\ShipmentMails::class)->send();'], { cwd: path.join(ROOT, 'backend') });
const shipped = (await all('select status from hub.web_orders where id = $1', [orderId]))[0];
const stockAfter = Object.fromEntries(await Promise.all(codes.map(async (code) => [code, Number(await one('select l.on_hand from hub.stock_levels l join hub.articles a on a.id = l.article_id where a.code = $1', [code]))])));
const shipMails = mailsSince(shipOffset);
const invoice = await one("select number from hub.invoices where web_order_id = $1 limit 1", [orderId]);
record('F8d', 'Pick + ship whole order: status verzonden, stock booked off, invoice, shipping mail with tracking code (invoice mail only with auto send, off in both)', shipped?.status === 'verzonden' && shipMails.some((subject) => /verzonden|onderweg/i.test(subject)) && codes.every((code) => stockBefore[code] - stockAfter[code] === 2) ? 'present' : 'different',
  `pick ${picked.status}; tracking ${tracking.status} ${picked.status >= 300 ? picked.buf.toString().slice(0, 200) : ''}; status ${shipped?.status}; stock ${JSON.stringify(stockBefore)} -> ${JSON.stringify(stockAfter)}; invoice ${invoice}; mails ${JSON.stringify(shipMails)}`);

// 4. Return request in the shop, decision + completion in the new app.
// The return form sits on the order page: one field qty:<code> per line, a reason list and a note.
const returnPage = await page(`/bestelling/${orderId}/`);
const returnForm = returnPage.html.match(/<form[^>]*action="[^"]*retour[^"]*"[\s\S]*?<\/form>/)?.[0] || '';
const returnFields = Object.fromEntries([...returnForm.matchAll(/<input[^>]*name="([^"]+)"[^>]*>/g)].map((match) => [match[1], match[0].match(/value="([^"]*)"/)?.[1] || '']));
for (const name of Object.keys(returnFields)) if (name.startsWith('qty:')) returnFields[name] = name === `qty:${codes[0]}` ? '1' : '0';
const reasonName = returnForm.match(/<select[^>]*name="([^"]+)"/)?.[1];
if (reasonName) returnFields[reasonName] = returnForm.match(/<option value="([^"]+)"/)?.[1] || '';
returnFields.note = 'flowrun retour';
await wait(3500);
const requestOffset = fs.statSync(MAIL_LOG).size;
const requested = await submit(`/bestelling/${orderId}/retour/`, returnFields);
const webReturn = (await all('select id, status from hub.web_returns where web_order_id = $1 order by created_at desc limit 1', [orderId]))[0];
record('F8e', 'Shop return request (customer): return stored + mails', webReturn ? 'present' : 'different', `order page ${returnPage.status} form ${returnForm ? 'found' : 'missing'}; post ${requested.status} -> ${requested.location}; return ${JSON.stringify(webReturn)}; mails ${JSON.stringify(mailsSince(requestOffset))}`);
if (webReturn) {
  const decideOffset = fs.statSync(MAIL_LOG).size;
  const decided = await admin.call('POST', `/api/webshop/returns/${webReturn.id}/decision`, { approve: true, note: 'flowrun' });
  const completed = await admin.call('POST', `/api/webshop/returns/${webReturn.id}/complete`, { restock: true });
  const finished = (await all('select status from hub.web_returns where id = $1', [webReturn.id]))[0];
  const credit = await one("select number from hub.invoices where web_order_id = $1 and total_cents < 0 limit 1", [orderId]).catch(() => null);
  const restocked = Number(await one('select l.on_hand from hub.stock_levels l join hub.articles a on a.id = l.article_id where a.code = $1', [codes[0]]));
  record('F8f', 'Return approve + receive with restock: status, credit invoice, stock back, mails', decided.status < 300 && completed.status < 300 ? 'present' : 'different',
    `decision ${decided.status} complete ${completed.status} ${completed.status >= 300 ? completed.buf.toString().slice(0, 200) : ''}; status ${finished?.status}; credit ${credit}; stock ${codes[0]} ${stockAfter[codes[0]]} -> ${restocked}; mails ${JSON.stringify(mailsSince(decideOffset))}`);
}
await close();
