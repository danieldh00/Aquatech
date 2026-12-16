// Valid small PNG bytes for upload tests.
import zlib from 'zlib';
export function pngBytes(w = 40, h = 40) {
  const t = []; for (let i = 0; i < 256; i++) { let c = i; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[i] = c >>> 0; }
  const crc = (b) => { let r = 0xffffffff; for (const x of b) r = t[(r ^ x) & 255] ^ (r >>> 8); return (r ^ 0xffffffff) >>> 0; };
  const chunk = (ty, d) => { const l = Buffer.alloc(4); l.writeUInt32BE(d.length); const td = Buffer.concat([Buffer.from(ty), d]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([l, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h); for (let i = 0; i < raw.length; i++) raw[i] = (i * 37) & 255;
  return Buffer.concat([Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]), chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}
/** Multipart POST with the cookie jar of a client (new app). */
export async function multipart(c, base, path, fields, files) {
  const form = new FormData();
  for (const [k, v] of Object.entries(fields)) form.append(k, String(v));
  for (const [k, buf] of Object.entries(files)) form.append(k, new Blob([buf], { type: 'image/png' }), k + '.png');
  const jar = c.jar; const cookie = [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
  const h = { accept: 'application/json', cookie, origin: 'http://localhost:5173', referer: 'http://localhost:5173/', 'sec-fetch-site': 'same-origin' };
  if (jar.has('XSRF-TOKEN')) h['x-xsrf-token'] = decodeURIComponent(jar.get('XSRF-TOKEN'));
  const r = await fetch(base + path, { method: 'POST', headers: h, body: form });
  const text = await r.text(); let json = null; try { json = JSON.parse(text); } catch {}
  return { status: r.status, json, buf: Buffer.from(text) };
}
