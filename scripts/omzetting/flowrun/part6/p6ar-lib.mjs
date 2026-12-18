// Part 6 artikelen/inkoop/verkoop helpers: both-app sessions, 429-retrying calls, raw/multipart calls, SQL, verdict recorder.
import fs from 'fs';

import { newAs, oldAs } from '../lib/login.mjs';
import { one, all, exec, close } from '../lib/db.mjs';
import { NEW_BASE, OLD_BASE, SPA_ORIGIN, HERE } from '../lib/env.mjs';
export { one, all, exec, close };
export const OUT = '/tmp/flowrun/part6/artikelen.json';
fs.mkdirSync('/tmp/flowrun/part6', { recursive: true });


/** Records a verdict; a later 'different' is kept over a later 'same'. */
export function verdict(id, v, ev, tak = '') {
  const cur = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT)) : {};
  const prev = cur[id];
  const text = String(ev).slice(0, 300);
  if (prev && prev[0] === 'different' && v !== 'different') cur[id] = [prev[0], (prev[1] + ' | ' + v + ': ' + text).slice(0, 420), prev[2]];
  else if (prev && prev[0] === v) cur[id] = [v, (prev[1] + ' | ' + text).slice(0, 420), tak || prev[2]];
  else cur[id] = [v, text, tak];
  fs.writeFileSync(OUT, JSON.stringify(cur, null, 1));
  console.log(id, v, text.slice(0, 190));
}
/** Sessions of both apps for a seeded role. */
export async function as(role) { return { o: await oldAs(role), n: await newAs(role) }; }
export const snip = (r) => (r.json ? JSON.stringify(r.json).slice(0, 200) : r.buf.toString().slice(0, 120));
export const cls = (s) => (s >= 200 && s < 300 ? '2xx' : s === 401 || s === 403 ? 'denied' : s === 404 ? '404' : s >= 400 && s < 500 ? '4xx' : s >= 500 ? '5xx' : String(s));
/** JSON call with 429 retry. */
export async function call(c, method, path, body, headers) {
  for (let i = 0; i < 3; i++) {
    const r = await c.call(method, path, body, headers);
    if (r.status !== 429) return r;
    await new Promise((x) => setTimeout(x, 21000));
  }
  return c.call(method, path, body, headers);
}
/** Raw body or multipart call (FormData) using the session cookies of a client. */
export async function raw(c, base, method, path, body, headers = {}) {
  for (let i = 0; i < 3; i++) {
    const h = { 'sec-fetch-site': 'same-origin', origin: new URL(base).origin, referer: base + '/', accept: 'application/json', cookie: [...c.jar].map(([k, v]) => `${k}=${v}`).join('; '), ...(base.includes(':8000') ? { origin: SPA_ORIGIN, referer: SPA_ORIGIN + '/' } : {}), ...headers };
    if (c.jar.has('XSRF-TOKEN')) h['x-xsrf-token'] = decodeURIComponent(c.jar.get('XSRF-TOKEN'));
    if (base.includes(':8000')) await new Promise((x) => setTimeout(x, 1100));
    const r = await fetch(base + path, { method, headers: h, body, redirect: 'manual' });
    const buf = Buffer.from(await r.arrayBuffer());
    let json = null; try { json = JSON.parse(buf.toString()); } catch {}
    if (r.status === 429) { await new Promise((x) => setTimeout(x, 21000)); continue; }
    return { status: r.status, ct: r.headers.get('content-type') || '', json, buf };
  }
}
export const rawOld = (c, m, p, b, h) => raw(c, OLD_BASE, m, p, b, h);
export const rawNew = (c, m, p, b, h) => raw(c, NEW_BASE, m, p, b, h);
/** Builds an xlsx buffer from rows (first row = header) with openpyxl (no xlsx library in the node modules). */
export async function xlsx(rows, sheet = 'Blad1') {
  const { execFileSync } = await import('child_process');
  const out = execFileSync('python3', ['-I', '-c', 'import sys,json,io,openpyxl;d=json.load(sys.stdin);wb=openpyxl.Workbook();ws=wb.active;ws.title=d["sheet"]\nfor r in d["rows"]: ws.append(r)\nb=io.BytesIO();wb.save(b);sys.stdout.buffer.write(b.getvalue())'], { input: JSON.stringify({ rows, sheet }), maxBuffer: 1 << 24 });
  return Buffer.from(out);
}
export const tag = Date.now().toString(36).toUpperCase().slice(-5);
export const sleep = (ms) => new Promise((x) => setTimeout(x, ms));
export const CAT = '80cb0ea4-6b07-49a4-9f23-4f7fbc7cca09';
/** Makes the same article on both apps. */
export async function makeArticle(o, n, suffix, extra = {}, extraNew = {}) {
  const code = 'P6AR' + suffix + tag;
  const oc = await call(o, 'POST', '/api/stock/items', { code, name: 'P6AR ' + suffix, unit: 'st', vatRate: 21, salePrice: 10, costPrice: 4, categoryId: CAT, ...extra });
  const nc = await call(n, 'POST', '/api/articles', { code, name: 'P6AR ' + suffix, unit: 'st', vat_rate: 21, price_mode: 'vast', sale_price_cents: 1000, cost_price_cents: 400, category_id: CAT, ...extraNew });
  if (oc.status !== 201 || nc.status !== 201) throw new Error(`makeArticle ${suffix}: ${oc.status} ${snip(oc)} / ${nc.status} ${snip(nc)}`);
  return { code, oid: oc.json.id, nid: nc.json.id };
}
