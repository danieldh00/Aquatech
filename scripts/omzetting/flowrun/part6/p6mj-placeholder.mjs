// Part 6 TAK-0110 recheck + quote mail on the new app: fresh quote, draft text sent back unchanged, then the mail in the Laravel log
// must contain the real link and not the placeholder. Also the follow-up mail text and invoice mail placeholders ({betaallink} etc).
import fs from 'fs';
import { newAs } from '../lib/login.mjs';
const n = await newAs('beheerder');
const q = await n.call('POST', '/api/quotes', { title: 'p6mj placeholder', customer: { name: 'P6mj Placeholder', email: 'p6mj-ph@voorbeeld.test', address: '' }, lines: [{ description: 'Sproeier', quantity: '1', unit: 'st', unit_price_cents: 1000, vat_rate: 21, section: 'materiaal' }] });
console.log('create', q.status, q.json?.id, q.json?.message || '');
const id = q.json?.id;
const draft = await n.call('GET', `/api/quotes/${id}/mail`);
console.log('draft', draft.status, JSON.stringify(draft.json).slice(0, 500));
const sent = await n.call('POST', `/api/quotes/${id}/send`, { to: 'p6mj-ph@voorbeeld.test', subject: draft.json.subject, text: draft.json.text });
console.log('send', sent.status, JSON.stringify(sent.json).slice(0, 200));
await new Promise((r) => setTimeout(r, 4000));
const log = fs.readFileSync('/home/user/Aquatech/backend/storage/logs/laravel.log', 'utf8');
const at = log.lastIndexOf('p6mj-ph@voorbeeld.test');
const chunk = log.slice(Math.max(0, at - 200), at + 3500);
console.log('placeholder in sent mail:', /de link wordt bij het versturen gemaakt/.test(chunk), '| real link present:', /offerte\/[A-Za-z0-9_-]{10,}|#t=|\/offerte/.test(chunk));
console.log(chunk.replace(/=\r?\n/g, '').slice(0, 1400));
