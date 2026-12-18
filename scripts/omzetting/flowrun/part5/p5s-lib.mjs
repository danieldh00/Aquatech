// Sales part-5 helpers: verdict recorder, brief printer, 429-retrying call.
import fs from 'fs';
export const OUT = '/tmp/flowrun/part5/sales.json';
export function verdict(id, v, ev, tak = '') {
  const cur = fs.existsSync(OUT) ? JSON.parse(fs.readFileSync(OUT)) : {};
  const prev = cur[id];
  if (prev && prev[0] === 'different' && v !== 'different') cur[id] = [prev[0], (prev[1] + ' | ' + v + ': ' + ev).slice(0, 250), prev[2]];
  else cur[id] = [v, String(ev).slice(0, 250), tak];
  fs.writeFileSync(OUT, JSON.stringify(cur, null, 1));
  console.log(id, v, String(ev).slice(0, 170));
}
export const brief = (r) => `${r.status} ${r.json ? JSON.stringify(r.json).slice(0, 230) : r.buf.toString().slice(0, 120)}`;
export async function call(c, method, path, body, headers) {
  let r = await c.call(method, path, body, headers);
  if (r.status === 429) { await new Promise((x) => setTimeout(x, 61000)); r = await c.call(method, path, body, headers); }
  return r;
}
export const cls = (s) => (s >= 200 && s < 300 ? '2xx' : s === 401 || s === 403 ? 'denied' : s === 404 ? '404' : s >= 400 && s < 500 ? '4xx' : s >= 500 ? '5xx' : String(s));
