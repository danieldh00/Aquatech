// Part 6 S111: accounting export of final invoices (GET /api/invoices/export) on both apps: same invoices, same rows, mark exported.
import { oldAs, newAs } from '../lib/login.mjs';
import { close } from '../lib/db.mjs';
const [o, n] = [await oldAs('beheerder'), await newAs('beheerder')];
const oe = await o.call('GET', '/api/invoices/export'), ne = await n.call('GET', '/api/invoices/export?from=2026-01-01&to=2026-12-31');
console.log('old', oe.status, oe.ct, JSON.stringify(oe.json).slice(0, 700));
console.log('new', ne.status, ne.ct, ne.json ? JSON.stringify(ne.json).slice(0, 700) : ne.buf.length + ' bytes ' + ne.buf.slice(0, 4).toString('hex'));
await close();
