// De inkooporder als PDF voor de leverancier (bijlage bij de mail en download): kop uit de documentopmaak van de organisatie,
// leverancier en ordergegevens, regels met het artikelnummer van de leverancier, de productnaam en notitie voor de fabrikant, totaal excl. btw
// en de opmerking. In de taal van de leverancier (Nederlands, Engels of Duits; zie purchase-order-text.js).
// @ts-check
const { createPdf } = require('../verkoop/pdf');
const { deliveryLines } = require('./delivery-address');
const { sanitizeDocumentLayout, paletteOf, drawHeader, drawFooter } = require('../verkoop/document-layout');
const { orderLanguage, textsOf, unitText } = require('./purchase-order-text');

/**
 * Bedrag in euro's in de notatie van de taal van het document.
 * @param {*} value Het bedrag.
 * @param {string} locale De taalcode voor Intl, bijvoorbeeld nl-NL.
 * @returns {string} Bijvoorbeeld "€ 12,50".
 */
const money = (value, locale) => new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(Number(value) || 0);

/**
 * Een aantal met hooguit drie decimalen en het decimaalteken van de taal.
 * @param {*} quantity Het aantal.
 * @param {string} locale De taalcode voor Intl.
 * @returns {string} Bijvoorbeeld "2,5".
 */
const qtyText = (quantity, locale) => new Intl.NumberFormat(locale, { maximumFractionDigits: 3, useGrouping: false }).format(Number(quantity) || 0);

/**
 * Een ISO-datum als dag-maand-jaar.
 * @param {string} iso De datum of het tijdstip (alleen het datumdeel telt).
 * @returns {string} Bijvoorbeeld "5-3-2026", of leeg.
 */
const day = (iso) => {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso || ''));
  return match ? `${Number(match[3])}-${Number(match[2])}-${match[1]}` : '';
};

/**
 * De bestandsnaam van de PDF, bijvoorbeeld "Inkooporder IO2026-0001.pdf" (Engels: "Purchase order ...").
 * @param {{ number: string }} order De inkooporder.
 * @param {{ language?: string, country?: string }} [supplier] De leverancier; bepaalt de taal van de naam.
 * @returns {string} De bestandsnaam zonder vreemde tekens.
 */
function purchaseOrderFileName(order, supplier) {
  return `${textsOf(orderLanguage(supplier)).fileName} ${order.number}.pdf`.replace(/[^\w .()-]/g, '');
}

/**
 * Maakt de inkooporder als PDF.
 * @param {object} order De order zoals purchaseOrders.get() hem geeft (met regels).
 * @param {{ profile?: object, supplier?: object, colors?: object, layout?: object }} [options] Het bedrijfsprofiel (quoteProfile), de leverancier (naam, contactpersoon, adres), de themakleuren en de documentopmaak.
 * @returns {Buffer} De PDF.
 */
