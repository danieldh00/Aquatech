// Kennisbank, landingspagina's en voetkolommen van de webshop (TAK-0048): de pure regels. Welke pagina's bezoekers zien,
// op welk adres een pagina staat, welke artikelen bij een product horen en wat in de kolommen van de voet komt.
// Het tekenen staat in storefront-knowledge.js; dit bestand laadt niets uit storefront-pages.js (dat gebruikt het voor de voet).

// @ts-check

/** Namen van de rubrieken van de kennisbank, in de volgorde van de keuzeknoppen en de voet. */
const RUBRIEK_TITLES = { installatiegidsen: 'Installatiegidsen', tips: 'Tips', blog: 'Blog' };
/** Namen van de kolommen in de voet. */
const COLUMN_TITLES = { kennisbank: 'Kennisbank', klantenservice: 'Klantenservice', account: 'Account', 'over-ons': 'Over ons' };
/** Pagina's met een vaste plek in de voet of onder Over ons; ze komen niet nog eens in een kolom. */
const FIXED_SLUGS = ['over-ons', 'algemene-voorwaarden', 'privacyverklaring', 'cookieverklaring', 'herroepingsrecht'];
/** Woorden per minuut voor de leestijd. */
const WORDS_PER_MINUTE = 200;

/**
 * De datum van vandaag in Nederland als JJJJ-MM-DD.
 * @param {Date} [now] Het moment (tests).
 * @returns {string} De datum.
 */
function todayOf(now = new Date()) {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/**
 * De soort van een pagina; een pagina van voor de soorten is een informatiepagina.
 * @param {{ type?: string }} page De pagina.
 * @returns {'informatie'|'artikel'|'landing'} De soort.
 */
function typeOf(page) {
  return page.type === 'artikel' || page.type === 'landing' ? page.type : 'informatie';
}

/**
 * Of bezoekers de pagina nu mogen zien: een publicatiedatum in de toekomst houdt hem nog verborgen.
 * @param {{ publishedOn?: string }} page De pagina.
 * @param {string} today Vandaag (JJJJ-MM-DD).
 * @returns {boolean} true als de pagina zichtbaar is.
 */
function isShown(page, today) {
  return !page.publishedOn || page.publishedOn <= today;
}

/**
 * Het adres van een pagina vanaf de startpagina van de shop.
 * @param {{ slug: string, type?: string, rubriek?: string }} page De pagina.
 * @returns {string} Het pad met slash achteraan.
 */
function pagePathOf(page) {
  const type = typeOf(page);
  if (type === 'artikel') return `kennisbank/${Object.hasOwn(RUBRIEK_TITLES, page.rubriek) ? page.rubriek : 'tips'}/${page.slug}/`;
  if (type === 'landing') return `advies/${page.slug}/`;
  return page.slug === 'over-ons' ? 'over-ons/' : `pagina/${page.slug}/`;
}

/**
 * De zichtbare artikelen, nieuwste eerst.
 * @param {object[]} pages Alle gepubliceerde pagina's.
 * @param {string} today Vandaag.
 * @returns {object[]} De artikelen.
 */
function articlesOf(pages, today) {
  return pages.filter((page) => typeOf(page) === 'artikel' && isShown(page, today))
    .sort((left, right) => String(right.publishedOn || '').localeCompare(String(left.publishedOn || '')) || String(left.title).localeCompare(String(right.title), 'nl'));
}

/**
 * De zichtbare landingspagina's, op titel.
 * @param {object[]} pages Alle gepubliceerde pagina's.
 * @param {string} today Vandaag.
 * @returns {object[]} De landingspagina's.
 */
function landingsOf(pages, today) {
  return pages.filter((page) => typeOf(page) === 'landing' && isShown(page, today)).sort((left, right) => String(left.title).localeCompare(String(right.title), 'nl'));
}

/**
 * De leestijd van een pagina in minuten (minimaal 1), geteld over de tekstblokken.
 * @param {{ blocks?: object[] }} page De pagina.
 * @returns {number} De minuten.
 */
function readingMinutes(page) {
  const text = (page.blocks || []).filter((block) => block.type === 'text').map((block) => String(block.html).replace(/<[^>]*>/g, ' ')).join(' ');
  const words = text.split(/\s+/).filter(Boolean).length;
  return Math.max(1, Math.round(words / WORDS_PER_MINUTE));
}

/**
 * De zichtbare artikelen die een artikel (code) als gekoppeld product hebben.
 * @param {object[]} pages Alle gepubliceerde pagina's.
 * @param {string} code De artikelcode.
 * @param {string} today Vandaag.
 * @returns {object[]} De artikelen, nieuwste eerst.
 */
function articlesAbout(pages, code, today) {
  const wanted = String(code || '').toUpperCase();
  return articlesOf(pages, today).filter((page) => (page.codes || []).includes(wanted));
}

/**
 * De links in de kolommen van de voet. Kennisbank krijgt vanzelf Advies en elke rubriek met zichtbare artikelen; daarna volgen de
 * pagina's die in die kolom staan (volgorde uit Beheer, dan titel).
 * @param {object[]} pages Alle gepubliceerde pagina's.
 * @param {string} today Vandaag.
 * @returns {Record<'kennisbank'|'klantenservice'|'account'|'over-ons', { path: string, label: string }[]>} Per kolom de links (pad vanaf de startpagina).
 */
function footerColumns(pages, today) {
  const columns = { kennisbank: [], klantenservice: [], account: [], 'over-ons': [] };
  if (landingsOf(pages, today).length) columns.kennisbank.push({ path: 'advies/', label: 'Advies' });
  const articles = articlesOf(pages, today);
  for (const [rubriek, label] of Object.entries(RUBRIEK_TITLES)) {
    if (articles.some((article) => article.rubriek === rubriek)) columns.kennisbank.push({ path: `kennisbank/${rubriek}/`, label });
  }
  const listed = pages.filter((page) => Object.hasOwn(columns, page.column) && !FIXED_SLUGS.includes(page.slug) && isShown(page, today))
    .sort((left, right) => (left.order ?? 100) - (right.order ?? 100) || String(left.title).localeCompare(String(right.title), 'nl'));
  for (const page of listed) columns[page.column].push({ path: pagePathOf(page), label: page.title });
  return columns;
}

module.exports = { RUBRIEK_TITLES, COLUMN_TITLES, todayOf, typeOf, isShown, pagePathOf, articlesOf, landingsOf, readingMinutes, articlesAbout, footerColumns };
