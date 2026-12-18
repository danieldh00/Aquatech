// Resolve route parameters to real ids that exist in both schemas (same uuid after the takeover).
import { one } from './db.mjs';
import { seed } from './env.mjs';
const T = seed().envId;
const both = (oldT, newT, extra = '') => `select a.id::text id from aquatech.${oldT} a join hub.${newT} h on h.id::text=a.id::text where a.tenant_id='${T}' ${extra} order by a.created_at desc limit 1`;
export const P = {
  purchaseOrder: await one(both('purchase_orders', 'purchase_orders')),
  poWithDoc: await one(`select purchase_order_id::text id from aquatech.purchase_order_documents where tenant_id='${T}' limit 1`),
  poDocument: await one(`select id::text id from aquatech.purchase_order_documents where tenant_id='${T}' limit 1`),
  plan: await one(both('plans', 'plans')),
  webOrder: await one(both('web_orders', 'web_orders')),
  customer: await one(`select a.id::text id from aquatech.users a join hub.customers h on h.id::text=a.id::text where a.tenant_id='${T}' limit 1`),
  customerUser1: await one(`select id::text id from aquatech.users where username='default-pariteit.klant1'`),
  debtor: await one(both('debtors', 'debtors')),
  invoice: await one(both('invoices', 'invoices', "and a.status<>'concept'")),
  quote: await one(both('quotes', 'quotes')),
  serviceRequest: await one(both('service_requests', 'service_requests')),
  stockCount: await one(`select id::text id from aquatech.stock_counts where tenant_id='${T}' limit 1`),
  item: await one(`select a.id::text id from aquatech.stock_items a join hub.articles h on h.code=a.code where a.tenant_id='${T}' and a.is_group=0 and a.on_hand>0 order by a.code limit 1`),
  newItem: await one(`select h.id::text id from aquatech.stock_items a join hub.articles h on h.code=a.code where a.tenant_id='${T}' and a.is_group=0 and a.on_hand>0 order by a.code limit 1`),
  supplier: await one(both('suppliers', 'suppliers')),
  workOrder: await one(both('work_orders', 'work_orders')),
  woPhoto: await one(`select id::text id from aquatech.work_order_photos where tenant_id='${T}' limit 1`),
  srPhoto: await one(`select id::text id from aquatech.service_request_photos where tenant_id='${T}' limit 1`),
  freightInvoice: await one(`select id::text id from aquatech.freight_invoices where tenant_id='${T}' limit 1`),
  itemDocument: await one(`select id::text id from aquatech.item_documents where tenant_id='${T}' limit 1`),
  itemImage: await one(`select id::text id from aquatech.item_images where tenant_id='${T}' limit 1`),
};
const OLD = [
  [/\/api\/purchase-orders\/:id\/documents/, (p) => p.replace(':id', P.poWithDoc).replace(':documentId', P.poDocument)],
];
// Old param by route prefix.
export function fillOld(path) {
  for (const [rx, fn] of OLD) if (rx.test(path)) return fn(path);
  const pick = (prefix) => {
    if (/purchase-orders|receipts/.test(prefix)) return P.purchaseOrder;
    if (/plans|history/.test(prefix)) return P.plan;
    if (/web-orders|orderpick\/orders|bestelling/.test(prefix)) return P.webOrder;
    if (/customers/.test(prefix)) return P.customer;
    if (/debtors/.test(prefix)) return P.debtor;
    if (/invoices/.test(prefix)) return P.invoice;
    if (/quotes/.test(prefix)) return P.quote;
    if (/service-requests|portal\/requests/.test(prefix)) return P.serviceRequest;
    if (/stock-counts|counts/.test(prefix)) return P.stockCount;
    if (/stock\/items|stock\/related|item-texts/.test(prefix)) return P.item;
    if (/suppliers/.test(prefix)) return P.supplier;
    if (/workorders/.test(prefix)) return P.workOrder;
    if (/freight/.test(prefix)) return P.freightInvoice;
    if (/stock\/documents|artikel-pdf/.test(prefix)) return P.itemDocument;
    if (/stock\/images|artikelfoto/.test(prefix)) return P.itemImage;
    return null;
  };
  let out = path, prefix = '';
  for (const seg of path.split('/')) {
    if (seg.startsWith(':')) {
      let v = seg === ':pid' ? (/service-requests|portal\/requests/.test(prefix) ? P.srPhoto : P.woPhoto) : pick(prefix);
      if (!v) return null;
      out = out.replace(seg, v);
    }
    prefix += '/' + seg;
  }
  return out;
}
const NEW = { order: 'webOrder', article: 'newItem', count: 'stockCount', invoice: 'invoice', workOrder: 'workOrder', customer: 'customer', plan: 'plan', photo: 'woPhoto', quote: 'quote', document: 'itemDocument', supplier: 'supplier', debtor: 'debtor', purchaseOrder: 'purchaseOrder', serviceRequest: 'serviceRequest' };
export function fillNew(path) {
  let ok = true;
  const out = path.replace(/\{(\w+)\??\}/g, (_, name) => {
    let key = NEW[name];
    if (name === 'id') { const v = fillOld(path.replace(/\{id\}/, ':id')); if (v) return v.split('/').find((s, i, a) => a.length && path.split('/')[i] === '{id}') || (ok = false, ''); }
    if (name === 'order' && /purchasing\/orders|purchase-orders/.test(path)) key = 'purchaseOrder';
    if (name === 'photo' && /service-requests|portal\/requests/.test(path)) key = 'srPhoto';
    if (name === 'document' && /purchase-orders/.test(path)) key = 'poDocument';
    if (name === 'order' && /\/document/.test(path) && /purchasing/.test(path)) key = 'poWithDoc';
    const v = key && P[key]; if (!v) ok = false; return v || '';
  });
  return ok ? out : null;
}
if (process.argv[1].endsWith('params.mjs')) console.log(P);
