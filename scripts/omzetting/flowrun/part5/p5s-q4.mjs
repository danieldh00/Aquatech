import zlib from 'zlib';
import { oldAs, newAs } from '../lib/login.mjs';
import { client } from '../lib/client.mjs';
import { NEW_BASE, OLD_BASE } from '../lib/env.mjs';
import { all, one, close } from '../lib/db.mjs';
import { verdict, brief, call } from './p5s-lib.mjs';
const o = await oldAs('beheerder'), n = await newAs('beheerder');
const oPub = client(OLD_BASE), nPub = client(NEW_BASE, { origin: 'http://localhost:5173' });
// valid PNG > 100 bytes
function png() { const crc = (b) => { let c, t = []; for (let i = 0; i < 256; i++) { c = i; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[i] = c >>> 0; } let r = 0xffffffff; for (const x of b) r = t[(r ^ x) & 255] ^ (r >>> 8); return (r ^ 0xffffffff) >>> 0; };
  const chunk = (ty, d) => { const l = Buffer.alloc(4); l.writeUInt32BE(d.length); const td = Buffer.concat([Buffer.from(ty), d]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([l, td, c]); };
  const w = 40, h = 40; const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h); for (let i = 0; i < raw.length; i++) raw[i] = (i * 37) & 255;
  return 'data:image/png;base64,' + Buffer.concat([Buffer.from([0x89,0x50,0x4e,0x47,0x0d,0x0a,0x1a,0x0a]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]).toString('base64'); }
const sig = png();
const mk = (t) => ({
  old: { status: 'concept', data: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, lines: [{ section: 'materiaal', description: 'Pijp', qty: 2, unit: 'm', price: 10, vat: 21 }, { section: 'overig', id: 'optx', description: 'Optie', qty: 1, price: 40, vat: 21, optional: true }], deposit: { on: true, type: 'pct', pct: 30 } } },
  neu: { title: t, customer: { name: 'P5 Klant', email: 'p5@voorbeeld.test' }, deposit: { on: true, type: 'pct', bp: 3000 }, lines: [{ section: 'materiaal', description: 'Pijp', quantity: '2', unit: 'm', unit_price_cents: 1000, vat_rate: 21 }, { key: 'optx', section: 'overig', description: 'Optie', quantity: '1', unit_price_cents: 4000, vat_rate: 21, optional: true }] },
});
async function run(kind) {
  const m = mk('P5 public ' + kind);
  const oid = (await call(o, 'POST', '/api/quotes', m.old)).json.id, nid = (await call(n, 'POST', '/api/quotes', m.neu)).json.id;
  const osh = await call(o, 'POST', `/api/quotes/${oid}/share`, { url: 'http://localhost:3300/app/openbaar/offerte.html' }), nsh = await call(n, 'POST', `/api/quotes/${nid}/share`, {});
  const otoken = (osh.json?.shareUrl || osh.json?.share?.url || JSON.stringify(osh.json)).match(/#t=([\w-]+)/)?.[1];
  const ntoken = nsh.json?.share?.url?.match(/#t=([\w-]+)/)?.[1];
  console.log(kind, 'share', osh.status, nsh.status, !!otoken, !!ntoken);
  const og = await call(oPub, 'GET', '/api/public/quote', undefined, { 'x-offerte-token': otoken }), ng = await call(nPub, 'GET', '/api/public/quote', undefined, { 'x-offerte-token': ntoken });
  console.log('pub get', og.status, ng.status, Object.keys(og.json||{}), Object.keys(ng.json||{}), Object.keys(ng.json?.quote||{}).join(','));
  const oV = og.json?.quote?.version, nV = ng.json?.quote?.version ?? ng.json?.version;
  const oOpt = og.json?.quote?.data?.lines?.find((l) => l.optional)?.id ?? 'optx';
  const body = kind === 'akkoord' ? { answer: 'akkoord', name: 'Jan Klant', terms: true, signature: sig } : { answer: 'afgewezen', reason: 'Te duur' };
  const ob = { ...body, ...(kind === 'akkoord' ? { version: oV, options: [oOpt] } : {}) }, nb = { ...body, ...(kind === 'akkoord' ? { version: nV, options: ['optx'] } : {}) };
  // invalid first
  const oi = await call(oPub, 'POST', '/api/public/quote/respond', { answer: 'akkoord', name: '' }, { 'x-offerte-token': otoken }), ni = await call(nPub, 'POST', '/api/public/quote/respond', { answer: 'akkoord', name: '' }, { 'x-offerte-token': ntoken });
  const oa = await call(oPub, 'POST', '/api/public/quote/respond', ob, { 'x-offerte-token': otoken }), na = await call(nPub, 'POST', '/api/public/quote/respond', nb, { 'x-offerte-token': ntoken });
  const oa2 = await call(oPub, 'POST', '/api/public/quote/respond', ob, { 'x-offerte-token': otoken }), na2 = await call(nPub, 'POST', '/api/public/quote/respond', nb, { 'x-offerte-token': ntoken });
  console.log(kind, 'invalid', oi.status, ni.status, '| respond', brief(oa), '\n   ', brief(na), '| again', oa2.status, na2.status);
  const os = await one("select status||'|'||coalesce(total_incl,0) from aquatech.quotes where id=$1", [oid]);
  const ns = await one("select status||'|'||total_cents from hub.quotes where id=$1", [nid]);
  const owo = await one("select count(*) from aquatech.work_orders where quote_id=$1", [oid]), nwo = await one("select count(*) from hub.work_orders where quote_id=$1", [nid]);
  const oinv = await one("select count(*)||'/'||coalesce(sum(total),0) from aquatech.invoices where (data->'deposit'->>'quoteId')=$1", [oid]), ninv = await one("select count(*)||'/'||coalesce(sum(total_cents),0) from hub.invoices where quote_id=$1", [nid]);
  console.log(kind, 'state', os, ns, 'wo', owo, nwo, 'deposit inv', oinv, ninv);
  return { oid, nid, os, ns, owo, nwo, oinv, ninv, oa, na, oa2, na2, oi, ni };
}
const a = await run('akkoord'); const r = await run('afgewezen');
await close();
