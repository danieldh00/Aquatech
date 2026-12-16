// Part 5 C2: documentLayout (footer text, no page numbers, serif font) in the invoice PDF; labelTemplates change + label PDF page size; dashboardKpis.
import { both, verdict, save, short, pdfText } from './p5.mjs';
const { o, n } = await both();
const INVOICE = 'be9b4de4-8ced-49db-93fb-0bbff7b9eb3a';
const oldL = (await o('GET', '/api/admin/document-layout')).json, newL = (await n('GET', '/api/admin/document-layout')).json;
const mod = { footerText: 'PARITEITLAYOUT voet', pageNumbers: false, font: 'serif', headerStyle: 'plain' };
const ro = await o('PUT', '/api/admin/document-layout', { layout: { ...oldL.layout, ...mod } });
const rn = await n('PUT', '/api/admin/document-layout', { ...newL.data, ...mod });
console.log('layout put', ro.status, rn.status, short(rn.json).slice(0, 200));
const bo = (await o('GET', `/api/invoices/${INVOICE}/pdf`)), bn = (await n('GET', `/api/invoices/${INVOICE}/pdf`));
const to = pdfText(bo.buf), tn = pdfText(bn.buf);
const fontOf = (b) => [...new Set((b.buf.toString('latin1').match(/\/BaseFont\s*\/[A-Za-z-]+/g) || []))].join(',');
const res = { footer: [to.includes('PARITEITLAYOUT'), tn.includes('PARITEITLAYOUT')], pageNr: [/Pagina \d van/.test(to), /Pagina \d van/.test(tn)], font: [fontOf(bo), fontOf(bn)] };
console.log(JSON.stringify(res));
// bad input
const b1 = await o('PUT', '/api/admin/document-layout', { layout: { ...oldL.layout, font: 'comic' } }), b2 = await n('PUT', '/api/admin/document-layout', { ...newL.data, font: 'comic' });
const b3 = await o('PUT', '/api/admin/document-layout', { layout: { ...oldL.layout, headerColor: '#ffff00' } }), b4 = await n('PUT', '/api/admin/document-layout', { ...newL.data, headerColor: '#ffff00' });
console.log('bad font', b1.status, b2.status, 'low-contrast header', b3.status, b4.status);
// preview
const p1 = await o('POST', '/api/admin/document-layout/preview', { layout: { ...oldL.layout, ...mod } }), p2 = await n('POST', '/api/admin/document-layout/preview', { ...newL.data, ...mod });
console.log('preview', p1.status, p1.ct, p2.status, p2.ct, pdfText(p1.buf).includes('PARITEITLAYOUT'), pdfText(p2.buf).includes('PARITEITLAYOUT'));
const same = res.footer.every(Boolean) && res.pageNr[0] === res.pageNr[1] && b1.status >= 400 && b2.status >= 400 && b3.status >= 400 && b4.status >= 400;
verdict('I062', same ? 'same' : 'different', `documentLayout footerText/pageNumbers/font in invoice PDF: footer ${res.footer}, pagenr ${res.pageNr}, fonts old ${res.font[0]} new ${res.font[1]}; bad font ${b1.status}/${b2.status}, low contrast ${b3.status}/${b4.status}; preview ${p1.status}/${p2.status}`);
await o('PUT', '/api/admin/document-layout', { layout: oldL.layout }); await n('PUT', '/api/admin/document-layout', newL.data);

// labelTemplates
const oldT = (await o('GET', '/api/stock/label-templates')).json, newT = (await n('GET', '/api/articles/label-templates')).json;
const ot = [...oldT.templates, { key: 'pariteit-40x20', name: 'Pariteit 40 x 20 mm', widthMm: 40, heightMm: 20, barcode: 'auto', showName: true, showCode: true, showPrice: false, price: 'excl' }];
const nt = [...newT.templates, { key: 'pariteit-40x20', name: 'Pariteit 40 x 20 mm', width_mm: 40, height_mm: 20, barcode: 'auto', show_name: true, show_code: true, show_price: false, price: 'excl' }];
const l1 = await o('PUT', '/api/stock/label-templates', { templates: ot, defaultKey: 'pariteit-40x20' }), l2 = await n('PUT', '/api/articles/label-templates', { templates: nt, default_key: 'pariteit-40x20' });
const g1 = (await o('GET', '/api/stock/label-templates')).json, g2 = (await n('GET', '/api/articles/label-templates')).json;
console.log('labels put', l1.status, l2.status, short(l2.json).slice(0, 200), 'read', g1.templates.length, g2.templates.length, g1.defaultKey, g2.default_key);
const lb1 = await o('PUT', '/api/stock/label-templates', { templates: [{ ...ot[0], widthMm: 5 }], defaultKey: 'zebra-57x32' }), lb2 = await n('PUT', '/api/articles/label-templates', { templates: [{ ...nt[0], width_mm: 5 }], default_key: 'zebra-57x32' });
console.log('label too small', lb1.status, lb2.status);
// label PDF with new template
const item = (await n('GET', '/api/stock/items?limit=1')).json; console.log('items', short(item).slice(0, 150));
save('settings.json');
await o('PUT', '/api/stock/label-templates', oldT); await n('PUT', '/api/articles/label-templates', newT);
process.exit(0);
