// Compare one old response with one new response: status, record count and value recall.
import { execFileSync } from 'child_process';
import fs from 'fs';
const ISO = /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/;
function norm(v) {
  if (v === null || v === undefined || typeof v === 'boolean') return [];
  if (typeof v === 'number') { if (Math.abs(v) <= 1) return []; return [v.toFixed(2), (v * 100).toFixed(2), (v / 100).toFixed(2)]; }
  let s = String(v).trim();
  if (s.length < 3) return [];
  if (ISO.test(s)) { const d = new Date(s.replace(' ', 'T')); if (!isNaN(d)) return ['t' + d.toISOString().slice(0, 16)]; }
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return ['d' + s];
  if (/^-?\d+(\.\d+)?$/.test(s)) return norm(Number(s));
  return [s.toLowerCase().replace(/\s+/g, ' ')];
}
function leaves(x, out = []) {
  if (Array.isArray(x)) x.forEach((y) => leaves(y, out));
  else if (x && typeof x === 'object') Object.values(x).forEach((y) => leaves(y, out));
  else out.push(x);
  return out;
}
export function valueSet(json, isNew) {
  const s = new Set();
  for (const leaf of leaves(json)) { const n = norm(leaf); if (!n.length) continue; if (isNew) n.forEach((x) => s.add(x)); else s.add(n[0]); }
  return s;
}
export function largestArray(x) {
  let best = -1;
  (function walk(y, depth) { if (depth > 3) return; if (Array.isArray(y)) { best = Math.max(best, y.length); y.forEach((z) => walk(z, depth + 1)); } else if (y && typeof y === 'object') Object.values(y).forEach((z) => walk(z, depth + 1)); })(x, 0);
  return best;
}
export function textOf(res) {
  const ct = res.ct || '';
  const tmp = '/tmp/parity-bin';
  if (ct.includes('pdf') || res.buf.slice(0, 4).toString() === '%PDF') { fs.writeFileSync(tmp, res.buf); try { return execFileSync('pdftotext', ['-layout', tmp, '-'], { encoding: 'utf8' }); } catch { return ''; } }
  if (ct.includes('spreadsheet') || res.buf.slice(0, 2).toString() === 'PK') {
    fs.writeFileSync(tmp + '.xlsx', res.buf);
    try { return execFileSync('python3', ['-I', '-c', 'import openpyxl,sys\nwb=openpyxl.load_workbook(sys.argv[1],data_only=True)\nfor ws in wb:\n print("#SHEET",ws.title)\n for r in ws.iter_rows(values_only=True): print("\\t".join("" if c is None else str(c) for c in r))', tmp + '.xlsx'], { encoding: 'utf8' }); } catch { return ''; }
  }
  return res.buf.toString('utf8');
}
function tokens(text, isNew) {
  const s = new Set();
  for (let t of text.split(/[\s\t|;]+/)) {
    t = t.replace(/^[(€"']+|[)"',.:]+$/g, '');
    if (t.length < 3) continue;
    const num = t.replace(/\./g, '').replace(',', '.');
    if (/^-?\d+(\.\d+)?$/.test(num) && /\d[.,]\d/.test(t)) { const n = Number(num); s.add(n.toFixed(2)); if (isNew) { s.add((n * 100).toFixed(2)); s.add((n / 100).toFixed(2)); } continue; }
    if (/^-?\d+(\.\d+)?$/.test(t)) { const n = Number(t); s.add(n.toFixed(2)); if (isNew) { s.add((n * 100).toFixed(2)); s.add((n / 100).toFixed(2)); } continue; }
    s.add(t.toLowerCase());
  }
  return s;
}
export function compare(oldRes, newRes) {
  const out = { oldStatus: oldRes.status, newStatus: newRes.status, oldType: (oldRes.ct || '').split(';')[0], newType: (newRes.ct || '').split(';')[0] };
  const ok = (st) => st >= 200 && st < 400;
  if (!ok(oldRes.status) && !ok(newRes.status)) { out.result = 'same'; out.note = 'both refuse (' + oldRes.status + '/' + newRes.status + ')'; return out; }
  if (ok(oldRes.status) && !ok(newRes.status)) { out.result = newRes.status === 404 ? 'missing' : 'different'; out.note = 'new ' + newRes.status + ': ' + (newRes.json?.message || newRes.buf.toString().slice(0, 120)); return out; }
  if (!ok(oldRes.status) && ok(newRes.status)) { out.result = 'different'; out.note = 'old ' + oldRes.status + ' new ' + newRes.status; return out; }
  let a, b;
  if (oldRes.json && newRes.json) {
    a = valueSet(oldRes.json, false); b = valueSet(newRes.json, true);
    out.oldCount = largestArray(oldRes.json); out.newCount = largestArray(newRes.json);
  } else {
    const ta = textOf(oldRes), tb = textOf(newRes);
    a = tokens(ta, false); b = tokens(tb, true);
    out.oldBytes = oldRes.buf.length; out.newBytes = newRes.buf.length;
  }
  const hit = [...a].filter((x) => b.has(x));
  out.recall = a.size ? hit.length / a.size : 1;
  out.missingSample = [...a].filter((x) => !b.has(x)).slice(0, 8).join(' | ');
  const countOk = out.oldCount === undefined || out.oldCount < 0 || out.newCount >= out.oldCount;
  out.result = out.recall >= 0.8 && countOk ? 'same' : 'different';
  out.note = `recall ${(out.recall * 100).toFixed(0)}% of ${a.size} values` + (out.oldCount >= 0 ? `, rows ${out.oldCount}/${out.newCount}` : '');
  return out;
}
