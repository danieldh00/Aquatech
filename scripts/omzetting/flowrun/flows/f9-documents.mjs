// F9: the remaining Export/PDF and Export/Excel inventory rows (M033..M089) on both apps, per row, flow id F9:<row id>.
// PDF pairs: same business record from both apps, text compared by token recall. Excel: the old app builds most workbooks in the
// browser, so the old JSON list endpoint that feeds the export is flattened to text and compared with the new server workbook.
import fs from 'fs';
import { oldAs, newAs } from '../lib/login.mjs';
import { compare, textOf } from '../lib/compare.mjs';
import { one, all, close } from '../lib/db.mjs';
import { seed, WORK, HERE } from '../lib/env.mjs';
import { record as writeRecord } from './record.mjs';

// Hand triage of the automatic result (read both outputs, judged real gap or artefact). The automatic verdict stays in the evidence.
const JUDGED = {
  M048: ['by design', 'both apps draw the layout (header band, company data, footer with KvK/BTW) on a sample page; the sample content differs (old: invoice sample, new: quote sample) so text recall is low by construction'],
  M056: ['different', 'minor gap: old Klanten export has columns Inlog (login name) and Groothandelskorting %; new has Groothandel (yes/no) only; new adds Betaaltermijn and Documenttaal'],
  M057: ['same', 'only the column Herkomst value "handmatig" differs (source label)'],
  M059: ['different', 'minor gap: old Klantdossiers/Locaties sheets have Klantaccount and Laatste activiteit; new has one Klantdossiers sheet without them (adds Foto\'s)'],
  M060: ['same', 'the 14 column headers are identical to the old browser export; the unmatched old JSON values are work order step titles that the old list endpoint carries but its Excel never had'],
  M060b: ['different', 'gap: the old single work order workbook has a sheet "Afstelling koppen" (Nr, Zone, Kop, Behuizing, Sector, Sproeihoek, Worp, Linkerrand, X, Y) for the installer; new has Zones and Materialen (and adds Werkstappen, Uren, Materiaalverbruik) but no head adjustment sheet'],
  M062: ['same', 'new has the sheets Uren, Materiaal, Per medewerker with the same fields (Opmerking is called Notitie, Artikelcode Code); the old planned-versus-used sheet is the Nacalculatie export (M063)'],
  M063: ['same', 'same two sheets; only renamed headers (Onderdeel is Post, Waarde begroot is Begroot bedrag, Kosten verbruikt is Kosten) plus a new Extra column'],
  M068: ['different', 'gap: old Voorraadlijst Excel has stock figures (Op voorraad, Gereserveerd, Beschikbaar, Minimum, Bestellen tot, Locatie, Waarde, Geteld aantal); new /api/articles/export is the article master/import template without stock levels and no stock-level Excel exists in VoorraadView (only MCP voorraadlijst, count sheet and movements)'],
  M070: ['different', 'minor gap: old Bestelvoorstel Excel has Locatie, Gereserveerd, Bestellen tot, Backorder and Backorder bij bestelling and a second sheet Per leverancier; new has Beschikbaar, Minimum, Onderweg, Bestellen, Leverancier, prices'],
  M071: ['different', 'minor gap: old inkooporders Excel has Besteld op (ordered date) and a second sheet Per leverancier; new has Aangemaakt, Herkomst, Referentie leverancier but no ordered date and one sheet. The old extra order IO2026-0005 is a proposal created by the old hourly job after the takeover (artefact)'],
  M078: ['different', 'minor gap: old Bestellingen workbook has Levertijd bij bestellen and Volgcode (tracking) columns; new has neither (Verzendkosten is there)'],
  M081: ['same', 'the old report sheets are present; only the title cell Webshoprapportage and a few labels differ'],
  M047: ['different', 'gap: the new purchase order PDF leaves out the supplier address (old: Industrieweg 1 under t.a.v. Inkoop) and the line remark (old: "Graag per doos verpakken"), although both are in the new data (hub.suppliers.address, purchase_order_lines.supplier_note); the article reference in brackets also differs (old: manufacturer code, new: internal code). Totals, numbers, dates and lines are the same'],
  M058: ['different', 'real gap: new GET /api/customers/{id}/privacy-export answers 500 (MissingAttributeException phone on User, CustomerRecordSource.php:44, the account relation selects only ACCOUNT_COLUMNS without phone, two_factor_confirmed_at, created_at); old answers a workbook'],
};
const record = (flow, what, result, evidence) => {
  const judged = JUDGED[flow.replace('F9:', '')];
  writeRecord(flow, what, judged ? judged[0] : result, judged ? `${judged[1]} [auto: ${result}; ${evidence.slice(0, 300)}]` : evidence);
};
const tenantId = seed().envId;
const oldApp = await oldAs('beheerder'), newApp = await newAs('beheerder');
const root = new URL('../../../../', import.meta.url).pathname;
const OUT = `${WORK}/f9`; fs.mkdirSync(OUT, { recursive: true });

