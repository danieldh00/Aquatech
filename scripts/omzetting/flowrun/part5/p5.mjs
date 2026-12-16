// Helpers for the part 5 settings-with-effect flow: paced calls with a 429 retry, verdict recording.
import fs from 'fs';
import { oldAs, newAs } from './login.mjs';
export const OUT = '/tmp/flowrun/part5';
fs.mkdirSync(OUT, { recursive: true });
export const verdicts = {};
/** Records a verdict for an inventory row (last one written wins unless `keep` is set). */
export function verdict(id, kind, evidence, tak = '') { verdicts[id] = [kind, String(evidence).slice(0, 250), tak]; }
/** Call with one retry after 61 s on 429. */
export function paced(client) {
  return async (method, path, body) => {
    let r = await client.call(method, path, body);
    if (r.status === 429) { await new Promise((res) => setTimeout(res, 61000)); r = await client.call(method, path, body); }
    return r;
  };
}
export async function both() {
  const o = await oldAs('beheerder'), n = await newAs('beheerder');
  return { o: paced(o), n: paced(n), oRaw: o, nRaw: n };
}
export const short = (v) => JSON.stringify(v)?.slice(0, 160);
export function save(name) {
  const file = `${OUT}/${name}`;
  const prev = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file)) : {};
  fs.writeFileSync(file, JSON.stringify({ ...prev, ...verdicts }, null, 1));
}
import { execFileSync } from 'child_process';
/** Text of a PDF buffer via pdftotext. */
export function pdfText(buf) {
  const file = `/tmp/p5-${process.pid}-${Math.random().toString(36).slice(2)}.pdf`;
  fs.writeFileSync(file, buf);
  try { return execFileSync('pdftotext', ['-layout', file, '-'], { encoding: 'utf8' }); } finally { fs.unlinkSync(file); }
}
