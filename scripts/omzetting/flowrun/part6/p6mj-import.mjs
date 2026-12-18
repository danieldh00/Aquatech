// Part 6 O164: customer import from Excel on both apps. Old takes {headers, rows} (the browser reads the xlsx), new takes the
// xlsx itself (multipart). Same rows: preview counts, 409 on errors, apply with skipErrors, second run = unchanged. Sandbox only.
import fs from 'fs';
import { oldAs, newAs } from '../lib/login.mjs';
import { all, close } from '../lib/db.mjs';
// The xlsx comes from openpyxl (python3 -c in p6mj-import.md): /tmp/flowrun/p6mj-klanten.xlsx, same four rows as below.
const headers = ['Naam', 'E-mail', 'Telefoon', 'Betaaltermijn (dagen)', 'Documenttaal', 'Klantgroep'];
const rows = [
  ['P6mj Alfa', 'alfa@p6mj.test', '0612345678', 30, 'en', 'particulier'],
  ['P6mj Beta', 'beta@p6mj.test', '', '', 'nl', ''],
  ['P6mj Fout', 'geen-mailadres', '', '', '', ''],
  ['P6mj Alfa dubbel', 'alfa@p6mj.test', '', '', '', ''],
];
const bytes = fs.readFileSync('/tmp/flowrun/p6mj-klanten.xlsx');
const [oldA, newA] = [await oldAs('beheerder'), await newAs('beheerder')];
const newForm = async (apply, skip) => {
  const form = new FormData();
  form.append('file', new Blob([bytes], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), 'klanten.xlsx');
  if (apply) form.append('apply', '1');
  if (skip) form.append('skip_errors', '1');
  const cookie = [...newA.jar].map(([k, v]) => `${k}=${v}`).join('; ');
  const response = await fetch('http://127.0.0.1:8000/api/customers/import', { method: 'POST', body: form, headers: { cookie, accept: 'application/json', origin: 'http://localhost:5173', referer: 'http://localhost:5173/', 'x-xsrf-token': decodeURIComponent(newA.jar.get('XSRF-TOKEN') || '') } });
  return { status: response.status, json: await response.json().catch(() => null) };
};
const oldBody = (apply, skip) => ({ headers, rows, ...(apply ? { apply: true } : {}), ...(skip ? { skipErrors: true } : {}) });
const brief = (x) => `${x.status} ${JSON.stringify(x.json).slice(0, 420)}`;
const oldPreview = await oldA.call('POST', '/api/customers/import', oldBody(false)); const newPreview = await newForm(false);
console.log('preview old', brief(oldPreview)); console.log('preview new', brief(newPreview));
const oldRefuse = await oldA.call('POST', '/api/customers/import', oldBody(true)); const newRefuse = await newForm(true);
console.log('apply w/ errors', oldRefuse.status, newRefuse.status);
const oldApply = await oldA.call('POST', '/api/customers/import', oldBody(true, true)); const newApply = await newForm(true, true);
console.log('apply old', brief(oldApply)); console.log('apply new', brief(newApply));
const oldAgain = await oldA.call('POST', '/api/customers/import', oldBody(true, true)); const newAgain = await newForm(true, true);
console.log('again old', brief(oldAgain)); console.log('again new', brief(newAgain));
const stored = [await all("select display_name, email, payment_days, document_language from aquatech.users where display_name like 'P6mj%' order by 1").catch((e) => String(e)), await all("select name, email, payment_days, document_language from hub.customers where name like 'P6mj%' order by 1").catch((e) => String(e))];
console.log(JSON.stringify(stored));
await close();