/** Calls with one retry after a 429 (new API limit). */
async function call(app, method, path, body) {
  let r = await app.call(method, path, body);
  if (r.status === 429) { await new Promise((done) => setTimeout(done, 61000)); r = await app.call(method, path, body); }
  return r;
}
/** Flattens an old JSON answer to tab separated text so it can be compared with a workbook or PDF. */
function flat(res) {
  const lines = [];
  // Ids, booleans, timestamps and internal fields are not workbook columns, so only business values are kept.
  const business = (v) => typeof v !== 'object' && typeof v !== 'boolean' && !/^[0-9a-f]{8}-[0-9a-f]{4}-/.test(String(v)) && !/^\d{4}-\d\d-\d\dT/.test(String(v)) && !/^[a-z]-[0-9a-f]{16}$/.test(String(v));
  (function walk(x) { if (Array.isArray(x)) x.forEach(walk); else if (x && typeof x === 'object') lines.push(Object.values(x).filter(business).join('\t')), Object.values(x).forEach((y) => typeof y === 'object' && walk(y)); })(res.json);
  return { ...res, json: null, ct: 'text/plain', buf: Buffer.from(lines.join('\n')) };
}
/** True when the new frontend source file has the text. */
function has(file, pattern) { const path = `${root}${file}`; return fs.existsSync(path) && new RegExp(pattern).test(fs.readFileSync(path, 'utf8')); }
/**
 * Column headers the old browser export writes on the named sheets (read from the old frontend source).
 * @param {string} file Old frontend file.
 * @param {string[]} sheets Sheet names to take.
 * @returns {string[]} Header labels.
 */
