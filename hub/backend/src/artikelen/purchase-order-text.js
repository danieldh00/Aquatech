// De vaste teksten en eenheden van de inkooporder per taal (TAK-0030): Nederlands, Engels en Duits. De taal volgt het veld Taal van de
// leverancier; staat dat op Nederlands maar ligt de leverancier buiten Nederland, dan krijgt hij Engels. Zuivere functies.
// @ts-check

/** Teksten van de PDF en de mail per taal. */
const TEXTS = {
  nl: {
    purchaseOrder: 'Inkooporder', continued: 'vervolg', to: 'Aan', attn: 't.a.v.', orderNumber: 'Ordernummer', date: 'Datum', requestedDelivery: 'Gewenste levering',
    yourReference: 'Uw referentie', ourCustomerNo: 'Ons klantnummer', deliveryAddress: 'Afleveradres', yourItemNo: 'Uw art.nr.', description: 'Omschrijving',
    qty: 'Aantal', price: 'Prijs', amount: 'Bedrag', total: 'Totaal excl. btw', unpriced: 'Regels zonder prijs: graag uw actuele prijs vermelden op de orderbevestiging.',
    page: (page, count) => `Pagina ${page} van ${count}`, fileName: 'Inkooporder', locale: 'nl-NL', pack: 'Verpakking', inPack: 'stuks',
    greetingFallback: 'heer/mevrouw', yourRef: (reference) => ` (uw referentie ${reference})`,
    subject: (company, number, reference) => `Inkooporder ${number} van ${company}${reference}`,
    paragraphs: (contact, number, company, reference) => [`Beste ${contact},`, `Bijgaand ontvangt u onze inkooporder ${number}${reference}. Wilt u de order bevestigen en de verwachte levertijd doorgeven?`, `Met vriendelijke groet,\n${company}`],
  },
  en: {
    purchaseOrder: 'Purchase order', continued: 'continued', to: 'To', attn: 'Attn:', orderNumber: 'Order number', date: 'Date', requestedDelivery: 'Requested delivery',
    yourReference: 'Your reference', ourCustomerNo: 'Our customer no.', deliveryAddress: 'Delivery address', yourItemNo: 'Your item no.', description: 'Description',
    qty: 'Qty', price: 'Price', amount: 'Amount', total: 'Total excl. VAT', unpriced: 'Lines without a price: please state your current price on the order confirmation.',
    page: (page, count) => `Page ${page} of ${count}`, fileName: 'Purchase order', locale: 'en-GB', pack: 'Pack', inPack: 'pcs',
    greetingFallback: 'Sir or Madam', yourRef: (reference) => ` (your reference ${reference})`,
    subject: (company, number, reference) => `Purchase order ${number} from ${company}${reference}`,
    paragraphs: (contact, number, company, reference) => [`Dear ${contact},`, `Please find attached our purchase order ${number}${reference}. Could you please confirm the order and let us know the expected delivery time?`, `Kind regards,\n${company}`],
  },
  de: {
    purchaseOrder: 'Bestellung', continued: 'Fortsetzung', to: 'An', attn: 'z. Hd.', orderNumber: 'Bestellnummer', date: 'Datum', requestedDelivery: 'Gewünschte Lieferung',
    yourReference: 'Ihre Referenz', ourCustomerNo: 'Unsere Kundennummer', deliveryAddress: 'Lieferadresse', yourItemNo: 'Ihre Art.-Nr.', description: 'Beschreibung',
    qty: 'Menge', price: 'Preis', amount: 'Betrag', total: 'Gesamt ohne MwSt.', unpriced: 'Positionen ohne Preis: bitte nennen Sie Ihren aktuellen Preis in der Auftragsbestätigung.',
    page: (page, count) => `Seite ${page} von ${count}`, fileName: 'Bestellung', locale: 'de-DE', pack: 'Verpackung', inPack: 'Stk.',
    greetingFallback: 'Damen und Herren', yourRef: (reference) => ` (Ihre Referenz ${reference})`,
    subject: (company, number, reference) => `Bestellung ${number} von ${company}${reference}`,
    paragraphs: (contact, number, company, reference) => [`Guten Tag ${contact},`, `anbei erhalten Sie unsere Bestellung ${number}${reference}. Bitte bestätigen Sie die Bestellung und nennen Sie uns die voraussichtliche Lieferzeit.`, `Mit freundlichen Grüßen\n${company}`],
  },
};

/** Eenheden en verpakkingsnamen (kleine letters, zonder punt) naar de vertaling per taal; wat niet in de lijst staat blijft zoals het is. */
const UNITS = {
  en: { st: 'pcs', stuk: 'pcs', stuks: 'pcs', doos: 'box', zak: 'bag', rol: 'roll', pallet: 'pallet', set: 'set', koker: 'tube', krat: 'crate', emmer: 'bucket', pak: 'pack', blister: 'blister', fles: 'bottle', meter: 'm', m: 'm', kg: 'kg', l: 'l', liter: 'l', pot: 'jar', bos: 'bundle', paar: 'pair' },
  de: { st: 'Stk.', stuk: 'Stk.', stuks: 'Stk.', doos: 'Karton', zak: 'Beutel', rol: 'Rolle', pallet: 'Palette', set: 'Set', koker: 'Rohr', krat: 'Kiste', emmer: 'Eimer', pak: 'Packung', blister: 'Blister', fles: 'Flasche', meter: 'm', m: 'm', kg: 'kg', l: 'l', liter: 'l', pot: 'Dose', bos: 'Bund', paar: 'Paar' },
};

/**
 * De taal van de inkooporder voor een leverancier: Engels of Duits zoals ingesteld; Nederlands alleen als de leverancier in Nederland zit
 * (of geen land heeft). Een leverancier buiten Nederland met taal Nederlands (de standaard) krijgt Engels.
 * @param {{ language?: string, country?: string }} [supplier] De leverancier.
 * @returns {'nl'|'en'|'de'} De taal.
 */
function orderLanguage(supplier = {}) {
  const language = String(supplier.language || '').toLowerCase();
  if (language === 'en' || language === 'de') return language;
  const country = String(supplier.country || '').trim().toLowerCase();
  if (country && !['nl', 'nederland', 'netherlands', 'the netherlands', 'holland'].includes(country)) return 'en';
  return 'nl';
}

/**
 * De teksten van de inkooporder in een taal.
 * @param {string} language De taal (nl, en of de).
 * @returns {object} De teksten (TEXTS).
 */
const textsOf = (language) => TEXTS[language] || TEXTS.nl;

/**
 * Vertaalt een eenheid of verpakkingsnaam; Nederlands en onbekende woorden blijven ongewijzigd.
 * @param {string} unit De eenheid, bijvoorbeeld "st." of "doos".
 * @param {string} language De taal.
 * @returns {string} De vertaling.
 */
function unitText(unit, language) {
  const table = UNITS[language];
  const text = String(unit || '').trim();
  if (!table || !text) return text;
  return table[text.toLowerCase().replace(/\.$/, '')] || text;
}

module.exports = { orderLanguage, textsOf, unitText };