function purchaseOrderPdf(order, { profile = {}, supplier = {}, colors = {}, layout = null } = {}) {
  const company = profile || {};
  const text = textsOf(orderLanguage(supplier));
  const { locale } = text;
  const language = orderLanguage(supplier);
  const documentLayout = sanitizeDocumentLayout(layout);
  const palette = paletteOf(documentLayout, colors);
  const pdf = createPdf({ title: `${text.purchaseOrder} ${order.number}`, author: company.companyName || '', font: documentLayout.font });
  const { wrap } = pdf;
  const leftEdge = 42;
  const rightEdge = pdf.A4.width - 42;
  const bottom = pdf.A4.height - 64;
  let top = 0;

  /**
   * Begint een pagina met de kop uit de documentopmaak.
   * @param {boolean} first Of het de eerste pagina is.
   * @returns {void}
   */
  function header(first) {
    pdf.addPage();
    top = drawHeader(pdf, documentLayout, { palette, company, first, continuedTitle: `${text.purchaseOrder} ${order.number} (${text.continued})` }) + 24;
  }
  header(true);

  const recipientLines = [supplier.contactName ? `${text.attn} ${supplier.contactName}` : '', ...String(supplier.address || '').split(/\r?\n/)].map((entry) => entry.trim()).filter(Boolean);
  pdf.text(text.to, leftEdge, top, { size: 8, color: palette.muted });
  pdf.text(supplier.name || order.supplierName || '', leftEdge, top + 12, { size: 10.5, bold: true });
  let recipientY = top + 26;
  for (const recipientLine of recipientLines.slice(0, 6)) { pdf.text(recipientLine, leftEdge, recipientY, { size: 9.5 }); recipientY += 12.5; }
  const info = [
    [text.orderNumber, order.number],
    [text.date, day(order.orderedAt || order.createdAt)],
    ...(order.expectedDate ? [[text.requestedDelivery, day(order.expectedDate)]] : []),
    ...(order.supplierReference ? [[text.yourReference, order.supplierReference]] : []),
    ...(supplier.customerNo ? [[text.ourCustomerNo, supplier.customerNo]] : []),
  ];
  let infoY = top;
  const infoX = 330;
  for (const [label, value] of info) {
    pdf.text(label, infoX, infoY, { size: 9, color: palette.muted });
    const valueLines = wrap(value, rightEdge - infoX - 92, 9.5, true);
    valueLines.slice(0, 2).forEach((valueLine, index) => pdf.text(valueLine, infoX + 92, infoY + index * 12, { size: 9.5, bold: true }));
    infoY += 13 + (Math.min(valueLines.length, 2) - 1) * 12;
  }
  top = Math.max(recipientY, infoY) + 18;
  pdf.text(`${text.purchaseOrder} ${order.number}`, leftEdge, top, { size: 18, bold: true, color: palette.navy });
  top += 30;

  // Bij een bestelling voor een klantorder: waar de leverancier moet afleveren (het adres van de klant, ons magazijn of een ander adres).
  const deliveryText = deliveryLines(order.delivery);
  if (deliveryText.length) {
    pdf.text(text.deliveryAddress, leftEdge, top, { size: 8, color: palette.muted });
    deliveryText.slice(0, 6).forEach((deliveryLine, index) => pdf.text(deliveryLine, leftEdge, top + 12 + index * 12.5, { size: 9.5, bold: index === 0 }));
    top += 12 + Math.min(deliveryText.length, 6) * 12.5 + 14;
  }

  const col = { sku: leftEdge + 4, desc: leftEdge + 96, qty: 425, price: 490, total: rightEdge - 4 };
  const descWidth = 360 - col.desc;
  /** Tekent de kop van de regeltabel. */
  function tableHead() {
    pdf.rect(leftEdge, top, rightEdge - leftEdge, 18, { fill: palette.greenSoft });
    const headStyle = { size: 8.5, bold: true, color: palette.navy };
    pdf.text(text.yourItemNo, col.sku, top + 5, headStyle);
    pdf.text(text.description, col.desc, top + 5, headStyle);
    pdf.text(text.qty, col.qty, top + 5, { ...headStyle, align: 'right' });
    pdf.text(text.price, col.price, top + 5, { ...headStyle, align: 'right' });
    pdf.text(text.amount, col.total, top + 5, { ...headStyle, align: 'right' });
    top += 22;
  }
  tableHead();
  let total = 0;
  let unpriced = false;
  for (const orderLine of order.lines) {
    // De naam van de fabrikant gaat voor onze omschrijving; de notitie voor de fabrikant staat eronder (nieuwe regel blijft een nieuwe regel).
    const title = orderLine.supplierProductName || `${orderLine.name}${orderLine.code ? ` (${orderLine.code})` : ''}`;
    const description = wrap(title, descWidth, 9);
    const noteLines = String(orderLine.supplierNote || '').split('\n').flatMap((noteLine) => wrap(noteLine, descWidth, 8.5)).slice(0, 6);
    const rowHeight = description.length * 11.5 + noteLines.length * 10.5 + 5;
    if (top + rowHeight > bottom) { header(false); tableHead(); }
    const priced = orderLine.unitCost !== null && orderLine.unitCost !== undefined;
    const amount = priced ? orderLine.qty * orderLine.unitCost : 0;
    if (priced) total += amount; else unpriced = true;
    // Een regel in een inkoopverpakking: aantal verpakkingen en prijs per verpakking; qty blijft in stuks (zo klopt het bedrag).
    const packed = orderLine.packName && orderLine.packQty > 1;
    const unit = unitText(orderLine.unit, language);
    const quantityText = packed
      ? `${qtyText(orderLine.qty / orderLine.packQty, locale)} ${unitText(orderLine.packName, language)}`
      : `${qtyText(orderLine.qty, locale)} ${unit}`.trim();
    pdf.text(orderLine.supplierSku || (order.webOrderId ? orderLine.code : ''), col.sku, top, { size: 9 });
    description.forEach((entry, index) => pdf.text(entry, col.desc, top + index * 11.5, { size: 9 }));
    noteLines.forEach((entry, index) => pdf.text(entry, col.desc, top + description.length * 11.5 + index * 10.5, { size: 8.5, color: palette.muted }));
    pdf.text(quantityText, col.qty, top, { size: 9, align: 'right' });
    if (packed) pdf.text(`(${qtyText(orderLine.qty, locale)} ${unit || text.inPack})`, col.qty, top + 11, { size: 7.5, color: palette.muted, align: 'right' });
    pdf.text(priced ? money(packed ? orderLine.unitCost * orderLine.packQty : orderLine.unitCost, locale) : '', col.price, top, { size: 9, align: 'right' });
    pdf.text(priced ? money(amount, locale) : '', col.total, top, { size: 9, align: 'right' });
    top += Math.max(rowHeight, packed ? 24 : 0);
    pdf.line(leftEdge, top - 3, rightEdge, top - 3, { color: palette.line, width: 0.4 });
  }
  top += 8;
  if (top + 40 > bottom) header(false);
  pdf.line(330, top, rightEdge, top, { color: palette.navy, width: 1.4 });
  top += 6;
  pdf.text(text.total, 330, top, { size: 11, bold: true });
  pdf.text(money(total, locale), col.total, top, { size: 11, bold: true, align: 'right' });
  top += 18;
  if (unpriced) {
    pdf.text(text.unpriced, leftEdge, top, { size: 8.5, color: palette.muted });
    top += 18;
  }
  if (order.notes) {
    top += 6;
    for (const noteLine of wrap(order.notes, rightEdge - leftEdge, 9.5)) {
      if (top + 14 > bottom) header(false);
      pdf.text(noteLine, leftEdge, top, { size: 9.5 });
      top += 13;
    }
  }

  const companyLine = [company.companyName, company.kvk ? `KvK ${company.kvk}` : '', company.vatNumber ? `BTW ${company.vatNumber}` : ''].filter(Boolean).join(' · ');
  const count = pdf.pageCount;
  for (let index = 0; index < count; index++) {
    pdf.setPage(index);
    drawFooter(pdf, documentLayout, { palette, companyLine, pageLabel: count > 1 ? text.page(index + 1, count) : '' });
  }
  return pdf.toBuffer();
}

module.exports = { purchaseOrderPdf, purchaseOrderFileName };