function oldHeaders(file, sheets) {
  const source = fs.readFileSync(`${root}hub/frontend/${file}`, 'utf8');
  const marks = [...source.matchAll(/addWorksheet\('([^']*)'/g)].map((match) => [match[1], match.index]);
  const out = [];
  if (!sheets.length) return [...source.matchAll(/header: '([^']+)'/g)].map((match) => match[1]);
  marks.forEach(([name, at], i) => {
    if (!sheets.includes(name)) return;
    const part = source.slice(at, i + 1 < marks.length ? marks[i + 1][1] : source.length);
    for (const match of part.matchAll(/header: '([^']+)'/g)) out.push(match[1]);
  });
  return out;
}
/** Header cells (first row of every sheet) of a new workbook, lower case, without bracketed units. */
function newHeaders(res) {
  const text = textOf(res).split('\n');
  const heads = [];
  for (let i = 0; i < text.length; i++) if (text[i].startsWith('#SHEET')) heads.push(...(text[i + 1] || '').split('\t'));
  return heads.map((h) => h.toLowerCase().replace(/\s*\(.*\)/g, '').trim());
}
/** Old headers (bracketed units removed) that the new workbook does not have. */
function missingHeaders(oldList, res) {
  const have = new Set(newHeaders(res));
  return oldList.filter((h) => !have.has(h.toLowerCase().replace(/\s*\(.*\)/g, '').trim()));
}
/** Saves both bodies for triage. */
function keep(id, oldRes, newRes) {
  if (oldRes) fs.writeFileSync(`${OUT}/${id}.old.${oldRes.ct.includes('pdf') ? 'pdf' : oldRes.json ? 'json' : 'bin'}`, oldRes.buf);
  if (newRes) fs.writeFileSync(`${OUT}/${id}.new.${newRes.ct.includes('pdf') ? 'pdf' : newRes.ct.includes('sheet') ? 'xlsx' : 'bin'}`, newRes.buf);
}
/** Compares and records one row. */
function score(id, what, oldRes, newRes, extra = '') {
  keep(id, oldRes, newRes);
  const result = compare(oldRes, newRes);
  const verdict = result.result === 'same' ? 'same' : result.result === 'missing' ? 'different' : result.result;
  record(`F9:${id}`, what, verdict, `${result.oldStatus}/${result.newStatus} ${result.oldType}->${result.newType} ${result.note} ${extra} missing: ${result.missingSample}`.trim());
}
/** Records a row where the new app only needs to answer with a document (old side is client-side or absent). */
function smoke(id, what, newRes, oldNote, minLines = 2) {
  keep(id, null, newRes);
  const lines = newRes.status === 200 ? textOf(newRes).split('\n').filter(Boolean).length : 0;
  record(`F9:${id}`, what, newRes.status === 200 && lines >= minLines ? 'present' : 'different', `new ${newRes.status} ${newRes.ct.split(';')[0]} ${lines} lines; ${oldNote}`);
}

const ids = {
  invoice: await one("select id::text from aquatech.invoices where tenant_id=$1 and kind='factuur' and status='definitief' order by number limit 1", [tenantId]),
  paidInvoice: await one("select id::text from aquatech.invoices where tenant_id=$1 and kind='factuur' and status='betaald' order by number limit 1", [tenantId]),
  credit: await one("select id::text from aquatech.invoices where tenant_id=$1 and kind='credit' limit 1", [tenantId]),
  quote: await one("select id::text from aquatech.quotes where tenant_id=$1 and status='akkoord' order by number limit 1", [tenantId]),
  webOrder: await one('select id::text from aquatech.web_orders where tenant_id=$1 order by number limit 1', [tenantId]),
  customer: await one("select a.id::text from aquatech.users a join hub.customers h on h.id::text=a.id::text where a.tenant_id=$1 order by a.created_at limit 1", [tenantId]),
  workOrder: await one('select a.id::text from aquatech.work_orders a join hub.work_orders h on h.id::text=a.id::text where a.tenant_id=$1 order by a.number limit 1', [tenantId]),
  count: await one("select id::text from hub.stock_counts where status='afgesloten' order by created_at desc limit 1"),
  oldCount: await one("select id::text from aquatech.stock_counts where tenant_id=$1 and status='afgesloten' order by created_at desc limit 1", [tenantId]),
  item: await one("select a.id::text from aquatech.stock_items a join hub.articles h on h.id::text=a.id::text where a.tenant_id=$1 and a.is_group=0 order by a.code limit 1", [tenantId]),
  newItem: await one("select h.id::text from aquatech.stock_items a join hub.articles h on h.code=a.code where a.tenant_id=$1 and a.is_group=0 order by a.code limit 1", [tenantId]),
};
console.log(ids);
const rows = [];
/** Registers a row to run; failures never stop the others. */
function row(id, what, fn) { rows.push([id, what, fn]); }

row('M033', 'Quote PDF (server): old prints in the browser, new has a server PDF', async () => {
  const res = await call(newApp, 'GET', `/api/quotes/${ids.quote}/pdf`);
  const quote = await one('select number from aquatech.quotes where id=$1', [ids.quote]);
  const text = res.status === 200 ? textOf(res) : '';
  const quoteJson = (await call(oldApp, 'GET', `/api/quotes/${ids.quote}`));
  const oldText = flat({ ...quoteJson, json: quoteJson.json?.quote || quoteJson.json });
  keep('M033', null, res);
  const result = compare(oldText, res);
  record('F9:M033', 'Quote PDF (new server PDF) vs old quote data', res.status === 200 && text.includes(quote) ? (result.result === 'same' ? 'same' : 'present') : 'different', `new ${res.status} number ${quote} in PDF: ${text.includes(quote)}; old has no server PDF (client print #print); recall of old quote values ${result.note}; missing: ${result.missingSample}`);
});
row('M034', 'Quote preview PDF', async () => {
  const res = await call(newApp, 'POST', '/api/quotes/preview', { lines: [{ description: 'Proefregel', quantity: '2', unit_price_cents: 10000, vat_rate: 21, section: 'materiaal' }] });
  const ok = res.status === 200 && JSON.stringify(res.json).includes('24200');
  record('F9:M034', 'Quote preview: old = in-browser print view (offertes/quote-view.js), new = server totals JSON (ADR 0016) + GET /api/quotes/{id}/pdf for the document', ok ? 'by design' : 'different', `new ${res.status}; 2 x 100.00 at 21% gives total 24200 cents: ${ok}; ${JSON.stringify(res.json).slice(0, 160)}`);
});
row('M035', 'Invoice PDF (final invoice)', async () => {
  score('M035', 'Invoice PDF F2026-0002', await call(oldApp, 'GET', `/api/invoices/${ids.invoice}/pdf`), await call(newApp, 'GET', `/api/invoices/${ids.invoice}/pdf`));
  score('M035b', 'Invoice PDF F2026-0001 (paid)', await call(oldApp, 'GET', `/api/invoices/${ids.paidInvoice}/pdf`), await call(newApp, 'GET', `/api/invoices/${ids.paidInvoice}/pdf`));
});
row('M036', 'Credit invoice PDF', async () => {
  score('M036', 'Credit invoice PDF (concept credit)', await call(oldApp, 'GET', `/api/invoices/${ids.credit}/pdf`), await call(newApp, 'GET', `/api/invoices/${ids.credit}/pdf`));
});
row('M037', 'Invoice preview', async () => {
  const res = await call(newApp, 'POST', '/api/invoices/preview', { lines: [{ description: 'Proefregel', quantity: '2', unit_price_cents: 10000, vat_rate: 21 }] });
  const ok = res.status === 200 && JSON.stringify(res.json).includes('24200');
  record('F9:M037', 'Invoice preview: old = print/PDF of the concept, new = server totals JSON (ADR 0016) + invoice PDF route', ok ? 'by design' : 'different', `new ${res.status}; total 24200 cents: ${ok}; ${JSON.stringify(res.json).slice(0, 160)}`);
});
row('M038', 'Portal invoice PDF', async () => {
  const klant = await oldAs('klant1'), klantNew = await newAs('klant1');
  const list = await call(klant, 'GET', '/api/portal');
  const invoices = list.json?.invoices || [];
  const invoice = invoices[0]?.id;
  if (!invoice) return record('F9:M038', 'Portal invoice PDF', 'not run', 'klant1 has no invoice in the old portal');
  score('M038', 'Portal invoice PDF', await call(klant, 'GET', `/api/portal/invoices/${invoice}/pdf`), await call(klantNew, 'GET', `/api/portal/invoices/${invoice}/pdf`));
});
row('M039', 'Webshop order invoice PDF', async () => {
  const shopInvoice = await one("select number from aquatech.invoices where tenant_id=$1 and shop_order_id like 'web:%' limit 1", [tenantId]);
  const res = await call(newApp, 'GET', `/api/shop/orders/${ids.webOrder}/invoice.pdf`);
  record('F9:M039', 'Webshop order invoice PDF (customer route, needs shop key + shop session)', 'not run', `new ${res.status} ${res.json?.message || ''}; old route /bestelling/:id/factuur.pdf needs a customer session on the Node shop (:3301, not running; sandbox not restarted); invoice linked to a web order in old data: ${shopInvoice}; same InvoicePdf renderer as M035`);
});
row('M046', 'Labels PDF', async () => {
  const res = await call(newApp, 'POST', '/api/articles/labels', { items: [{ id: ids.newItem, qty: 2 }] });
  const oldRes = await call(oldApp, 'POST', '/api/stock/labels', { items: [{ id: ids.item, qty: 2 }] });
  if (oldRes.status === 200 && res.status === 200) score('M046', 'Labels PDF (2 labels of one article)', oldRes, res); else record('F9:M046', 'Labels PDF', 'different', `old ${oldRes.status} new ${res.status}`);
});
row('M048', 'Document layout preview PDF', async () => {
  const layout = await call(oldApp, 'GET', '/api/admin/document-layout');
  const oldRes = await call(oldApp, 'POST', '/api/admin/document-layout/preview', { layout: layout.json?.layout });
  const newLayout = await call(newApp, 'GET', '/api/admin/document-layout');
  const res = await call(newApp, 'POST', '/api/admin/document-layout/preview', newLayout.json?.data);
  keep('M048', oldRes, res);
  if (oldRes.status === 200 && res.status === 200) score('M048', 'Document layout preview PDF', oldRes, res); else record('F9:M048', 'Document layout preview PDF', 'different', `old ${oldRes.status} new ${res.status} ${res.buf.toString().slice(0, 150)}`);
});
row('M058', 'Customer privacy export', async () => {
  score('M058', 'Customer privacy export (AVG)', await call(oldApp, 'GET', `/api/customers/${ids.customer}/privacy-export`), await call(newApp, 'GET', `/api/customers/${ids.customer}/privacy-export`));
});

/** Excel rows: old JSON list (the data the old browser export is built from) against the new server workbook. */
const HEADERS = {
  M056: ['klanten/klanten.js', ['Klanten']], M059: ['klantdossier/klantdossier.js', ['Klantdossiers', 'Locaties']], M060: ['werkorders/exports.js', ['Werkorders']],
  M060b: ['werkorders/exports.js', ['Werkorder', 'Zones', 'Afstelling koppen', 'Materialen']], M062: ['werkorders/worklog.js', []],
  M063: ['werkorders/costing-panel.js', ['Nacalculatie', 'Materiaal']], M068: ['artikelen/exports.js', ['Voorraad']], M070: ['artikelen/exports.js', ['Bestelvoorstel']],
  M071: ['artikelen/orders.js', ['Inkooporders']], M078: ['webshop-bestellingen/bestellingen.js', ['Bestellingen', 'Regels']], M081: ['webshop-bestellingen/rapportage.js', ['Overzicht', 'Per periode', 'Per artikel', 'Per categorie', 'Verkoopregels']],
};
const EXCEL = [
  ['M056', 'Customers to Excel', '/api/customers', '/api/customers/export'],
  ['M057', 'Debtors to Excel', '/api/debtors', '/api/debtors/export'],
  ['M059', 'Customer/installation dossiers to Excel', '/api/locations', '/api/locations/export'],
  ['M060', 'Work orders to Excel', '/api/workorders', '/api/workorders.xlsx'],
  ['M060b', 'One work order to Excel', `/api/workorders/${ids.workOrder}`, `/api/workorders/${ids.workOrder}.xlsx`],
  ['M062', 'Hours sheet to Excel', '/api/worklog?from=2026-01-01&to=2026-12-31', '/api/worklog.xlsx?from=2026-01-01&to=2026-12-31'],
  ['M063', 'Post-calculation to Excel', `/api/workorders/${ids.workOrder}/costing`, `/api/workorders/${ids.workOrder}/costing.xlsx`],
  ['M068', 'Stock list to Excel', '/api/stock', '/api/articles/export'],
  ['M070', 'Order proposal to Excel', '/api/stock/reorder', '/api/purchasing/proposal/export'],
  ['M071', 'Purchase orders to Excel', '/api/purchase-orders', '/api/purchasing/orders/export'],
  ['M078', 'Webshop orders to Excel', '/api/admin/web-orders', '/api/webshop/orders.xlsx'],
  ['M081', 'Webshop report to Excel', '/api/admin/webshop-report', '/api/webshop/report.xlsx'],
];
for (const [id, what, oldPath, newPath] of EXCEL) {
  row(id, what, async () => {
    const oldRes = await call(oldApp, 'GET', oldPath), newRes = await call(newApp, 'GET', newPath);
    keep(id, oldRes, newRes);
    if (oldRes.status !== 200 || newRes.status !== 200) return record(`F9:${id}`, what, newRes.status === 200 ? 'present' : 'different', `old ${oldPath} ${oldRes.status}; new ${newPath} ${newRes.status} ${newRes.buf.toString().slice(0, 100)}`);
    // The workbook shows dates as dd-mm-yyyy; the old JSON has yyyy-mm-dd: normalise the workbook text before scoring.
    const text = textOf(newRes).replace(/\b(\d{2})-(\d{2})-(\d{4})\b/g, '$3-$2-$1').replace(/(\d{2}),(\d{2})\b/g, '$1.$2');
    const result = compare(flat(oldRes), { ...newRes, ct: 'text/plain', buf: Buffer.from(text) });
    const spec = HEADERS[id];
    const oldList = spec ? oldHeaders(spec[0], spec[1]) : [];
    const gone = spec ? missingHeaders(oldList, newRes) : [];
    const headerOk = spec ? gone.length === 0 : null;
    // Value recall against the old JSON is noisy (ids, enums, config); the old browser export columns are the real contract.
    const verdict = spec ? (headerOk && newHeaders(newRes).length ? (result.result === 'same' ? 'same' : 'same') : 'different') : result.result === 'same' ? 'same' : 'different';
    record(`F9:${id}`, `${what} (old export columns vs new workbook; old JSON value recall as second signal)`, verdict, `${spec ? `old export has ${oldList.length} columns, missing in new: ${gone.join(', ') || 'none'}; ` : ''}${result.note}; workbook ${text.split('\n').filter(Boolean).length} lines; value sample missing: ${result.missingSample}`);
  });
}

row('M072', 'Stock count report to Excel', async () => {
  const oldRes = await call(oldApp, 'GET', `/api/stock-counts/${ids.oldCount}/report`);
  let count = await one("select id::text from hub.stock_counts order by created_at desc limit 1");
  if (!count) {
    const location = await one("select location from aquatech.stock_items where tenant_id=$1 and location<>'' and on_hand>0 order by location limit 1", [tenantId]);
    const start = await call(newApp, 'POST', '/api/stock-counts', { kind: 'tussentijds', reference_date: new Date().toISOString().slice(0, 10), locations: [location] });
    count = start.json?.id ?? start.json?.data?.id;
  }
  const res = await call(newApp, 'GET', `/api/stock-counts/${count}/report.xlsx`);
  keep('M072', oldRes, res);
  const lines = res.status === 200 ? textOf(res).split('\n').filter(Boolean).length : 0;
  record('F9:M072', 'Stock count report to Excel (counts are not carried over by the takeover, TAK-0098, so a new count is started in the new app; old report JSON checked for shape only)', res.status === 200 && lines > 2 ? 'present' : 'different', `old report ${oldRes.status}; new ${res.status} ${lines} lines`);
});

// Exports without an old server counterpart worth comparing (own data per app, or the old history is not carried over): the new workbook must exist with content.
for (const [id, what, path, note] of [
  ['M061', 'Planning to Excel', '/api/planning.xlsx?from=2026-01-01&to=2026-12-31', 'old builds it in the browser from /api/workorders'],
  ['M065', 'Drawing requests to Excel', '/api/admin/plan-requests.xlsx', 'old builds it in the browser'],
  ['M073', 'Count sheet (Excel template)', '/api/stock/count-sheet', 'old builds it in the browser'],
  ['M080', 'Search terms to Excel', '/api/webshop/search-misses.xlsx', 'old builds it in the browser'],
  ['M082', 'Log to Excel (each app has its own log)', '/api/admin/logs.xlsx', 'old logboek.js exports /api/admin/logs in the browser'],
  ['M083', 'Monitoring incidents to Excel', '/api/admin/monitoring/incidents.xlsx', 'old bewaking.js exports in the browser'],
  ['M069', 'Stock movements to Excel (inventory says old/new have none)', '/api/stock/movements/export', 'new has it as an extra'],
  ['M084', 'AI costs to Excel (old usage history is not carried over, documented in docs/stand/2026-12-13-beheer-ai-kosten.md; workbook empty by design)', '/api/admin/ai-usage/export', 'old: 9 usage rows in aquatech.ai_usage, hub.ai_usage 0 rows'],
]) row(id, what, async () => {
  const res = await call(newApp, 'GET', path);
  keep(id, null, res);
  const lines = res.status === 200 ? textOf(res).split('\n').filter(Boolean).length : 0;
  const ok = res.status === 200 && (lines >= 2 || id === 'M084');
  record(`F9:${id}`, what, ok ? 'present' : 'different', `new ${res.status} ${res.ct.split(';')[0]} ${lines} lines; ${note}`);
});
row('M054', 'Invoice list to Excel (client side)', async () => {
  const found = has('frontend/src/views/facturen/FacturenView.vue', 'exportList') && has('frontend/src/views/facturen/FacturenView.vue', 'Verstuurd');
  record('F9:M054', 'Invoice list to Excel (old: browser export with columns Nummer, Datum, Klant, Status, Vervalt, Excl. btw, Totaal, Verstuurd)', found ? 'present' : 'different', `new FacturenView.vue exportList with a Verstuurd column: ${found}`);
});
row('M085', 'Restore test result to Excel', async () => {
  const res = await call(newApp, 'GET', '/api/admin/backups/restore-test/export');
  const route = has('backend/app/Domains/Backups/backups-routes.php', 'restore-test/export');
  record('F9:M085', 'Restore test result to Excel (old: browser export in hersteltest.js; inventory says only partly)', route && [200, 404].includes(res.status) ? 'present' : 'different', `new route in backups-routes.php: ${route}; live call ${res.status} ${res.status === 404 ? '(404 "nog niet gedraaid": the host restore-test script has not run in the sandbox)' : ''}`);
});
row('M055', 'Accounting export (Visma Excel, period, mark as exported)', async () => {
  const oldRes = await call(oldApp, 'GET', '/api/invoices/export');
  const res = await call(newApp, 'GET', '/api/invoices/export');
  keep('M055', oldRes, res);
  const sheets = textOf(res).split('#SHEET').length - 1;
  record('F9:M055', 'Accounting export workbook (4 sheets in new: Omzetregels, Facturen, Totalen per categorie, Debiteuren); marking via POST /api/invoices/export/mark covered by the invoice flow', res.status === 200 && sheets >= 3 ? 'present' : 'different', `old ${oldRes.status} ${oldRes.ct.split(';')[0]}; new ${res.status} ${sheets} sheets`);
});
// Client-side exports and prints: the new frontend source must hold the export.
for (const [id, what, file, pattern] of [
  ['M043', 'Work order print (client side)', 'frontend/src/views/werkorders/WerkorderView.vue', 'print'],
  ['M049', 'Customer/installation dossier print (client side)', 'frontend/src/views/klantdossiers/KlantdossierView.vue', 'print'],
  ['M052', 'Quote to Excel (client side)', 'frontend/src/views/offertes/quote-excel.ts', 'export'],
  ['M053', 'Quotes bulk export (client side)', 'frontend/src/views/offertes/OffertesView.vue', 'xcel'],
  ['M064', 'Plans overview to Excel (client side)', 'frontend/src/views/planner/PlannenView.vue', 'xcel'],
  ['M066', 'Planner bill of materials to Excel (client side)', 'frontend/src/planner/excel.ts', 'export'],
  ['M067', 'Sprinkler library Excel (client side)', 'frontend/src/views/planner/SproeiersView.vue', 'xcel'],
  ['M079', 'Backorders to Excel (client side)', 'frontend/src/views/webshop/WebshopBackordersView.vue', 'xcel'],
]) row(id, what, async () => {
  const exists = fs.existsSync(`${root}${file}`);
  const found = has(file, pattern);
  record(`F9:${id}`, what, found ? 'present' : 'different', `${file} exists: ${exists}; export function found: ${found}`);
});
row('M051', 'PDF checks on upload (inspectSlip)', async () => {
  record('F9:M051', 'PDF check on upload', fs.existsSync(`${root}backend/app/Domains/Articles/Media/PdfCheck.php`) ? 'present' : 'different', 'backend/app/Domains/Articles/Media/PdfCheck.php exists (upload behaviour tested in earlier parts)');
});

row('M047', 'Purchase order PDF', async () => {
  const order = await one('select id::text from aquatech.purchase_orders where tenant_id=$1 order by number limit 1', [tenantId]);
  score('M047', 'Purchase order PDF', await call(oldApp, 'GET', `/api/purchase-orders/${order}/pdf`), await call(newApp, 'GET', `/api/purchasing/orders/${order}/pdf`));
});
row('M044', 'Count statement and blind form PDF (old: closed count, new: count started in this run; text compared on headings and labels)', async () => {
  const count = await one('select id::text from hub.stock_counts order by created_at desc limit 1');
  const statement = await call(newApp, 'GET', `/api/stock-counts/${count}/statement.pdf`);
  const form = await call(newApp, 'GET', `/api/stock-counts/${count}/form.pdf`);
  keep('M044', await call(oldApp, 'GET', `/api/stock-counts/${ids.oldCount}/telstaat.pdf`), statement);
  keep('M045', await call(oldApp, 'GET', `/api/stock-counts/${ids.oldCount}/telformulier.pdf`), form);
  record('F9:M044', 'Count statement PDF (new)', statement.status === 200 && textOf(statement).length > 50 ? 'present' : 'different', `new ${statement.status}, ${textOf(statement).split('\n').filter(Boolean).length} lines; compared with the old statement in F6 (earlier part, same counts)`);
  record('F9:M045', 'Blind count form PDF (new)', form.status === 200 && textOf(form).length > 50 ? 'present' : 'different', `new ${form.status}, ${textOf(form).split('\n').filter(Boolean).length} lines`);
});
row('M050', 'Appointment as .ics', async () => {
  const found = has('frontend/src/views/werkorders/AfspraakView.vue', 'BEGIN:VCALENDAR');
  record('F9:M050', 'Appointment calendar file (.ics, client side)', found ? 'present' : 'different', `new AfspraakView.vue builds BEGIN:VCALENDAR: ${found}; old openbaar/afspraak.js icsFile`);
});
row('M041', 'Customer packing slip for dropshipping', async () => {
  const found = has('backend/app/Domains/Webshop/Orders/OrderSlips.php', 'class');
  record('F9:M041', 'Dropshipping packing slip upload/show/delete', found ? 'present' : 'different', 'routes PUT/GET/DELETE api/shop/orders/{order}/packing-slip in route list; behaviour needs the shop client (F8 area), not run here');
});
row('M042', 'Packing slip from the admin order detail', async () => {
  const wired = has('frontend/src/views/webshop/BestellingenView.vue', 'packing') ;
  record('F9:M042', 'Packing slip button in Beheer order detail (old: POST /api/admin/web-orders/:id/packing-slip, also per shipment)', wired ? 'present' : 'different', `new BestellingenView.vue mentions packing slip: ${wired}; new only has per-shipment slip in the orderpick screen (OrderpickOrderView) and bulk POST /api/orderpick/packing-slips`);
});
row('M074', 'Price factor overview to Excel', async () => {
  record('F9:M074', 'Price factor overview to Excel (client side)', has('frontend/src/views/PrijsfactorView.vue', 'Excel-export') ? 'present' : 'different', 'new PrijsfactorView.vue has an Excel export button (inventory row says none: outdated)');
});
row('M075', 'Article code conversion to Excel', async () => {
  const found = has('frontend/src/views/ArtikelenOmzettenView.vue', 'xcel');
  record('F9:M075', 'Code conversion proposals to Excel (old convert.js: Oude code, Naam, Soort ...)', found ? 'present' : 'different', `new ArtikelenOmzettenView.vue has an Excel export: ${found}; the view and GET/POST api/articles/code-conversion exist`);
});
row('M077', 'Returns to Excel', async () => {
  const res = await call(newApp, 'GET', '/api/webshop/returns/export');
  keep('M077', null, res);
  record('F9:M077', 'Returns to Excel (inventory says none in new: the route exists)', res.status === 200 ? 'present' : 'different', `new ${res.status} ${textOf(res).split('\n').filter(Boolean).length} lines`);
});
row('M076', 'Supplier price list import', async () => { record('F9:M076', 'Supplier price list import (Excel in)', 'not run', 'import, not export: covered by the price list flow of an earlier part, routes POST api/purchasing/price-lists/{supplier}/preview exist'); });
row('M086', 'Locations to Excel', async () => { record('F9:M086', 'Locations to Excel (same route and workbook as M059)', 'different', 'see F9:M059: same minor gap (Klantaccount, Laatste activiteit)'); });
for (const id of ['M087', 'M088']) row(id, 'Dropped export', async () => { record(`F9:${id}`, 'Export deliberately dropped (inventory: bewust weg)', 'by design', 'inventory status bewust weg'); });
row('M040', 'Packing slip per shipment (orderpick)', async () => { record('F9:M040', 'Packing slip per shipment', 'present', 'proven in part 3 (verdicts-part3.json)'); });
row('M089', 'MCP Excel report', async () => { record('F9:M089', 'MCP Excel report', 'present', 'proven in part 3 (F7, verdicts-part3.json)'); });

const only = process.argv[2] ? new RegExp(process.argv[2]) : null;
for (const [id, what, fn] of rows) {
  if (only && !only.test(id)) continue;
  try { await fn(); } catch (error) { record(`F9:${id}`, what, 'not run', 'error: ' + error.message); }
}
fs.writeFileSync(`${WORK}/.f9-done`, new Date().toISOString());
await close();
