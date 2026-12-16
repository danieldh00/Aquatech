// Shared helpers for the webshop-kern part-5 scripts: paired calls and a results file.
import fs from 'fs';
import { oldAs, newAs } from '../lib/login.mjs';
export const OUT = '/tmp/flowrun/part5';
fs.mkdirSync(OUT, { recursive: true });
export const results = {};
const rank = { different: 4, open: 3, present: 2, 'by design': 1, same: 0 };
const parts = {};
export function put(id, verdict, evidence, tak = '') {
  console.log('PUT', id, verdict, String(evidence).slice(0, 300));
  (parts[id] ||= []).push([verdict, String(evidence), tak]);
  const list = [...parts[id]].sort((left, right) => rank[right[0]] - rank[left[0]]);
  results[id] = [list[0][0], list.map((x) => (x[0] === list[0][0] ? '' : `[${x[0]}] `) + x[1]).join(' | ').slice(0, 250), list.find((x) => x[2])?.[2] || ''];
}
export function save(name) {
  const file = `${OUT}/${name}.json`;
  const prev = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file)) : {};
  fs.writeFileSync(file, JSON.stringify({ ...prev, ...results }, null, 1));
}
export async function apps(oldRole = 'beheerder', newRole = 'beheerder') { return { o: await oldAs(oldRole), n: await newAs(newRole) }; }
export async function retry(c, m, p, b) {
  let r = await c.call(m, p, b);
  if (r.status === 429) { await new Promise((x) => setTimeout(x, 61000)); r = await c.call(m, p, b); }
  return r;
}
export const cls = (s) => (s >= 200 && s < 300 ? 'ok' : s === 401 ? 'unauth' : s === 403 ? 'deny' : s === 404 ? 'nf' : s === 409 ? 'conflict' : s === 400 || s === 422 ? 'refuse' : s >= 500 ? '5xx' : String(s));
export const snip = (r, n = 120) => (r.buf ? r.buf.toString().replace(/\s+/g, ' ').slice(0, n) : '');
