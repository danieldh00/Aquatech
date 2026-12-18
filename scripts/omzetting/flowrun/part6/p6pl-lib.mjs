// Part 6 planner/profile/security helpers: verdict recorder (own results file), 429-retrying call, status classes.
import fs from 'fs';
export const OUT = '/tmp/flowrun/p6pl';
fs.mkdirSync(OUT, { recursive: true });
const rank = { different: 4, open: 3, present: 2, 'by design': 1, same: 0 };
const parts = {};
/** Records a verdict part for a row id; the worst part wins, evidence of all parts is joined. */
export function put(id, verdict, evidence, tak = '') {
  console.log('PUT', id, verdict, String(evidence).slice(0, 260));
  (parts[id] ||= []).push([verdict, String(evidence), tak]);
  const list = [...parts[id]].sort((left, right) => rank[right[0]] - rank[left[0]]);
  const file = `${OUT}/results.json`;
  const all = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file)) : {};
  all[id] = [list[0][0], list.map((x) => (x[0] === list[0][0] ? '' : `[${x[0]}] `) + x[1]).join(' | ').slice(0, 320), list.find((x) => x[2])?.[2] || ''];
  fs.writeFileSync(file, JSON.stringify(all, null, 1));
}
/** Calls with one retry after a 429. */
export async function call(c, method, path, body, headers) {
  let r = await c.call(method, path, body, headers);
  if (r.status === 429) { await new Promise((x) => setTimeout(x, 61000)); r = await c.call(method, path, body, headers); }
  return r;
}
export const cls = (s) => (s >= 200 && s < 300 ? 'ok' : s === 401 ? 'deny' : s === 403 ? 'deny' : s === 404 ? 'nf' : s === 409 ? 'conflict' : s === 400 || s === 422 ? 'refuse' : s >= 500 ? '5xx' : String(s));
export const snip = (r, n = 140) => (r.buf ? r.buf.toString().replace(/\s+/g, ' ').slice(0, n) : '');
