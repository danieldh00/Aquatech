// Minimal cookie-keeping HTTP client for both apps.
export function client(base, extraHeaders = {}) {
  const jar = new Map();
  const cookie = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
  let last = 0;
  async function call(method, path, body, headers = {}) {
    if (base.includes(':8000')) { const wait = last + 1100 - Date.now(); if (wait > 0) await new Promise((r) => setTimeout(r, wait)); last = Date.now(); }
    const h = { 'sec-fetch-site': 'same-origin', origin: new URL(base).origin, referer: base + '/', accept: 'application/json', cookie: cookie(), ...extraHeaders, ...headers };
    if (jar.has('XSRF-TOKEN')) h['x-xsrf-token'] = decodeURIComponent(jar.get('XSRF-TOKEN'));
    let payload;
    if (body !== undefined) { h['content-type'] = 'application/json'; payload = JSON.stringify(body); }
    const t0 = Date.now();
    const r = await fetch(base + path, { method, headers: h, body: payload, redirect: 'manual' });
    for (const c of r.headers.getSetCookie?.() || []) { const kv = c.split(';')[0]; const i = kv.indexOf('='); jar.set(kv.slice(0, i), kv.slice(i + 1)); }
    const ct = r.headers.get('content-type') || '';
    const buf = Buffer.from(await r.arrayBuffer());
    let json = null; if (ct.includes('json')) { try { json = JSON.parse(buf.toString()); } catch {} }
    return { status: r.status, ct, json, buf, ms: Date.now() - t0, headers: r.headers };
  }
  return { call, jar };
}
