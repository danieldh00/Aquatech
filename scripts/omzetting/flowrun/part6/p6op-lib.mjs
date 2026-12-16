// Part 6 orderpick/portal helpers: paced calls with 429 retry, verdict recorder, DB access.
import fs from 'fs';
import { newAs, oldAs } from '../lib/login.mjs';
import * as db from '../lib/db.mjs';
export { db };
export const OUT = '/tmp/flowrun/p6op-verdicts.json';
export const EXTRA = '/tmp/flowrun/p6op-notes.json';
export async function as(role) { return { o: await oldAs(role), n: await newAs(role) }; }
export async function call(c, method, path, body, headers) {
  let r = await c.call(method, path, body, headers);
  if (r.status === 429) { await new Promise((x) => setTimeout(x, 30000)); r = await c.call(method, path, body, headers); }
  return r;
}
export function verdict(id, v, ev, tak = '') {
  const cur = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT)) : {};
  const prev = cur[id];
  if (prev && prev[0] === 'different' && v !== 'different') cur[id] = [prev[0], (prev[1] + ' | ' + v + ': ' + ev).slice(0, 400), prev[2]];
  else if (prev && prev[0] === v) cur[id] = [v, (prev[1] + ' | ' + ev).slice(0, 400), tak || prev[2]];
  else cur[id] = [v, String(ev).slice(0, 400), tak];
  fs.writeFileSync(OUT, JSON.stringify(cur, null, 1));
  console.log(id, v, String(ev).slice(0, 200));
}
export const brief = (r) => `${r.status} ${r.json ? JSON.stringify(r.json).slice(0, 300) : r.buf.toString().slice(0, 150)}`;
export const cls = (s) => (s >= 200 && s < 300 ? '2xx' : s === 401 || s === 403 ? 'denied' : s === 404 ? '404' : s === 409 ? '409' : s === 422 ? '422' : s >= 400 && s < 500 ? '4xx' : s >= 500 ? '5xx' : String(s));
export const sleep = (ms) => new Promise((x) => setTimeout(x, ms));
import zlib from 'zlib';
/** Minimal valid PNG (solid colour). */
export function png(size = 16) {
  const crc = (buf) => { let c, crcv = 0xffffffff; for (const b of buf) { c = (crcv ^ b) & 0xff; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; crcv = (crcv >>> 8) ^ c; } return (crcv ^ 0xffffffff) >>> 0; };
  const chunk = (type, data) => { const len = Buffer.alloc(4); len.writeUInt32BE(data.length); const td = Buffer.concat([Buffer.from(type), data]); const cr = Buffer.alloc(4); cr.writeUInt32BE(crc(td)); return Buffer.concat([len, td, cr]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(size, 0); ihdr.writeUInt32BE(size, 4); ihdr[8] = 8; ihdr[9] = 2;
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(size * 3, 0x80)]);
  const raw = Buffer.concat(Array.from({ length: size }, () => row));
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}
/** Multipart POST with the cookies of a client (new API photo upload). */
export async function multipart(c, base, path, files) {
  const form = new FormData();
  for (const [name, buf, filename, type] of files) { if (filename) form.append(name, new Blob([buf], { type }), filename); else form.append(name, buf.toString()); }
  const h = { accept: 'application/json', cookie: [...c.jar].map(([k, v]) => `${k}=${v}`).join('; '), origin: 'http://localhost:5173', referer: 'http://localhost:5173/', 'sec-fetch-site': 'same-origin' };
  if (c.jar.has('XSRF-TOKEN')) h['x-xsrf-token'] = decodeURIComponent(c.jar.get('XSRF-TOKEN'));
  const r = await fetch(base + path, { method: 'POST', headers: h, body: form });
  const buf = Buffer.from(await r.arrayBuffer()); let json = null; try { json = JSON.parse(buf.toString()); } catch {}
  return { status: r.status, json, buf };
}
