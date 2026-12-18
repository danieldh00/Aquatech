// Part 5 C1: document settings with effect, through the invoice PDF of a finalized invoice on both apps:
// quoteProfile (company name), invoicing (footer, payment text), documentLayout (footer text, font), plus paymentDays on a new concept invoice.
import { both, verdict, save, short, pdfText } from './p5.mjs';
import { one, close } from '../lib/db.mjs';
const { o, n } = await both();
const INVOICE = 'be9b4de4-8ced-49db-93fb-0bbff7b9eb3a';
const oldCur = (await o('GET', '/api/admin/settings')).json.settings;
const newInv = (await n('GET', '/api/invoices/settings')).json;
const MARK = { name: 'Pariteit Testbedrijf BV', footer: 'PARITEITVOET zin', payText: 'PARITEITBETAAL binnen {dagen} dagen {iban}' };

// 1 old
const oi = { ...oldCur.invoicing.value, paymentDays: 30, footer: MARK.footer, paymentText: MARK.payText };
const oq = { ...oldCur.quoteProfile.value, companyName: MARK.name };
const r1 = await o('PUT', '/api/admin/settings', { invoicing: oi, quoteProfile: oq });
// 1 new
const ns = { ...newInv.settings, payment_days: 30, footer: MARK.footer, payment_text: MARK.payText };
const np = { ...newInv.profile, company_name: MARK.name };
const r2 = await n('PUT', '/api/invoices/settings', { settings: ns, profile: np });
console.log('settings put', r1.status, r2.status, short(r2.json?.errors));
const pdfO = pdfText((await o('GET', `/api/invoices/${INVOICE}/pdf`)).buf), pdfN = pdfText((await n('GET', `/api/invoices/${INVOICE}/pdf`)).buf);
const has = (t, s) => t.includes(s);
const eff = (s) => [has(pdfO, s), has(pdfN, s)];
console.log('companyName', eff(MARK.name), 'footer', eff(MARK.footer), 'payText', eff('PARITEITBETAAL'));
// final invoice stores payment text? (snapshot) so footer/payment text may not change on an old finalized invoice; record result as is
// paymentDays: concept invoice from a work order
const wo = await one("select w.id::text from aquatech.work_orders w where not exists(select 1 from aquatech.invoices i where i.work_order_id=w.id) and not exists(select 1 from hub.invoices i where i.work_order_id=w.id) and exists(select 1 from hub.work_orders h where h.id=w.id) order by w.number limit 1");
let due = null;
if (wo) {
  const c1 = await o('POST', '/api/invoices', { workOrderId: wo }), c2 = await n('POST', `/api/workorders/${wo}/invoice`, {});
  const oid = (c1.json?.invoice ?? c1.json)?.id, nid = c2.json?.invoice_id ?? (c2.json?.data ?? c2.json)?.id;
  const od = await one('select (data->>\'dueDate\')::text||\'|\'||(data->>\'invoiceDate\') from aquatech.invoices where id=$1', [oid]) ?? await one('select due_date::text from aquatech.invoices where id=$1', [oid]);
  const nd = await one('select (due_date - invoice_date)::text||\'|\'||payment_days from hub.invoices where id=$1', [nid]);
  const odd = await one('select (due_date::date - invoice_date::date)::text from aquatech.invoices where id=$1', [oid]);
  due = { c: [c1.status, c2.status], old: od, oldDiff: odd, new: nd };
}
console.log('due', JSON.stringify(due));
// restore
await o('PUT', '/api/admin/settings', { invoicing: oldCur.invoicing.value, quoteProfile: oldCur.quoteProfile.value });
await n('PUT', '/api/invoices/settings', { settings: newInv.settings, profile: newInv.profile });
console.log('--- pdf excerpts'); console.log(pdfO.split('\n').filter((l) => /Pariteit|PARITEIT|AquaTech/i.test(l)).slice(0, 6).join('\n')); console.log('--'); console.log(pdfN.split('\n').filter((l) => /Pariteit|PARITEIT|AquaTech/i.test(l)).slice(0, 6).join('\n'));
await close(); process.exit(0);
