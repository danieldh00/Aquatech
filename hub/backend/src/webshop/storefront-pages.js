// HTML van de eigen webshop (storefront.js): startpagina, hoofdcategorie,
// categorie, zoeken, productpagina en "niet gevonden". Server-side opgebouwd, zonder scripts.
// Alle adressen zijn relatief ten opzichte van de huidige pagina (`root` =
// '', '../' of '../../'), zodat de shop ook onder een padprefix achter een
// proxy werkt.

const fs = require('fs');
const path = require('path');
const { version: SHOP_VERSION } = require('../../package.json');
const { DEFAULT_SITE } = require('./shop-content');
const { LEGAL_SLUGS, LEGAL_TITLES } = require('./legal-pages');
const Seo = require('./seo');
const Knowledge = require('./storefront-knowledge-core');
const { FOOTER_METHODS } = require('./mollie');
const { blocksOf, faqEntriesOfBlocks } = require('./page-blocks');
const Analytics = require('./shop-analytics');
const StockDisplay = require('./stock-display');
const PackPrice = require('./pack-price');
const { SUBJECTS: CONTACT_SUBJECTS } = require('./contact');
const { FRONTEND_DIR } = require('../paths');
const DescriptionFormat = require(path.join(FRONTEND_DIR, 'shared', 'description-format.js'));

const SHOP_NAME = 'Aquatechshop.nl';
/** Maximaal aantal resultaten op de zoekpagina. */
const MAX_SEARCH_RESULTS = 60;
/** Aantal subcategorieën per hoofdcategorie op de startpagina. */
const HOME_SUBCATEGORIES = 6;
/** Sleutel van de pagina uit Beheer waarvan de koppen vragen en de tekst eronder antwoorden zijn (wordt een FAQPage voor zoekmachines). */
const FAQ_SLUG = 'veelgestelde-vragen';

/**
 * Maakt tekst veilig voor in HTML (tekst en attributen).
 * @param {*} value De tekst.
 * @returns {string} De ontsnapte tekst.
 */
function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
}

/**
 * Zet een bedrag om naar Nederlandse notatie: € 1.234,50.
 * @param {number} amount Het bedrag.
 * @returns {string} De opgemaakte prijs.
 */
function formatPrice(amount) {
  return `€ ${Number(amount).toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

/**
 * Zet een bestandsgrootte om naar een korte tekst (bijvoorbeeld 1,2 MB).
 * @param {number} bytes De grootte in bytes.
 * @returns {string} De grootte in kB of MB.
 */
function formatFileSize(bytes) {
  const size = Number(bytes) || 0;
  return size >= 1024 * 1024 ? `${(size / 1024 / 1024).toLocaleString('nl-NL', { maximumFractionDigits: 1 })} MB` : `${Math.max(1, Math.round(size / 1024))} kB`;
}

/** De inhoud (blokken en pagina's uit Beheer) waarmee de pagina's die nu worden opgebouwd, worden getekend. */
let activeContent = { site: DEFAULT_SITE, pages: [] };
/** Of bestellen aan staat, hoeveel regels er in de winkelwagen van de bezoeker zitten en of hij een groothandelsklant is, met het kopje Groothandel (voor de pagina's die nu worden opgebouwd). */
let activeShop = { indexing: false, ordering: false, cartCount: 0, business: false, exclVat: false, staff: false, canStock: false, wholesale: false, baseUrl: '', analytics: '', clarity: '', captcha: '', footerMethods: null };

/**
 * De velden die een formulier nodig heeft voor de onzichtbare captcha: het verborgen veld waar het script een token in zet en de
 * verplichte vermelding van Google (het kenmerk van reCAPTCHA zelf is verborgen). Leeg als de captcha uit staat.
 * @param {string} action De actienaam van het formulier (zie ACTIONS in beveiliging/captcha.js).
 * @returns {string} De HTML, leeg zonder captcha.
 */
function captchaFields(action) {
  if (!activeShop.captcha) return '';
  return `<input type="hidden" name="captchaToken" value="" data-site-key="${escapeHtml(activeShop.captcha)}" data-captcha-action="${escapeHtml(action)}">
<p class="captcha-note">Deze site wordt beschermd door reCAPTCHA. Het <a href="https://policies.google.com/privacy" rel="noopener noreferrer" target="_blank">privacybeleid</a> en de <a href="https://policies.google.com/terms" rel="noopener noreferrer" target="_blank">servicevoorwaarden</a> van Google zijn van toepassing.</p>`;
}

/**
 * De betaalmethoden in de voet: de ingestelde methoden als kaartjes, of (nog niet ingesteld) het vaste plaatje.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} De HTML, leeg als de beheerder geen enkele methode aanvinkte.
 */
function footerPayments(root) {
  const keys = activeShop.footerMethods;
  if (!Array.isArray(keys)) return `<img src="${assetUrl(root, 'betaalmethoden.png')}" alt="Betaalmethoden" width="286" height="26" loading="lazy">`;
  const names = new Map(FOOTER_METHODS);
  if (!keys.length) return '';
  return `<ul class="foot-pay" aria-label="Betaalmethoden">${keys.filter((key) => names.has(key)).map((key) => `<li class="foot-pay-${key}">${escapeHtml(names.get(key))}</li>`).join('')}</ul>`;
}

/**
 * Bouwt pagina's op met de inhoud uit Beheer. Het opbouwen is synchroon, dus
 * zolang `render` loopt hoort elke pagina bij deze inhoud; daarna geldt weer de vorige.
 * @param {{ site: object, pages: object[] }} content De inhoud (zie shop-content.js, publicContent).
 * @param {Function} render Functie die de pagina('s) opbouwt en iets teruggeeft.
 * @param {{ ordering: boolean, cartCount: number, business?: boolean, wholesale?: boolean, baseUrl?: string }} [shop] Het volledige webadres van de shop (met slash achteraan; leeg = geen canonical-link en OpenGraph), of bestellen aan staat, het aantal regels in de winkelwagen, of de bezoeker een zakelijke klant is (prijzen excl. btw) en of hij groothandelsklant is (kopje Groothandel).
 * @returns {*} Wat `render` teruggeeft.
 */
function renderWith(content, render, shop = { indexing: false, ordering: false, cartCount: 0, business: false, exclVat: false, staff: false, wholesale: false, baseUrl: '', analytics: '', clarity: '', captcha: '', footerMethods: null }) {
  const previous = activeContent;
  const previousShop = activeShop;
  activeContent = content;
  activeShop = shop;
  try { return render(); } finally { activeContent = previous; activeShop = previousShop; }
}

/**
 * Het adres van een afbeelding uit Beheer: een standaardbestand of een geüploade afbeelding.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} reference 'asset:<bestand>' of 'media:<id>'.
 * @returns {string} Het (relatieve) adres, of een lege tekst als er geen afbeelding is.
 */
function imageSrc(root, reference) {
  const [kind, name] = String(reference || '').split(':');
  if (kind === 'asset' && name) return assetUrl(root, name);
  return kind === 'media' && name ? `${root}media/${escapeHtml(name)}` : '';
}

/** Namen van de bestanden in de map assets/ (om te weten van welke afbeeldingen een WebP-sub-item bestaat). */
const ASSET_NAMES = new Set(fs.readdirSync(path.join(__dirname, 'assets')));

/**
 * Een afbeelding uit Beheer als img, met een WebP-sub-item als picture als die bestaat. Een standaardbestand `<naam>.jpg|png` krijgt
 * `<naam>.webp` (en `<naam>-klein.webp` voor smalle schermen) als die in assets/ staan (zie tools/shop-webp.py); geüploade
 * afbeeldingen en bestanden zonder WebP blijven een gewone img.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} reference 'asset:<bestand>' of 'media:<id>' (zie imageSrc).
 * @param {{ attributes?: string, sizes?: string }} [options] attributes = extra attributen voor de img (al ontsnapt, bijv. alt en loading), sizes = de sizes-waarde als er een kleine subartikel is.
 * @returns {string} De HTML, of een lege tekst als er geen afbeelding is.
 */
function imageHtml(root, reference, { attributes = '', sizes = '100vw' } = {}) {
  const source = imageSrc(root, reference);
  if (!source) return '';
  const img = `<img src="${source}"${attributes ? ` ${attributes}` : ''}>`;
  const [kind, name] = String(reference || '').split(':');
  const stem = kind === 'asset' ? /^([a-z0-9-]+)\.(?:jpg|png)$/i.exec(name || '') : null;
  if (!stem || !ASSET_NAMES.has(`${stem[1]}.webp`)) return img;
  const large = assetUrl(root, `${stem[1]}.webp`);
  const small = ASSET_NAMES.has(`${stem[1]}-klein.webp`) ? assetUrl(root, `${stem[1]}-klein.webp`) : '';
  const widths = IMAGE_WIDTHS[stem[1]] || [];
  const srcset = small && widths.length === 2 ? `${small} ${widths[0]}w, ${large} ${widths[1]}w` : large;
  return `<picture><source type="image/webp" srcset="${srcset}"${small && widths.length === 2 ? ` sizes="${sizes}"` : ''}>${img}</picture>`;
}

/** Breedte in pixels van de kleine en de grote WebP per standaardafbeelding (voor srcset). */
const IMAGE_WIDTHS = { 'hero-tuin': [720, 1440], 'banner-druppelslang': [600, 1000], 'banner-pomp': [600, 1000] };

/**
 * The parts of imageHtml() for the Vue pages (Melding: TAK-0163): the same choice between a plain image and a WebP picture, as data
 * with root-less addresses (the page adds its relative root).
 * @param {string} reference 'asset:<file>' or 'media:<id>' (see imageSrc).
 * @returns {?{ src: string, webp: ?{ sources: { src: string, width: number }[], withSizes: boolean } }} The image, or null without image; webp is set when the picture has a WebP source (one source without width, or two with their widths).
 */
function imageParts(reference) {
  const marker = '\u0000';
  const source = imageSrc(marker, reference);
  if (!source) return null;
  /**
   * Removes the marker from an address.
   * @param {string} address The address with the marker as root.
   * @returns {string} The root-less address.
   */
  const strip = (/** @type {string} */ address) => address.slice(marker.length);
  const [kind, name] = String(reference || '').split(':');
  const stem = kind === 'asset' ? /^([a-z0-9-]+)\.(?:jpg|png)$/i.exec(name || '') : null;
  if (!stem || !ASSET_NAMES.has(`${stem[1]}.webp`)) return { src: strip(source), webp: null };
  const large = strip(assetUrl(marker, `${stem[1]}.webp`));
  const small = ASSET_NAMES.has(`${stem[1]}-klein.webp`) ? strip(assetUrl(marker, `${stem[1]}-klein.webp`)) : '';
  const widths = IMAGE_WIDTHS[stem[1]] || [];
  const two = Boolean(small) && widths.length === 2;
  return { src: strip(source), webp: { sources: two ? [{ src: small, width: widths[0] }, { src: large, width: widths[1] }] : [{ src: large, width: 0 }], withSizes: two } };
}

/**
 * Het adres van een productafbeelding: een eigen afbeelding ('own:<id>') komt van
 * de shop zelf, anders is het het https-adres van het webshopproduct.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} image De waarde uit de catalogus ('own:<id>' of een https-adres).
 * @param {{ small?: boolean }} [options] small = de miniatuur voor een kaartje (alleen bij een eigen afbeelding; zonder miniatuur levert de server de gewone).
 * @returns {string} Het adres, ontsnapt voor in een attribuut.
 */
function productImageSrc(root, image, { small = false } = {}) {
  const text = String(image || '');
  return text.startsWith('own:') ? `${root}artikelfoto/${escapeHtml(text.slice(4))}${small ? '/klein' : ''}` : escapeHtml(text);
}

/**
 * Het adres van een knop uit Beheer: een volledig adres, een pad in de shop of de standaard.
 * @param {string} link De ingevoerde link (leeg = standaard).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} fallback De standaardbestemming (al met root).
 * @returns {string} Het adres, ontsnapt voor in een attribuut.
 */
function linkHref(link, root, fallback) {
  if (!link) return fallback;
  return escapeHtml(/^https?:/i.test(link) ? link : `${root}${link}`);
}

/**
 * Het telefoonnummer als tel:-link (06 → +316).
 * @param {string} phone Het nummer zoals getoond.
 * @returns {string} De link, of een lege tekst zonder cijfers.
 */
function phoneLink(phone) {
  const digits = String(phone).replace(/[^\d+]/g, '');
  if (!/\d/.test(digits)) return '';
  if (digits.startsWith('00')) return `tel:+${digits.slice(2)}`;
  return `tel:${digits.startsWith('0') ? `+31${digits.slice(1)}` : digits}`;
}

/** Pictogrammen (inline SVG, geen scripts of afbeeldingen nodig). */
const ICONS = {
  search: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>',
  cart: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.2 10.4a1 1 0 0 0 1 .8h8.6a1 1 0 0 0 1-.8L19.5 8H6"/><circle cx="9.5" cy="19" r="1.3"/><circle cx="17" cy="19" r="1.3"/></svg>',
  user: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.2-3.6 4.2-5 8-5s6.8 1.4 8 5"/></svg>',
  menu: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>',
  phone: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="6" rx="1.5"/><rect x="17" y="13" width="4" height="6" rx="1.5"/><path d="M19 19c0 1.5-1.5 2-4 2"/></svg>',
  admin: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13a8 8 0 0 1 16 0"/><path d="m12 13 4-5"/><circle cx="12" cy="13" r="1.4"/><path d="M4 13v4h16v-4"/></svg>',
  down: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
};

/** Pictogrammen voor de vertrouwensstrook (inline SVG). */
const ICONS_TRUST = {
  truck: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="17.5" cy="17.5" r="1.5"/></svg>',
  tag: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/></svg>',
  back: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 7 4 12l5 5"/><path d="M4 12h10a6 6 0 0 1 0 12"/></svg>',
  lock: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
};

/**
 * Adres van een bestand van de shop (CSS, afbeelding) met de versie erbij, zodat
 * een browser na een nieuwe versie nooit een oud bestand uit de cache gebruikt.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} name Bestandsnaam onder assets/.
 * @returns {string} Het adres, bijv. '../assets/winkel.css?v=1.3.8'.
 */
function assetUrl(root, name) {
  return `${root}assets/${name}?v=${SHOP_VERSION}`;
}

/**
 * Zin voor een aantal producten: "1 product" of "7 producten".
 * @param {number} count Het aantal.
 * @returns {string} De tekst.
 */
function productCount(count) {
  return `${count} ${count === 1 ? 'product' : 'producten'}`;
}

/**
 * Menu van de hoofdcategorieën. Op een breed scherm een balk met uitklappers en
 * per niveau een flyout (alleen CSS), op een smal scherm een menuknop met
 * ingeklapte niveaus (details/summary). De koppen van de hoofdcategorieën zijn
 * geen link: ze klappen alleen open.
 * @param {object[]} groups De hoofdcategorieën (slug, name, categories met children).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van beide menu's.
 */
function navigation(groups, root) {
  /**
   * De zichtbare (niet verborgen) categorieën uit een lijst.
   * @param {object[]} categories De categorieën.
   * @returns {object[]} De categorieën die in menu's getoond worden.
   */
  const visible = (categories) => categories.filter((category) => !category.hidden);
  /**
   * Lijstitems voor de balk: een link, bij subcategorieën met een flyout ernaast.
   * @param {object[]} categories De categorieën van één niveau.
   * @returns {string} HTML van de lijstitems.
   */
  const flyItems = (categories) => visible(categories).map((category) => {
    const link = `<a href="${root}categorie/${escapeHtml(category.slug)}/">${escapeHtml(category.name)}</a>`;
    const children = visible(category.children);
    return children.length ? `<li class="has-sub">${link}<ul class="nav-drop nav-fly">${flyItems(children)}</ul></li>` : `<li>${link}</li>`;
  }).join('');
  /**
   * Lijstitems voor het smalle menu: subcategorieën klappen open met "Alles in …" bovenaan.
   * @param {object[]} categories De categorieën van één niveau.
   * @returns {string} HTML van de lijstitems.
   */
  const foldItems = (categories) => visible(categories).map((category) => {
    const link = `<a href="${root}categorie/${escapeHtml(category.slug)}/">${escapeHtml(category.name)}</a>`;
    const children = visible(category.children);
    return children.length
      ? `<li><details><summary>${escapeHtml(category.name)}</summary><ul><li><a href="${root}categorie/${escapeHtml(category.slug)}/">Alles in ${escapeHtml(category.name)}</a></li>${foldItems(children)}</ul></details></li>`
      : `<li>${link}</li>`;
  }).join('');
  const extraPages = activeContent.pages.filter((page) => page.menu && page.slug !== 'over-ons');
  const wholesale = activeShop.wholesale ? `<li class="nav-about"><a href="${root}groothandel/">Groothandel</a></li>` : '';
  const about = `<li class="nav-about"><a href="${root}over-ons/">Over ons</a></li>${wholesale}${extraPages.map((page) => `<li class="nav-about"><a href="${root}pagina/${escapeHtml(page.slug)}/">${escapeHtml(page.title)}</a></li>`).join('')}`;
  const desktop = groups.map((group) => `<li class="nav-group"><span class="nav-heading" tabindex="0">${escapeHtml(group.name)}</span><ul class="nav-drop">${flyItems(group.categories)}</ul></li>`).join('');
  const mobile = groups.map((group) => `<li><details><summary>${escapeHtml(group.name)}</summary><ul>${foldItems(group.categories)}</ul></details></li>`).join('');
  return `<nav class="shop-nav" aria-label="Productgroepen"><ul class="nav-bar">${about}${desktop}<!--planner:${root}--></ul></nav>
<details class="shop-menu"><summary>${ICONS.menu}<span>Alle productgroepen</span></summary><ul>${activeShop.staff ? `<li><a href="${root}app/">Naar het beheer</a></li>` : ''}${mobile}${activeShop.wholesale ? `<li><a href="${root}groothandel/">Groothandel</a></li>` : ''}${extraPages.map((page) => `<li><a href="${root}pagina/${escapeHtml(page.slug)}/">${escapeHtml(page.title)}</a></li>`).join('')}<!--planner:${root}--></ul></details>`;
}

/**
 * De kopregels voor zoekmachines en delen: canonical-link, OpenGraph, Twitter-kaart, robots en JSON-LD.
 * Zonder webadres van de shop (activeShop.baseUrl) of zonder canonicalPath is er geen canonical en OpenGraph;
 * een pagina zonder canonicalPath (account, winkelwagen, zoeken, niet gevonden) krijgt noindex, en elke pagina zolang
 * de shop niet is vrijgegeven voor zoekmachines (activeShop.indexing, instelling shopSeo).
 * @param {{ title: string, description: string, canonicalPath: ?string, ogImage: string, ogType: string, jsonLd: object[], root: string }} input De gegevens van de pagina (zie layout).
 * @returns {string} De HTML-regels (leeg als er niets te zetten is).
 */
function seoHead({ title, description, canonicalPath, ogImage, ogType, jsonLd, root }) {
  const { baseUrl } = activeShop;
  const robots = canonicalPath == null || !activeShop.indexing ? '<meta name="robots" content="noindex, follow">\n' : '';
  // Zolang de shop niet is vrijgegeven voor zoekmachines: alleen noindex, geen canonical, OpenGraph of gestructureerde gegevens.
  if (!baseUrl || canonicalPath == null || !activeShop.indexing) return robots;
  const url = Seo.absoluteUrl(baseUrl, canonicalPath);
  const image = ogImage || Seo.absoluteUrl(baseUrl, assetUrl(root, 'aquatechshop-logo.png').replace(/^(\.\.\/)+/, ''));
  return `<link rel="canonical" href="${escapeHtml(url)}">
<meta property="og:site_name" content="${escapeHtml(SHOP_NAME)}">
<meta property="og:locale" content="nl_NL">
<meta property="og:type" content="${escapeHtml(ogType)}">
<meta property="og:title" content="${escapeHtml(title)}">
<meta property="og:description" content="${escapeHtml(description)}">
<meta property="og:url" content="${escapeHtml(url)}">
<meta property="og:image" content="${escapeHtml(image)}">
<meta name="twitter:card" content="${ogImage ? 'summary_large_image' : 'summary'}">
${Seo.jsonLdBlock(jsonLd)}`;
}

/**
 * De koopfunnel-gebeurtenissen van een lijst producten (alleen als Google Analytics aan staat).
 * @param {string} listName Naam van de lijst (categorie, "Zoekresultaten").
 * @param {object[]} products De getoonde producten.
 * @param {{ searchTerm?: string, resultCount?: number }} [search] De zoekopdracht en het totaal aantal resultaten.
 * @returns {object[]} De gebeurtenissen, leeg zonder Google Analytics.
 */
function listEventsOf(listName, products, search = {}) {
  if (!activeShop.analytics) return [];
  const items = products.map((product, index) => Analytics.itemOfProduct(product, analyticsPrice((product.subItems && product.subItems[0]) || product), { listName, index: index + 1 }));
  return Analytics.listEvents({ listName, items, ...search });
}

/**
 * De attributen op <body> waarmee `analytiek.js` na toestemming de metingen laadt: het meet-ID van Google Analytics en/of het
 * project-ID van Clarity, de klantgroep, het pad naar de privacyverklaring en de gebeurtenissen van de pagina. Zonder actieve
 * meting (instellingen uit of geen ID) is het resultaat leeg en staat er niets van deze diensten in de pagina.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object[]} events De gebeurtenissen van de pagina (zie shop-analytics.js).
 * @param {boolean} [privatePage] Of de pagina persoonsgegevens kan tonen (geen canonicalPath): dan wordt alle tekst voor Clarity gemaskeerd.
 * @returns {string} De attributen met een spatie ervoor, of een lege tekst.
 */
function analyticsAttributes(root, events, privatePage = false) {
  if (!activeShop.analytics && !activeShop.clarity) return '';
  const group = activeShop.wholesale ? 'groothandel' : activeShop.business ? 'zakelijk' : 'particulier';
  const json = activeShop.analytics ? Analytics.eventsJson(events) : '';
  const tools = `${activeShop.analytics ? ` data-shop-analytics="${escapeHtml(activeShop.analytics)}"` : ''}${activeShop.clarity ? ` data-shop-clarity="${escapeHtml(activeShop.clarity)}"` : ''}`;
  // Pagina's zonder canonicalPath (account, bestelling, afrekenen, retour, winkelwagen, zoeken) kunnen persoonsgegevens als tekst tonen: die gaan niet naar Clarity.
  const mask = privatePage ? ' data-clarity-mask="True"' : '';
  return `${tools}${mask} data-customer-group="${group}" data-privacy-url="${escapeHtml(root)}pagina/privacyverklaring/"${activeShop.staff ? ' data-internal="1"' : ''}${json ? ` data-shop-events="${escapeHtml(json)}"` : ''}`;
}

/**
 * De schakelaar in de kop om prijzen incl. of excl. btw te tonen (TAK-0028). Gewone links zonder script: ze onthouden de keuze en keren terug naar de pagina.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van de schakelaar.
 */
function vatSwitch(root) {
  const excl = Boolean(activeShop.exclVat);
  return `<nav class="vat-switch" aria-label="Prijzen tonen" title="Prijzen tonen inclusief of exclusief 21% btw"><a href="${root}btw/incl/"${excl ? '' : ' aria-current="true"'} rel="nofollow">Incl.<span class="vat-word"> btw</span></a><a href="${root}btw/excl/"${excl ? ' aria-current="true"' : ''} rel="nofollow">Excl.<span class="vat-word"> btw</span></a></nav>`;
}

/**
 * Het kader om elke pagina: kop met logo, zoeken, winkelwagen en account,
 * menu van productgroepen, inhoud en voet.
 * @param {{ root: string, title: string, description: string, body: string, groups: object[], query?: string, wide?: boolean, subItemScript?: boolean, script?: string|string[], refresh?: string, canonicalPath?: ?string, ogImage?: string, ogType?: string, jsonLd?: object[], events?: object[] }} options root = relatief pad naar de shop-startpagina, title, description (meta), body (HTML), groups = hoofdcategorieën voor menu en voet en query = ingevulde zoekterm en wide = de inhoud over de volle breedte (startpagina) en subItemScript = of de pagina het script voor de keuzelijsten van subartikelen laadt en script = de naam (of namen) van andere scripts uit de assets die de pagina laadt (leeg = geen) en refresh = een adres waar de pagina de bezoeker meteen heen stuurt (leeg = niet) en canonicalPath = het pad van de pagina vanaf de startpagina ('' = startpagina) voor de canonical-link, OpenGraph en zoekmachines (null = geen: de pagina is dan voor zoekmachines niet bedoeld en krijgt noindex) en ogImage = volledig adres van de afbeelding voor delen (leeg = het logo) en ogType = het OpenGraph-type ('website' of 'product') en jsonLd = Schema.org-objecten voor in de pagina en events = de koopfunnel-gebeurtenissen van de pagina (alleen gebruikt als Google Analytics aan staat, zie shop-analytics.js).
 * @returns {string} De volledige HTML-pagina.
 */
function layout({ root, title, description, body, groups, query = '', wide = false, subItemScript = false, script = '', refresh = '', canonicalPath = null, ogImage = '', ogType = 'website', jsonLd = [], events = [] }) {
  const home = root || './';
  const { site, pages } = activeContent;
  const phone = site.contact.phone;
  const phoneHref = phoneLink(phone);
  const nav = navigation(groups, root);
  const footerColumns = Knowledge.footerColumns(pages, Knowledge.todayOf());
  /**
   * De links van een kolom van de voet (pagina's die de beheerder erin zette) als lijstitems.
   * @param {'kennisbank'|'klantenservice'|'account'|'over-ons'} column De kolom.
   * @returns {string} De li-elementen.
   */
  const columnItems = (column) => footerColumns[column].map((link) => `<li><a href="${root}${escapeHtml(link.path)}">${escapeHtml(link.label)}</a></li>`).join('');
  const legalLinks = LEGAL_SLUGS.map((slug) => { const own = pages.find((page) => page.slug === slug); return `<a href="${root}pagina/${slug}/">${escapeHtml(own ? own.title : LEGAL_TITLES[slug])}</a>`; }).join('');
  return `<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(title)}</title>
<meta name="description" content="${escapeHtml(description)}">
<meta name="google-site-verification" content="F-Mvae4wYP79oJ8bT2t-gPrw6Jr-dgUAFkOBetYB1ic">
${seoHead({ title, description, canonicalPath, ogImage, ogType, jsonLd, root })}${refresh ? `<meta http-equiv="refresh" content="0;url=${escapeHtml(refresh)}">\n` : ''}<link rel="icon" type="image/png" href="${assetUrl(root, 'favicon.png')}">
<link rel="stylesheet" href="${assetUrl(root, 'brand.css')}">
<link rel="stylesheet" href="${assetUrl(root, 'winkel.css')}">
${nav.includes('nav-fly') ? `<script src="${assetUrl(root, 'menu.js')}" defer></script>\n` : ''}${subItemScript ? `<script src="${assetUrl(root, 'subartikelen.js')}" defer></script>\n` : ''}${[].concat(script || [], 'zoeksuggesties.js', body.includes('class="product-card"') ? 'kaartaantal.js' : [], activeShop.analytics || activeShop.clarity ? 'analytiek.js' : [], activeShop.captcha ? 'captcha.js' : []).map((name) => `<script src="${assetUrl(root, name)}" defer></script>\n`).join('')}</head>
<body${analyticsAttributes(root, events, canonicalPath == null)}>
${site.notice.enabled && site.notice.text ? `<div class="shop-notice kleur-${escapeHtml(site.notice.color || 'purple')}">${escapeHtml(site.notice.text)}</div>` : ''}
<header class="shop-head">
  <div class="shop-bar">
    <a class="shop-brand" href="${home}"><img src="${assetUrl(root, 'aquatechshop-logo.png')}" alt="Aquatechshop.nl" width="216" height="44"></a>
    <form class="shop-search" action="${root}zoeken/" method="get" role="search">
      <input type="search" name="q" value="${escapeHtml(query)}" placeholder="Zoek op product of artikelnummer" aria-label="Zoeken" maxlength="80" autocomplete="off" data-suggest="${root}zoeken/suggesties/">
      <button type="submit" aria-label="Zoeken">${ICONS.search}</button>
    </form>
    ${phone ? `<a class="shop-phone" href="${phoneHref}" aria-label="Klantenservice ${escapeHtml(phone)}">${ICONS.phone}<span><small>Klantenservice</small><strong>${escapeHtml(phone)}</strong></span></a>` : ''}
    <div class="shop-actions">
      ${vatSwitch(root)}
      ${activeShop.staff ? `<a class="shop-action shop-admin" href="${root}app/" title="Naar het beheer">${ICONS.admin}<span>Beheer</span></a>\n      ` : ''}<a class="shop-action" href="${root}account/" title="Inloggen of mijn account" aria-label="Account">${ICONS.user}<span>Account</span></a>
      ${activeShop.ordering
    ? `<a class="shop-action cart" href="${root}winkelwagen/" title="Naar je winkelwagen" aria-label="Winkelwagen, ${activeShop.cartCount} ${activeShop.cartCount === 1 ? 'artikel' : 'artikelen'}">${ICONS.cart}<span>Winkelwagen</span><b>${activeShop.cartCount}</b></a>`
    : `<span class="shop-action cart" aria-disabled="true" title="De winkelwagen volgt binnenkort">${ICONS.cart}<span>Winkelwagen</span><b>0</b></span>`}
    </div>
  </div>
  ${nav}
</header>
<main class="shop-main${wide ? ' wide' : ''}">
${body}
</main>
<footer class="shop-foot">
  <div class="foot-grid">
    <div><strong>Aquatechshop.nl</strong><p>${[site.contact.kvk && `K.v.k.: ${escapeHtml(site.contact.kvk)}`, site.contact.address && escapeHtml(site.contact.address), site.contact.email && `<a href="mailto:${escapeHtml(site.contact.email)}">${escapeHtml(site.contact.email)}</a>`, phone && `<a href="${phoneHref}">${escapeHtml(phone)}</a>`].filter(Boolean).join('<br>')}</p></div>
    ${footerColumns.kennisbank.length ? `<div><strong>Kennisbank</strong><ul>${columnItems('kennisbank')}</ul></div>` : ''}
    <div><strong>Klantenservice</strong><ul><li><a href="${root}contact/">Contact</a></li><li><a href="${root}pagina/veelgestelde-vragen/">Veelgestelde vragen</a></li><li><a href="${root}pagina/herroepingsrecht/">Retourbeleid</a></li><li><a href="${root}pagina/algemene-voorwaarden/">Algemene voorwaarden</a></li>${columnItems('klantenservice')}</ul></div>
    <div><strong>Account</strong><ul><li><a href="${root}account/">Mijn account</a></li><li><a href="${root}account/">Inloggen of registreren</a></li>${columnItems('account')}</ul></div>
    <div><strong>Over ons</strong><p>${escapeHtml(site.footer.about)}</p><p><a href="${root}over-ons/">Lees ons verhaal</a></p>${footerColumns['over-ons'].length ? `<ul>${columnItems('over-ons')}</ul>` : ''}</div>
  </div>
  <nav class="foot-legal" aria-label="Voorwaarden">${legalLinks}${activeShop.analytics || activeShop.clarity ? '<button type="button" class="link-button" data-consent-settings>Cookie-instellingen</button>' : ''}</nav>
  <div class="foot-note"><span>© ${new Date().getFullYear()} AquaTech · Alle rechten voorbehouden</span><span>${activeShop.business ? `Je ziet zakelijke prijzen: alle prijzen zijn ${activeShop.exclVat ? 'exclusief' : 'inclusief'} btw.` : `Alle prijzen zijn ${activeShop.exclVat ? 'exclusief' : 'inclusief'} btw.`}</span>${footerPayments(root)}</div>
</footer>
</body>
</html>
`;
}

/**
 * De prijs van een product; bij een artikelgroep met subartikelen "Vanaf" de laagste prijs.
 * @param {object} product Een product uit de catalogus.
 * @returns {string} De opgemaakte en ontsnapte prijs.
 */
function priceText(product) {
  const incl = activeShop.business && activeShop.exclVat ? ` <small class="price-incl">(incl. btw ${escapeHtml(formatPrice(product.priceBusinessIncl))})</small>` : '';
  const label = activeShop.business || activeShop.exclVat ? ` <small class="price-vat">${activeShop.exclVat ? 'excl.' : 'incl.'} btw</small>` : '';
  return `${product.subItems && product.subItems.length > 1 ? 'Vanaf ' : ''}${escapeHtml(formatPrice(shownPrice(product)))}${label}${incl}${promoNote(product)}`;
}

/**
 * De aanbieding bij een verlaagde prijs (TAK-0013): de oude prijs doorgestreept en een badge met het percentage en het bedrag, incl. of excl. btw naar de weergave.
 * Alleen voor een particulier; een zakelijke klant en een verhoging krijgen niets.
 * @param {{ promo?: ?{ percent: number, regularIncl: number, saveIncl: number } }} item Een product of subartikel uit de catalogus.
 * @returns {string} HTML, leeg zonder aanbieding.
 */
function promoNote(item) {
  if (activeShop.business || !item.promo || item.promo.percent < 1) return '';
  const excl = activeShop.exclVat;
  return ` <s class="price-old">${escapeHtml(formatPrice(excl ? item.promo.regularExcl : item.promo.regularIncl))}</s> <span class="badge-promo">Aanbieding -${item.promo.percent}% (${escapeHtml(formatPrice(excl ? item.promo.saveExcl : item.promo.saveIncl))})</span>`;
}

/**
 * De prijs die de bezoeker te zien krijgt: de zakelijke prijs voor een zakelijke klant, anders de gewone prijs; excl. of incl. btw naar de keuze van de bezoeker.
 * @param {{ priceIncl: number, priceExcl: number, priceBusiness: number, priceBusinessIncl: number }} item Een product of subartikel uit de catalogus.
 * @returns {number} De te tonen prijs.
 */
function shownPrice(item) {
  if (activeShop.business) return activeShop.exclVat ? item.priceBusiness : item.priceBusinessIncl;
  return activeShop.exclVat ? item.priceExcl : item.priceIncl;
}

/**
 * De prijs voor de meting (GA4): altijd zoals voor de klantgroep gebruikelijk, dus los van de gekozen weergave.
 * @param {{ priceIncl: number, priceBusiness: number }} item Een product of subartikel uit de catalogus.
 * @returns {number} De prijs voor de meting.
 */
function analyticsPrice(item) {
  return activeShop.business ? item.priceBusiness : item.priceIncl;
}

/**
 * Of de huidige bezoeker prijzen excl. btw ziet (voor pagina's in andere bestanden).
 * @returns {boolean} true bij prijzen excl. btw.
 */
function showsExclVat() {
  return Boolean(activeShop.exclVat);
}

/**
 * Het label achter de prijs en, voor een zakelijke klant, de kleine regel met de prijs incl. btw.
 * @param {{ priceBusinessIncl: number }} item Een product of subartikel uit de catalogus.
 * @returns {string} HTML: "incl. btw" of "excl. btw" met bij een zakelijke klant de regel "incl. btw € …".
 */
function vatLabel(item) {
  if (!activeShop.exclVat) return 'incl. btw';
  if (!activeShop.business) return 'excl. btw';
  return `excl. btw<br><small class="price-incl" data-sub-item-incl>incl. btw ${escapeHtml(formatPrice(item.priceBusinessIncl))}</small>`;
}

/**
 * Adres van de productpagina, bij een artikelgroep met een gekozen subartikel.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object} product Het product.
 * @param {object} [subartikel] De gekozen subartikel (alleen bij een artikelgroep).
 * @returns {string} Het relatieve adres.
 */
function productHref(root, product, subItem) {
  return `${root}product/${escapeHtml(product.slug)}/${subItem ? `?v=${encodeURIComponent(subItem.code)}` : ''}`;
}

/**
 * De voorraadtekst bij een artikel: "12 op voorraad" met voorraad (TAK-0156), anders "Op voorraad" of "Niet op voorraad".
 * @param {boolean} inStock Of het artikel te bestellen is.
 * @param {?number} [quantity] Het aantal te bestellen stuks, of null als dat onbekend is (geen voorraadbeheer).
 * @returns {string} De tekst.
 */
function stockText(inStock, quantity = null) {
  if (!inStock) return 'Niet op voorraad';
  return quantity !== null && quantity >= 1 ? `${quantity} op voorraad` : 'Op voorraad';
}

/**
 * De voorraadregel van een product of subartikel op een kaart: de eigen weergave van het artikel (TAK-0011), anders de
 * automatische tekst met het aantal. Eén plek voor de oude kaart en het Vue-model.
 * @param {Record<string, any>} item Product of subartikel uit de catalogus (inStock, stockQty, stockDisplay, stockDisplayDays).
 * @returns {{ text: string, state: 'in'|'out' }} De tekst en of de stip groen (in) of rood (out) is.
 */
function stockLabelOf(item) {
  const own = StockDisplay.displayOf(item.stockDisplay, item.stockDisplayDays, item.stockQty === undefined ? null : item.stockQty);
  if (own) return { text: own.text, state: own.available ? 'in' : 'out' };
  return { text: stockText(Boolean(item.inStock), item.stockQty === undefined ? null : item.stockQty), state: item.inStock ? 'in' : 'out' };
}

/**
 * Het formulier "Mail mij als hij weer binnen is" bij een artikel dat niet op voorraad is.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} code Artikelcode (van de gekozen subartikel).
 * @param {string} status De uitkomst van een eerdere aanmelding: `ja`, `fout` of leeg.
 * @returns {string} HTML van het blok.
 */
function stockAlertForm(root, code, status) {
  const message = status === 'ja' ? '<p class="form-info" role="status">Gelukt: je krijgt één mail zodra dit artikel weer te bestellen is.</p>'
    : status === 'fout' ? '<p class="form-error" role="alert">Aanmelden is niet gelukt. Controleer je e-mailadres en probeer het opnieuw.</p>' : '';
  return `<form class="stock-alert" id="voorraadmelding" method="post" action="${root}voorraadmelding/">
<h2>Mail mij als hij weer binnen is</h2>${message}
<input type="hidden" name="code" value="${escapeHtml(code)}">
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<label class="form-field"><span>E-mailadres</span><input name="email" type="email" required maxlength="200" autocomplete="email"><small>We mailen je één keer en wissen je adres daarna.</small></label>
${captchaFields('stock_alert')}
<button class="button" type="submit">Mail mij</button>
</form>`;
}

/**
 * De vertrouwensstrook op de beslismomenten (productpagina, winkelwagen, afrekenen): levertijd, gratis verzenden, retour, advies en
 * betalen. Alleen wat klopt: een punt zonder gegevens (geen drempel, geen telefoonnummer, geen online betalen) blijft weg.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {{ leadText?: string, freeFrom?: number, business?: boolean, online?: boolean }} [facts] De levertijd van de eerste bezorgmethode (leeg = onbekend), de gratis-vanaf-drempel (incl. btw), of de klant zakelijk is (geen herroepingsrecht) en of online betalen aan staat.
 * @returns {string} HTML van de strook, of leeg als er niets te melden is.
 */
function trustStrip(root, { leadText = '', freeFrom = 0, business = false, online = false } = {}) {
  const phone = activeContent.site.contact.phone;
  const items = [];
  if (leadText) items.push(`<li>${ICONS_TRUST.truck}<span>${escapeHtml(leadText)}</span></li>`);
  if (freeFrom > 0) items.push(`<li>${ICONS_TRUST.tag}<span>Gratis bezorgd vanaf ${escapeHtml(formatPrice(freeFrom))}${business ? ' (incl. btw)' : ''}</span></li>`);
  if (!business) items.push(`<li>${ICONS_TRUST.back}<span><a href="${root}pagina/herroepingsrecht/">14 dagen bedenktijd</a> voor consumenten</span></li>`);
  if (phone) items.push(`<li>${ICONS.phone}<span>Advies van vakmensen: <a href="${escapeHtml(phoneLink(phone))}">${escapeHtml(phone)}</a></span></li>`);
  if (online) items.push(`<li>${ICONS_TRUST.lock}<span>Veilig betalen met iDEAL en andere methodes</span></li>`);
  return items.length ? `<ul class="trust-strip" aria-label="Waarom bij ons bestellen">${items.join('')}</ul>` : '';
}

/**
 * Het formulier om een artikel in de winkelwagen te leggen (alleen als bestellen aan staat; anders een uitgeschakelde knop).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} code Artikelnummer van het artikel (of van de gekozen subartikel).
 * @param {boolean} inStock Of het artikel op voorraad is.
 * @param {string} className Klasse van het formulier.
 * @param {?object} [item] Het artikel als GA4-artikel (shop-analytics.js, itemOf) voor de gebeurtenis add_to_cart; leeg zonder Google Analytics.
 * @returns {string} HTML.
 */
function orderForm(root, code, inStock, className, item = null) {
  if (!activeShop.ordering) return `<div class="${className}"><input type="number" value="1" min="1" aria-label="Aantal" disabled><button class="button" type="button" disabled>In winkelwagen</button></div>`;
  const itemData = item && activeShop.analytics ? ` data-item="${escapeHtml(JSON.stringify(item))}"` : '';
  return `<form class="${className}" method="post" action="${root}winkelwagen/"${itemData}>
      <input type="hidden" name="action" value="add"><input type="hidden" name="code" value="${escapeHtml(code)}" data-order-code>
      <input type="number" name="qty" value="1" min="1" max="99" aria-label="Aantal"${inStock ? '' : ' disabled'}><button class="button" type="submit"${inStock ? '' : ' disabled'}>In winkelwagen</button>
    </form>`;
}

/**
 * De verpakkingen van de getoonde producten in een lijst, in één keer opgehaald (alleen artikelen zonder subartikelen).
 * @param {?Function} packagingsForMany Haalt de verpakkingen per artikelcode op (storefront.js); leeg = geen verpakkingen.
 * @param {object[]} shown De producten op deze pagina.
 * @returns {Map<string, object[]>} Per artikelcode de keuzes; een artikel zonder keuze ontbreekt.
 */
function packagingsOfShown(packagingsForMany, shown) {
  if (!packagingsForMany) return new Map();
  return packagingsForMany(shown.filter((product) => !(product.subItems || []).length).map((product) => product.code));
}

/**
 * De kaart van een product in een overzicht: foto met voorraadlabel, naam, (bij een artikelgroep) de keuzelijst met
 * uitvoeringen, prijs, voorraad en een aantal-veld met de knop "In winkelwagen". Elk artikel
 * heeft dezelfde kaart; alleen de keuzelijst is er alleen voor een artikelgroep met subartikelen.
 * Zonder script kiest de bezoeker met de knop Kies (opent de productpagina van die uitvoering);
 * met het script wisselen artikelnummer, prijs, voorraad en winkelwagenknop direct.
 * @param {object} product Een product uit de catalogus (bij een artikelgroep met subartikelen en attributeName).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object[]} [packagings] De verpakkingen die de bezoeker bij dit artikel mag kiezen (zie packagingsForMany in storefront.js); alleen voor een artikel zonder subartikelen. Met verpakkingen krijgt de kaart een keuzelijst Verpakking: de hoofdprijs volgt de keuze en eronder staat de prijs per stuk met het voordeel.
 * @returns {string} HTML van de kaart.
 */
function productCard(product, root, packagings = []) {
  const subItems = product.subItems || [];
  const selected = subItems.length ? (subItems.find((subItem) => subItem.inStock) || subItems[0]) : product;
  const href = productHref(root, product, subItems.length ? selected : null);
  const image = product.image ? `<img src="${productImageSrc(root, product.image, { small: true })}" alt="" loading="lazy">` : '<span class="no-image" aria-hidden="true"></span>';
  const options = subItems.map((subItem) => `<option value="${escapeHtml(subItem.code)}" data-code="${escapeHtml(subItem.code)}" data-meta="${escapeHtml(subItem.meta)}" data-price="${escapeHtml(formatPrice(shownPrice(subItem)))}" ${activeShop.business && activeShop.exclVat ? ` data-price-incl="${escapeHtml(formatPrice(subItem.priceBusinessIncl))}"` : ''} data-stock="${subItem.inStock ? 'in' : 'out'}" data-stock-label="${escapeHtml(stockLabelOf(subItem).text)}" data-stock-state="${stockLabelOf(subItem).state}" data-value="${escapeHtml(String(shownPrice(subItem)))}" data-label="${escapeHtml(subItem.label)}" data-href="${productHref(root, product, subItem)}"${subItem === selected ? ' selected' : ''}>${escapeHtml(subItem.label)}</option>`).join('');
  const picker = subItems.length ? `<form class="sub-item-pick" method="get" action="${root}product/${escapeHtml(product.slug)}/">
    <label>${escapeHtml(product.attributeName)}<select name="v" data-sub-item-select>${options}</select></label>
    <span class="sub-item-count">${subItems.length} subartikelen</span>
    <button class="button secondary sub-item-go" type="submit">Kies</button>
  </form>
  <p class="sub-item-meta">Artikelnr.: <span data-sub-item-code>${escapeHtml(selected.code)}</span><span data-sub-item-meta>${selected.meta ? ` | ${escapeHtml(selected.meta)}` : ''}</span></p>` : '';
  // Verpakkingskeuze (zelfde uiterlijk als de Maat-keuzelijst): per optie de totaalprijs en de regel met prijs per stuk en voordeel.
  const packagingOptions = !subItems.length && packagings.length ? packagings.map((packaging) => {
    const note = PackPrice.noteOf({ unitPrice: packaging.unitPrice, packPrice: packaging.price, factor: packaging.factor }, product.unit, formatPrice);
    return `<option value="${escapeHtml(packaging.packCode)}" data-code="${escapeHtml(packaging.cartCode)}" data-price="${escapeHtml(formatPrice(packaging.price))}" data-per="${escapeHtml(note.per)}" data-benefit="${escapeHtml(note.benefit)}" data-stock="${packaging.inStock ? 'in' : 'out'}"${packaging.staffOnly ? ' disabled' : ''}>${escapeHtml(packaging.name)} (${packaging.factor} ${escapeHtml(product.unit)}) \u2013 ${escapeHtml(formatPrice(packaging.price))}</option>`;
  }).join('') : '';
  const packagingPicker = packagingOptions ? `<form class="sub-item-pick" method="get" action="${root}product/${escapeHtml(product.slug)}/">
    <label>Verpakking<select name="p" data-pack-select><option value="" data-code="${escapeHtml(product.code)}" data-price="${escapeHtml(formatPrice(shownPrice(product)))}" data-stock="${product.inStock ? 'in' : 'out'}" data-stock-label="${escapeHtml(stockLabelOf(product).text)}" data-stock-state="${stockLabelOf(product).state}" selected>Per ${escapeHtml(product.unit)} \u2013 ${escapeHtml(formatPrice(shownPrice(product)))}</option>${packagingOptions}</select></label>
    <button class="button secondary sub-item-go" type="submit">Kies</button>
  </form>` : '';
  return `<article class="product-card"${subItems.length ? ' data-sub-item-row' : ''}${packagingPicker ? ' data-pack-row' : ''}>
  <a class="product-image" href="${href}" data-sub-item-link tabindex="-1" aria-hidden="true">${image}</a>
  <a class="product-name" href="${href}" data-sub-item-link title="${escapeHtml(product.name)}">${escapeHtml(product.name)}</a>
  ${picker || packagingPicker || `<p class="card-sku">Artikelnr. ${escapeHtml(product.code)}</p>`}
  <p class="stock ${stockLabelOf(selected).state}" data-sub-item-stock>${escapeHtml(stockLabelOf(selected).text)}</p>
  <div class="product-foot">
    <p class="product-price"><strong data-sub-item-price data-pack-price>${escapeHtml(formatPrice(shownPrice(selected)))}</strong> <small>${vatLabel(selected)}</small></p>
    ${packagingPicker ? '<p class="pack-note" data-pack-note hidden><span data-pack-per></span> <span class="pack-benefit" data-pack-benefit></span></p>' : ''}
    ${orderForm(root, selected.code, selected.inStock, 'card-order', Analytics.itemOfProduct({ code: selected.code, name: product.name, categoryName: product.categoryName }, analyticsPrice(selected), { subItem: subItems.length ? selected.label : '' }))}
  </div>
</article>`;
}

/**
 * Het label "3 subartikelen" voor een artikelgroep met subartikelen, zodat de bezoeker in een lijst ziet dat er keuze is.
 * @param {object} product Een product uit de catalogus.
 * @returns {string} HTML van het label, of leeg als het product geen subartikelen heeft.
 */
function subItemBadge(product) {
  return product.subItems && product.subItems.length > 1 ? `<span class="sub-item-badge">${product.subItems.length} subartikelen</span>` : '';
}

/**
 * Eerste product met foto per hoofdcategorie, voor de tegels in de assortimentsbalk.
 * @param {object} group De hoofdcategorie (slug).
 * @param {object[]} products Alle producten.
 * @returns {object|undefined} Een product met foto, bij voorkeur op voorraad.
 */
function groupShowcase(group, products) {
  const own = products.filter((product) => product.groupSlug === group.slug && product.image);
  return own.find((product) => product.inStock) || own[0];
}

/**
 * Kleine productregel (foto, naam, prijs) in de kolommen onder de populaire producten.
 * @param {object} product Het product.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van de regel.
 */
function productRow(product, root) {
  const cardStock = stockLabelOf(product);
  return `<a class="product-row" href="${root}product/${escapeHtml(product.slug)}/"><span class="product-image"><img src="${productImageSrc(root, product.image, { small: true })}" alt="" loading="lazy"></span><span class="product-row-text"><span class="product-name" title="${escapeHtml(product.name)}">${escapeHtml(product.name)}</span><span class="product-price">${priceText(product)}</span>${subItemBadge(product)}<span class="stock ${cardStock.state}">${escapeHtml(cardStock.text)}</span></span></a>`;
}

/**
 * Het aanvraagformulier voor een zakelijk account op de startpagina (bedrijfsnaam,
 * e-mail, telefoon en een bericht). Het veld "website" blijft leeg voor bezoekers
 * (valstrik voor robots).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {string} sent Uitkomst van een verstuurde aanvraag: 'ja', 'fout' of leeg.
 * @returns {string} HTML van het formulier of de bevestiging.
 */
function businessForm(root, sent) {
  if (sent === 'ja') return '<div class="business-form" id="zakelijk"><p class="business-sent">Bedankt voor je aanvraag. We nemen zo snel mogelijk contact met je op.</p></div>';
  return `<form class="business-form" id="zakelijk" method="post" action="${root}zakelijk-aanvraag/">
${sent === 'fout' ? '<p class="error" role="alert">Versturen is niet gelukt. Controleer je gegevens en probeer het opnieuw, of bel ons.</p>' : ''}
<label>Bedrijfsnaam*<input name="company" required maxlength="120" autocomplete="organization"></label>
<label>E-mail*<input type="email" name="email" required maxlength="120" autocomplete="email"></label>
<label>Telefoonnummer*<input type="tel" name="phone" required maxlength="30" autocomplete="tel"></label>
<label>Bericht (optioneel)<textarea name="message" rows="4" maxlength="1000"></textarea></label>
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
${captchaFields('business_request')}
<button class="button" type="submit">Verstuur</button>
</form>`;
}

/**
 * Het volledige adres van de afbeelding bovenaan de startpagina, voor delen op social media en in zoekresultaten.
 * @param {string} reference 'asset:<bestand>' of 'media:<id>' (zie imageSrc).
 * @returns {string} Het volledige adres, leeg zonder webadres van de shop of zonder afbeelding.
 */
function homeImage(reference) {
  const source = imageSrc('', reference);
  return activeShop.baseUrl && source ? Seo.absoluteUrl(activeShop.baseUrl, source) : '';
}

/**
 * De gestructureerde gegevens van de startpagina: het bedrijf (Nunspeet) en de website met zoekfunctie.
 * @param {string} heroReference De afbeelding bovenaan de startpagina (voor het bedrijfsbeeld).
 * @returns {object[]} De Schema.org-objecten (leeg zonder webadres van de shop).
 */
function homeJsonLd(heroReference) {
  return activeShop.baseUrl ? Seo.organizationJsonLd(activeContent.site, activeShop.baseUrl, SHOP_NAME, homeImage(heroReference)) : [];
}

/**
 * Het blok dat de gratis planner aanprijst: ontwerp de beregening en bestel de complete lijst in één keer. De server vervangt het
 * merkteken door het blok als de planner aan staat (anders blijft er niets over), zodat de pagina's er niet van afhangen.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} Het merkteken `<!--planner-promo:…-->`.
 */
function plannerPromoMark(root) {
  return `<!--planner-promo:${root}-->`;
}

/**
 * Of een hoofdcategorie over beregening gaat (daar past de plannerpromotie): de naam of het adres bevat "beregening".
 * @param {{ slug?: string, name?: string }} group De hoofdcategorie.
 * @returns {boolean} true als het een beregeningscategorie is.
 */
function isIrrigationGroup(group) {
  return /beregening/i.test(`${group.slug || ''} ${group.name || ''}`);
}

/**
 * Startpagina in de opzet van aquatechshop.nl: foto met kop, assortimentsbalk,
 * populaire producten, producten per hoofdcategorie, voordelen, merken en een
 * oproep voor een zakelijk account.
 * @param {{ products: object[], groups: object[], featured: object[] }} catalog De catalogus.
 * @returns {string} De HTML-pagina.
 */
function homePage(catalog) {
  const root = '';
  const first = catalog.groups[0];
  const { hero, banners: bannerBlock, columns: columnBlock, quote: quoteBlock, benefits: benefitBlock, brands: brandBlock, business: businessBlock } = activeContent.site;
  const heroButton = hero.button || (hero.title && first ? `Bekijk ${first.name.toLowerCase()}` : '');
  const heroHref = linkHref(hero.link, root, first ? `groep/${escapeHtml(first.slug)}/` : '');
  const heroImage = imageSrc(root, hero.image);
  const intro = `<section class="home-hero">${heroImage ? imageHtml(root, hero.image, { attributes: `alt=""${hero.image === DEFAULT_SITE.hero.image ? ' width="1440" height="419" fetchpriority="high"' : ''}` }) : ''}${hero.title || hero.text || heroButton ? `<div class="home-hero-text">${hero.title ? `<h1>${escapeHtml(hero.title)}</h1>` : ''}${hero.text ? `<p>${escapeHtml(hero.text)}</p>` : ''}${heroButton && heroHref ? `<a class="button" href="${heroHref}">${escapeHtml(heroButton)}</a>` : ''}</div>` : ''}</section>`;
  if (!catalog.products.length) return layout({ root, groups: catalog.groups, wide: true, canonicalPath: '', jsonLd: homeJsonLd(hero.image), ogImage: homeImage(hero.image), title: `${SHOP_NAME} – alles voor uw tuinberegening`, description: 'Sproeiers, druppelslang, leidingen en pompen voor tuinberegening van AquaTech Service.', body: `${intro}<div class="wrap"><p class="muted">De webshop wordt gevuld. Kom snel terug.</p></div>` });
  const tiles = catalog.groups.map((group) => {
    const showcase = groupShowcase(group, catalog.products);
    return `<a class="assortment-tile" href="groep/${escapeHtml(group.slug)}/"><span class="product-image">${showcase ? `<img src="${productImageSrc(root, showcase.image, { small: true })}" alt="" loading="lazy">` : '<span class="no-image" aria-hidden="true"></span>'}</span><span>${escapeHtml(group.name)}</span></a>`;
  }).join('');
  const assortment = `<section class="assortment"><div class="wrap assortment-inner"><div class="assortment-title"><h2>Assortiment</h2><p>Alles voor jouw project</p></div><div class="assortment-strip">${tiles}</div></div></section>`;
  /**
   * Een raster met productkaarten.
   * @param {object[]} list De producten.
   * @returns {string} HTML van het raster.
   */
  const grid = (list) => `<div class="product-grid">\n${list.map((product) => productCard(product, root)).join('\n')}\n</div>`;
  // Meest verkocht (webshopverkopen) en Populaire producten als tabbladen zonder script (keuzerondjes); zonder verkopen alleen Populaire producten.
  const popular = catalog.bestsellers.length && catalog.featured.length
    ? `<section class="wrap home-tabs"><input type="radio" name="home-tab" id="tab-best" checked><input type="radio" name="home-tab" id="tab-popular"><div class="tab-labels"><label for="tab-best">Meest verkocht</label><label for="tab-popular">Populaire producten</label></div><div class="tab-panel panel-best">${grid(catalog.bestsellers)}</div><div class="tab-panel panel-popular">${grid(catalog.featured)}</div></section>`
    : catalog.featured.length ? `<section class="wrap"><h2 class="centered">Populaire producten</h2>\n${grid(catalog.featured)}</section>` : '';
  const banners = bannerBlock.enabled && bannerBlock.items.length ? `<section class="home-banners">${bannerBlock.items.map((item) => {
    const href = linkHref(item.link, root, '');
    const inner = `${imageHtml(root, item.image, { attributes: 'alt="" loading="lazy"', sizes: '(max-width: 800px) 100vw, 50vw' })}<span class="home-banner-text">${item.title ? `<strong>${escapeHtml(item.title)}</strong>` : ''}${item.button ? `<span class="button">${escapeHtml(item.button)}</span>` : ''}</span>`;
    return href ? `<a class="home-banner" href="${href}">${inner}</a>` : `<div class="home-banner">${inner}</div>`;
  }).join('')}</section>` : '';
  // Een subartikelcode verwijst naar de artikelgroep waar het subartikel onder valt.
  const byCode = new Map(catalog.products.map((product) => [product.code, product]));
  const bySlug = new Map(catalog.products.map((product) => [product.slug, product]));
  for (const subItem of catalog.subItemProducts || []) {
    if (!byCode.has(subItem.code) && bySlug.has(subItem.articleGroupSlug)) byCode.set(subItem.code, bySlug.get(subItem.articleGroupSlug));
  }
  const columns = columnBlock.enabled ? columnBlock.items.map((column) => {
    const group = catalog.groups.find((candidate) => candidate.slug === column.group);
    const items = column.codes.length
      ? column.codes.map((code) => byCode.get(code)).filter((product) => product && product.image)
      : group ? catalog.products.filter((product) => product.groupSlug === group.slug && product.image).slice(0, 3) : [];
    return { column, group, items };
  }) : [];
  const perGroup = columns.length ? `<section class="wrap"><div class="group-columns">${columns.map(({ column, group, items }) => `<div><h2>${group ? `<a href="groep/${escapeHtml(group.slug)}/">${escapeHtml(column.title)}</a>` : escapeHtml(column.title)}</h2>${items.length ? items.map((product) => productRow(product, root)).join('') : '<p class="muted">Binnenkort meer producten.</p>'}</div>`).join('')}</div></section>` : '';
  const benefits = benefitBlock.enabled && benefitBlock.items.length ? `<section class="benefits"><div class="wrap benefits-inner">${benefitBlock.items.map((item) => `<div class="benefit">${item.image ? `<img src="${imageSrc(root, item.image)}" alt="" width="50" height="50" loading="lazy">` : ''}<div><strong>${escapeHtml(item.title)}</strong><span>${escapeHtml(item.text)}</span></div></div>`).join('')}</div></section>` : '';
  const brands = brandBlock.enabled && brandBlock.items.length ? `<section class="wrap">${brandBlock.title ? `<h2 class="centered">${escapeHtml(brandBlock.title)}</h2>` : ''}<div class="brands">${brandBlock.items.map((item) => `<img src="${imageSrc(root, item.image)}" alt="${escapeHtml(item.name)}" height="70" loading="lazy">`).join('')}</div></section>` : '';
  // De tekst uit Beheer is de kop; het laatste woord krijgt een accentkleur. De drie kernpunten zijn vaste tekst.
  const quoteWords = quoteBlock.enabled && quoteBlock.text ? String(quoteBlock.text).trim().split(/\s+/) : [];
  const quoteLast = quoteWords.length > 1 ? quoteWords.pop() : '';
  const quote = quoteWords.length || quoteLast ? `<section class="home-quote"><div class="home-quote-card"><h2>${escapeHtml(quoteWords.join(' '))}${quoteLast ? ` <em>${escapeHtml(quoteLast)}</em>` : ''}</h2><ul class="home-quote-points"><li><b>Topmerken</b><span>Alleen merken die hun waarde bewezen hebben.</span></li><li><b>Jaren bruikbaar</b><span>Producten die langer meegaan, dus minder vervangen.</span></li><li><b>Advies van de specialist</b><span>We helpen je kiezen wat bij je project past.</span></li></ul></div></section>` : '';
  const businessImage = imageSrc(root, businessBlock.image);
  const businessHref = linkHref(businessBlock.link, root, `${root}registreren/`);
  const withForm = Boolean(businessBlock.form && activeShop.businessForm);
  const business = businessBlock.enabled ? `<section class="business${withForm ? ' with-form' : ''}">${businessImage ? imageHtml(root, businessBlock.image, { attributes: 'alt="" loading="lazy"' }) : ''}<div class="business-text"><h2>${escapeHtml(businessBlock.title)}</h2>${businessBlock.text ? `<p>${escapeHtml(businessBlock.text)}</p>` : ''}${businessBlock.button && !withForm ? `<a class="button" href="${businessHref}">${escapeHtml(businessBlock.button)}</a>` : ''}</div>${withForm ? businessForm(root, activeShop.businessSent) : ''}</section>` : '';
  return layout({ root, wide: true, canonicalPath: '', subItemScript: [...catalog.bestsellers, ...catalog.featured].some((product) => product.subItems), jsonLd: homeJsonLd(hero.image), ogImage: homeImage(hero.image), title: `${SHOP_NAME} – alles voor uw tuinberegening`, description: 'Sproeiers, druppelslang, leidingen en pompen voor tuinberegening van AquaTech Service.', body: `${intro}\n${assortment}\n${plannerPromoMark(root)}\n${popular}\n${banners}\n${perGroup}\n${benefits}\n${brands}\n${quote}\n${business}`, groups: catalog.groups });
}

/**
 * Keuze tussen alle producten en alleen wat op voorraad is (uit de voorraad van het systeem).
 * @param {boolean} onlyInStock Of nu alleen wat op voorraad is getoond wordt.
 * @param {string} allQuery Querystring voor alle producten (zonder vraagteken, kan leeg zijn).
 * @param {string} stockQuery Querystring voor alleen op voorraad (zonder vraagteken).
 * @param {boolean} [preview] Of het conceptvoorbeeld (`?voorbeeld=1`) in de links behouden blijft.
 * @returns {string} HTML van de keuze.
 */
function stockFilter(onlyInStock, allQuery, stockQuery, preview = false) {
  if (preview) {
    allQuery = [allQuery, 'voorbeeld=1'].filter(Boolean).join('&amp;');
    stockQuery = `${stockQuery}&amp;voorbeeld=1`;
  }
  return `<p class="stock-filter">Toon: <a href="./${allQuery ? `?${allQuery}` : ''}"${onlyInStock ? '' : ' aria-current="true"'}>Alles</a> · <a href="./?${stockQuery}"${onlyInStock ? ' aria-current="true"' : ''}>Alleen op voorraad</a></p>`;
}

/** Aantal producten per pagina op een categoriepagina. */
const PAGE_SIZE = 24;
/** Sorteringen op een categoriepagina: sleutel in de adresbalk en tekst. */
const SORTS = [
  { key: '', label: 'Op naam' },
  { key: 'prijs-laag', label: 'Prijs: laag - hoog' },
  { key: 'prijs-hoog', label: 'Prijs: hoog - laag' },
];

/**
 * De intro van een categorie als HTML: alinea's, met "## kop" als tussenkop.
 * @param {string} intro De tekst; alinea's gescheiden door een lege regel.
 * @returns {string} HTML, leeg zonder tekst.
 */
function introHtml(intro) {
  return String(intro || '').split(/\n\s*\n/).map((part) => part.trim()).filter(Boolean)
    .map((part) => (part.startsWith('## ') ? `<h2>${escapeHtml(part.slice(3))}</h2>` : `<p>${escapeHtml(part)}</p>`)).join('\n');
}

/**
 * Zoekt een categorie met haar voorouders in de categorieën van een hoofdcategorie.
 * @param {object[]} categories De categorieën van één niveau (met children).
 * @param {string} slug De gezochte categorie.
 * @returns {?object[]} De keten van de bovenste categorie tot de gezochte, of null.
 */
function chainTo(categories, slug) {
  for (const category of categories) {
    if (category.slug === slug) return [category];
    const below = chainTo(category.children, slug);
    if (below) return [category, ...below];
  }
  return null;
}

/**
 * Het blok "Categorie" in de zijbalk: de categorieën van de hoofdcategorie, met de subcategorieën
 * uitgeklapt langs het pad naar de huidige pagina.
 * @param {object[]} categories De categorieën van één niveau.
 * @param {Set<string>} open Slugs van categorieën waarvan de subcategorieën getoond worden (het pad naar de huidige).
 * @param {string} current Slug van de huidige categorie (leeg op de pagina van een hoofdcategorie).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van de lijst.
 */
function sideTree(categories, open, current, root) {
  const items = categories.filter((category) => !category.hidden).map((category) => {
    const children = category.children.filter((child) => !child.hidden);
    const here = category.slug === current;
    return `<li><a href="${root}categorie/${escapeHtml(category.slug)}/"${here ? ' aria-current="page"' : ''}>${escapeHtml(category.name)}</a>${children.length && open.has(category.slug) ? sideTree(children, open, current, root) : ''}</li>`;
  }).join('');
  return `<ul>${items}</ul>`;
}

/**
 * Pagina van een hoofdcategorie of categorie in de opzet van aquatechshop.nl: kruimelpad,
 * zijbalk met categorieën en prijsfilter, intro, blokken van de subcategorieën en (als er
 * producten direct in de categorie zitten) de producten met sortering en paginering.
 * @param {{ group: object, category?: ?object, products?: object[], groups: object[], options?: { onlyInStock?: boolean, min?: ?number, max?: ?number, sort?: string, page?: number, preview?: boolean } }} input group = de hoofdcategorie, category = de categorie (leeg op de pagina van de hoofdcategorie zelf), products = de producten die direct in de categorie zitten, groups = alle hoofdcategorieën en options = de gekozen filters en sortering.
 * @returns {string} De HTML-pagina.
 */
function browsePage({ group, category = null, products = [], groups, options = {} }) {
  const root = '../../';
  const { onlyInStock = false, min = null, max = null, sort = '', preview = false } = options;
  const subject = category || group;
  const children = (category ? category.children : group.categories).filter((child) => !child.hidden);
  const chain = category ? chainTo(group.categories, category.slug) || [category] : [];
  const open = new Set(chain.map((item) => item.slug));
  /**
   * Adres met de gekozen filters, met enkele wijzigingen.
   * @param {Object<string, ?(string|number)>} changes Waarden die anders zijn dan nu (leeg of null = weglaten).
   * @returns {string} Een relatief adres, "./" zonder filters.
   */
  const link = (changes) => {
    const values = { voorraad: onlyInStock ? '1' : '', min: min ?? '', max: max ?? '', sorteer: sort, pagina: '', voorbeeld: preview ? '1' : '', ...changes };
    const query = Object.entries(values).filter(([, value]) => value !== '' && value != null).map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&amp;');
    return `./${query ? `?${query}` : ''}`;
  };
  const filtered = products.filter((product) => (!onlyInStock || product.inStock)
    && (min == null || shownPrice(product) >= min) && (max == null || shownPrice(product) <= max));
  const ordered = sort === 'prijs-laag' ? [...filtered].sort((left, right) => shownPrice(left) - shownPrice(right))
    : sort === 'prijs-hoog' ? [...filtered].sort((left, right) => shownPrice(right) - shownPrice(left)) : filtered;
  const pageCount = Math.max(1, Math.ceil(ordered.length / PAGE_SIZE));
  const page = Math.min(Math.max(1, Number(options.page) || 1), pageCount);
  const shown = ordered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
  const packagingsOf = packagingsOfShown(options.packagingsForMany, shown);

  const crumbs = [`<a href="${root}">Shop</a>`, category ? `<a href="${root}groep/${escapeHtml(group.slug)}/">${escapeHtml(group.name)}</a>` : `<span>${escapeHtml(group.name)}</span>`,
    ...chain.map((item, position) => (position === chain.length - 1 ? `<span>${escapeHtml(item.name)}</span>` : `<a href="${root}categorie/${escapeHtml(item.slug)}/">${escapeHtml(item.name)}</a>`))].join(' › ');
  const priceForm = `<form class="price-filter" action="./" method="get">
  <label>Van <input type="number" name="min" min="0" step="0.01" inputmode="decimal" value="${min == null ? '' : escapeHtml(min)}" placeholder="Min. prijs"></label>
  <label>Tot <input type="number" name="max" min="0" step="0.01" inputmode="decimal" value="${max == null ? '' : escapeHtml(max)}" placeholder="Max. prijs"></label>
  ${onlyInStock ? '<input type="hidden" name="voorraad" value="1">' : ''}${sort ? `<input type="hidden" name="sorteer" value="${escapeHtml(sort)}">` : ''}${preview ? '<input type="hidden" name="voorbeeld" value="1">' : ''}
  <button class="button" type="submit">Filter</button>${min != null || max != null ? ` <a href="${link({ min: '', max: '' })}">Wis prijs</a>` : ''}
</form>`;
  const side = `<aside class="browse-side"><h2>Categorie</h2>${sideTree(group.categories, open, category ? category.slug : '', root)}${products.length ? `<h2>Prijs</h2>${priceForm}` : ''}</aside>`;
  const blocks = children.length ? `<div class="cat-blocks">${children.map((child) => `<a class="cat-block" href="${root}categorie/${escapeHtml(child.slug)}/"><span class="cat-block-image">${child.image ? `<img src="${imageSrc(root, child.image)}" alt="" loading="lazy">` : '<span class="no-image" aria-hidden="true"></span>'}</span><strong>${escapeHtml(child.name)}</strong><span>${productCount(child.count)}</span></a>`).join('')}</div>` : '';
  const sorting = SORTS.map((item) => `<a href="${link({ sorteer: item.key })}"${item.key === sort ? ' aria-current="true"' : ''}>${escapeHtml(item.label)}</a>`).join(' · ');
  const pages = pageCount > 1 ? `<nav class="pager" aria-label="Pagina's">${Array.from({ length: pageCount }, (_, index) => `<a href="${link({ pagina: index === 0 ? '' : index + 1 })}"${index + 1 === page ? ' aria-current="page"' : ''}>${index + 1}</a>`).join('')}${page < pageCount ? `<a href="${link({ pagina: page + 1 })}">Volgende</a>` : ''}</nav>` : '';
  const list = products.length ? `<div class="browse-toolbar"><p>${ordered.length ? `Resultaat ${(page - 1) * PAGE_SIZE + 1}–${(page - 1) * PAGE_SIZE + shown.length} van de ${ordered.length} ${ordered.length === 1 ? 'resultaat' : 'resultaten'}` : 'Geen resultaten'}</p>
<p class="stock-filter">Toon: <a href="${link({ voorraad: '' })}"${onlyInStock ? '' : ' aria-current="true"'}>Alles</a> · <a href="${link({ voorraad: '1' })}"${onlyInStock ? ' aria-current="true"' : ''}>Alleen op voorraad</a></p>
<p class="stock-filter">Sorteren: ${sorting}</p></div>
${ordered.length ? '' : '<p class="muted">Geen producten gevonden met deze filters.</p>'}
<div class="product-grid">
${shown.map((product) => productCard(product, root, packagingsOf.get(product.code))).join('\n')}
</div>
${pages}` : '';
  const body = `<div class="crumbs-band"><nav class="crumbs wrap" aria-label="Kruimelpad">${crumbs}</nav></div>
<div class="wrap browse">
${side}
<section class="browse-main">
<h1>${escapeHtml(subject.name)}</h1>
<div class="browse-intro">${introHtml(subject.intro)}</div>
${isIrrigationGroup(group) ? plannerPromoMark(root) : ''}
${blocks}
${list}
</section>
</div>`;
  const browsePath = `${category ? `categorie/${category.slug}` : `groep/${group.slug}`}/${page > 1 ? `?pagina=${page}` : ''}`;
  const breadcrumbSteps = [{ name: 'Shop', path: '' }, { name: group.name, path: `groep/${group.slug}/` }, ...chain.map((item) => ({ name: item.name, path: `categorie/${item.slug}/` }))];
  return layout({ root, wide: true, canonicalPath: browsePath, jsonLd: [Seo.breadcrumbJsonLd(breadcrumbSteps, activeShop.baseUrl)], events: listEventsOf(subject.name, shown), subItemScript: shown.some((product) => product.subItems) || packagingsOf.size > 0, title: Seo.pageTitleOf(subject.seoTitle, `${subject.name} – ${SHOP_NAME}`), description: subject.seoDescription || `${subject.name} van AquaTech Service: ${productCount(subject.count)}.`, body, groups });
}

/**
 * Pagina van een hoofdcategorie: haar categorieën als blokken.
 * @param {object} group De hoofdcategorie (slug, name, categories, count, intro).
 * @param {object[]} groups Alle hoofdcategorieën (voor menu en voet).
 * @returns {string} De HTML-pagina.
 */
function groupPage(group, groups) {
  return browsePage({ group, groups });
}

/**
 * Categoriepagina: subcategorieën als blokken en de producten die direct in de categorie zitten.
 * @param {object} category De categorie (slug, name, count, groupSlug, children, intro).
 * @param {object[]} products De producten die direct in de categorie zitten.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {object} [options] De filters, zie browsePage.
 * @returns {string} De HTML-pagina.
 */
function categoryPage(category, products, groups, options = {}) {
  const group = groups.find((candidate) => candidate.slug === category.groupSlug) || { slug: category.groupSlug, name: category.name, categories: [category], count: category.count };
  return browsePage({ group, category, products, groups, options });
}

/**
 * De hulp bij een zoekopdracht zonder resultaat: tips, de hoofdcategorieën en het telefoonnummer, zodat de bezoeker niet op een lege pagina strandt.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @returns {string} HTML van het blok.
 */
function noResults(root, groups) {
  const phone = activeContent.site.contact.phone;
  const links = groups.map((group) => `<li><a href="${root}groep/${escapeHtml(group.slug)}/">${escapeHtml(group.name)}</a></li>`).join('');
  return `<div class="no-results"><p><strong>Niets gevonden.</strong> Probeer een korter woord, een andere schrijfwijze of het artikelnummer.</p>${links ? `<p>Of kijk in een van onze categorieën:</p><ul class="no-results-groups">${links}</ul>` : ''}${phone ? `<p>Zoek je iets specifieks? Bel ons voor advies: <a href="${escapeHtml(phoneLink(phone))}">${escapeHtml(phone)}</a>.</p>` : ''}</div>`;
}

/**
 * Zoekpagina: producten waarvan naam, artikelnummer of categorie bij de zoekterm passen, beste treffer eerst.
 * @param {string} query De zoekterm.
 * @param {object[]} products De producten die passen (al gefilterd).
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {boolean} [onlyInStock] Of alleen producten op voorraad getoond worden.
 * @param {boolean} [preview] Of het conceptvoorbeeld in de filterlinks behouden blijft.
 * @param {boolean} [widened] Of er ruimer is gezocht (verwante woorden, tikfouten) omdat er geen exacte treffers waren.
 * @param {?Function} [packagingsForMany] Haalt de verpakkingen op die de bezoeker bij de getoonde artikelen mag kiezen (storefront.js); zonder krijgen de kaarten geen keuzelijst Verpakking.
 * @returns {string} De HTML-pagina.
 */
function searchPage(query, products, groups, onlyInStock = false, preview = false, widened = false, packagingsForMany = null) {
  const root = '../';
  const shown = products.slice(0, MAX_SEARCH_RESULTS);
  const packagingsOf = packagingsOfShown(packagingsForMany, shown);
  const body = `<h1>Zoeken</h1>
${query ? `<p class="muted">${productCount(products.length)} voor “${escapeHtml(query)}”${products.length > shown.length ? ` (de eerste ${shown.length} getoond)` : ''}.</p>` : '<p class="muted">Typ een productnaam of artikelnummer.</p>'}
${query && widened && products.length ? '<p class="muted search-widened">Geen exacte treffers: we zochten ook op verwante woorden en andere schrijfwijzen.</p>' : ''}
${query ? stockFilter(onlyInStock, `q=${encodeURIComponent(query)}`, `q=${encodeURIComponent(query)}&amp;voorraad=1`, preview) : ''}
${query && !products.length ? noResults(root, groups) : ''}
<div class="product-grid">
${shown.map((product) => productCard(product, root, packagingsOf.get(product.code))).join('\n')}
</div>`;
  return layout({ root, events: query ? listEventsOf('Zoekresultaten', shown, { searchTerm: query, resultCount: products.length }) : [], subItemScript: shown.some((product) => product.subItems) || packagingsOf.size > 0, title: `Zoeken – ${SHOP_NAME}`, description: 'Zoek een product in de webshop van AquaTech Service.', body, groups, query });
}

/**
 * Kort een tekst in tot een maximale lengte op een woordgrens, op één regel (voor meta-omschrijvingen en JSON-LD).
 * @param {string} text De tekst.
 * @param {number} maxLength Hoogstens zoveel tekens.
 * @returns {string} De ingekorte tekst (met … als er iets af is).
 */
function shortText(text, maxLength) {
  const flat = String(text || '').replace(/\s+/g, ' ').trim();
  if (flat.length <= maxLength) return flat;
  const cut = flat.slice(0, maxLength - 1);
  const space = cut.lastIndexOf(' ');
  return `${(space > maxLength * 0.6 ? cut.slice(0, space) : cut).trim()}…`;
}

/**
 * Het blok Omschrijving en Specificaties onder een product (12): opgemaakte tekst (zie shared/description-format.js: kop, vet, lijst, alinea) en een tabel met de specificaties.
 * @param {{ description: string, specifications: { name: string, value: string }[], documents?: { id: string, name: string, size: number }[] }} details Wat het artikel toont (documents = de PDF's die openbaar staan).
 * @param {string} root Relatief pad naar de hoofdmap van de shop.
 * @returns {string} De HTML, leeg als er niets is.
 */
function detailsSection(details, root) {
  const blocks = DescriptionFormat.toHtml(details.description);
  const specs = details.specifications.length ? `<table class="product-specs"><tbody>${details.specifications.map((entry) => `<tr><th scope="row">${escapeHtml(entry.name)}</th><td>${escapeHtml(entry.value)}</td></tr>`).join('')}</tbody></table>` : '';
  const documents = (details.documents || []).length ? `<ul class="product-downloads">${details.documents.map((document) => `<li><a href="${root}artikel-pdf/${encodeURIComponent(document.id)}/${encodeURIComponent(document.name)}" rel="nofollow">${escapeHtml(document.name.replace(/\.pdf$/i, ''))}</a> <small>(PDF, ${escapeHtml(formatFileSize(document.size))})</small></li>`).join('')}</ul>` : '';
  if (!blocks && !specs && !documents) return '';
  return `<section class="product-details">${blocks ? `<h2>Omschrijving</h2>\n${blocks}` : ''}${specs ? `<h2>Specificaties</h2>\n${specs}` : ''}${documents ? `<h2>Downloads</h2>\n${documents}` : ''}</section>`;
}

/**
 * Productpagina: afbeelding, naam, artikelnummer, prijs en voorraadstand. Bij een
 * artikelgroep met subartikelen een keuzelijst en de gegevens van de gekozen subartikel.
 * @param {object} product Het product uit de catalogus (of een subartikel, met parentSlug en parentName).
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} [chosenCode] Artikelnummer van de gekozen subartikel (alleen bij een artikelgroep; anders de eerste op voorraad).
 * @param {Map<string, { description: string, specifications: object[] }>} [details] Omschrijving en specificaties per artikelcode (storefront-data.detailsOf).
 * @param {{ packagingsFor?: Function, packCode?: string, packPage?: boolean, leadTextFor?: Function, deliveryNoteFor?: Function, trust?: { freeFrom?: number, online?: boolean }, stockAlert?: ?{ status: string } }} [packaging] `stockAlert` zet het formulier voor de voorraadmelding bij een artikel dat niet op voorraad is (met de uitkomst van een eerdere aanmelding in `status`) packagingsFor(artikelcode) = de verpakkingen die de bezoeker mag kiezen (zie storefront.js), packCode = de gekozen verpakking (leeg = per stuk) en packPage = de pagina staat op het eigen adres van de verpakking (een map dieper).
 * @returns {string} De HTML-pagina.
 */
function productPage(product, groups, chosenCode = '', details = new Map(), { packagingsFor = () => [], packCode = '', packPage = false, leadTextFor = () => '', deliveryNoteFor = () => '', trust = {}, stockAlert = null, related = null } = {}) {
  // Een verpakkingspagina (product/<naam>/<verpakking>/) ligt een map dieper.
  const root = packPage ? '../../../' : '../../';
  const subItems = product.subItems || [];
  const chosen = subItems.length ? (subItems.find((subItem) => subItem.code === chosenCode) || subItems.find((subItem) => subItem.inStock) || subItems[0]) : null;
  const shown = chosen || product;
  // De volledige naam van de gekozen uitvoering (en verpakking): titel, kruimelpad en tabblad volgen de keuze.
  const imageUrl = (chosen && chosen.image) || product.image;
  const image = imageUrl ? `<img src="${productImageSrc(root, imageUrl)}" alt="${escapeHtml(product.name)}">` : '<span class="no-image" aria-hidden="true"></span>';
  const group = groups.find((candidate) => candidate.slug === product.groupSlug);
  const packagings = packagingsFor(shown.code);
  // A staff-only choice (TAK-0135) is shown but never chosen: the cart would refuse it.
  const pack = packagings.find((packaging) => !packaging.staffOnly && packaging.packCode.toUpperCase() === packCode.toUpperCase()) || null;
  const variantName = chosen ? (chosen.name || `${product.name} ${chosen.label}`) : product.name;
  const shownName = `${variantName}${pack ? ` \u2013 ${pack.name}` : ''}`;
  const picker = chosen ? `<form class="sub-item-pick" method="get" action="">
      <label>${escapeHtml(product.attributeName)} <span class="sub-item-count">(${subItems.length} subartikelen)</span><select name="v" data-autosubmit>${subItems.map((subItem) => `<option value="${escapeHtml(subItem.code)}"${subItem === chosen ? ' selected' : ''}>${escapeHtml(subItem.label)}</option>`).join('')}</select></label>
      <button class="button secondary sub-item-go" type="submit">Kies</button>
    </form>` : '';
  /**
   * Het adres van een verpakking (of van het artikel zelf bij null); een subartikelkeuze van een artikelgroep blijft behouden.
   * @param {?{ packCode: string }} packaging De verpakking, of null voor het artikel per stuk.
   * @returns {string} Het adres, relatief aan deze pagina.
   */
  const packHref = (packaging) => `${root}product/${product.slug}/${packaging ? `${Seo.packSegmentOf(packaging.packCode)}/` : ''}${chosen && !product.articleGroupSlug ? `?v=${encodeURIComponent(chosen.code)}` : ''}`;
  // Verpakkingskeuze (per stuk, doos, pallet): de prijs en winkelwagencode volgen de keuze; het subartikel blijft behouden.
  const packagingPicker = packagings.length ? `<form class="sub-item-pick" method="get" action="">
      ${chosen ? `<input type="hidden" name="v" value="${escapeHtml(chosen.code)}">` : ''}
      <label>Verpakking<select name="p" data-autosubmit><option value="" data-href="${escapeHtml(packHref(null))}">Per ${escapeHtml(product.unit)} – ${escapeHtml(formatPrice(shownPrice(shown)))}</option>${packagings.map((packaging) => `<option value="${escapeHtml(packaging.packCode)}" data-href="${escapeHtml(packHref(packaging))}"${packaging === pack ? ' selected' : ''}${packaging.staffOnly ? ' disabled' : ''}>${escapeHtml(packaging.name)} (${packaging.factor} ${escapeHtml(product.unit)}) – ${escapeHtml(formatPrice(packaging.price))}</option>`).join('')}</select></label>
      <button class="button secondary sub-item-go" type="submit">Kies</button>
    </form>` : '';
  // Onder de hoofdprijs van een gekozen verpakking: de prijs per stuk en, bij voordeel, het percentage en het voordeel in euro's.
  const packSummary = pack ? PackPrice.noteOf({ unitPrice: pack.unitPrice, packPrice: pack.price, factor: pack.factor }, product.unit, formatPrice) : null;
  const packNote = packSummary ? `<p class="pack-note">${escapeHtml(packSummary.per)}${packSummary.benefit ? ` <span class="pack-benefit">${escapeHtml(packSummary.benefit)}</span>` : ''}</p>` : '';
  const shownDetails = details.get(shown.code) || details.get(product.code) || { description: '', specifications: [], seoTitle: '', seoDescription: '', brand: '', ean: '' };
  const parentLink = product.articleGroupSlug ? `<p class="note"><a href="${root}product/${escapeHtml(product.articleGroupSlug)}/?v=${encodeURIComponent(shown.code)}">Alle uitvoeringen van ${escapeHtml(product.parentName)}</a></p>` : '';
  // De gekozen voorraadweergave van het artikel (beheer); bij automatisch volgt de tekst de voorraad. Een verpakking houdt de eigen voorraad.
  const ownStock = pack ? null : StockDisplay.displayOf(shown.stockDisplay, shown.stockDisplayDays, shown.stockQty === undefined ? null : shown.stockQty);
  const viewedItem = activeShop.analytics ? Analytics.itemOfProduct({ code: pack ? pack.cartCode : shown.code, name: product.name, categoryName: product.categoryName }, pack ? pack.price : analyticsPrice(shown), { subItem: chosen ? chosen.label : '' }) : null;
  const body = `<nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a>${group ? ` › <a href="${root}groep/${escapeHtml(group.slug)}/">${escapeHtml(group.name)}</a>` : ''} › <a href="${root}categorie/${escapeHtml(product.categorySlug)}/">${escapeHtml(product.categoryName)}</a> › <span>${escapeHtml(shownName)}</span></nav>
<article class="product-detail">
  <div class="product-image large">${image}</div>
  <div class="product-info">
    <h1>${escapeHtml(shownName)}</h1>
    ${picker}
    <p class="sku">Artikelnummer: ${escapeHtml(shown.code)}${chosen && chosen.meta ? ` | ${escapeHtml(chosen.meta)}` : ''}</p>
    ${activeShop.canStock && shown.itemId ? `<p class="product-edit"><a class="button secondary" href="${root}app/artikelen/?id=${encodeURIComponent(shown.itemId)}" title="Dit artikel bewerken in het beheer">Bewerken in beheer</a></p>` : ''}
    ${packagingPicker}
    <p class="stock ${(ownStock ? ownStock.available : (pack ? pack.inStock : shown.inStock)) ? 'in' : 'out'}">${ownStock ? escapeHtml(ownStock.text) : stockText(pack ? pack.inStock : shown.inStock, pack ? null : (shown.stockQty === undefined ? null : shown.stockQty))}</p>
    <p class="price">${escapeHtml(formatPrice(pack ? pack.price : shownPrice(shown)))}${pack ? '' : promoNote(shown)} <small>${activeShop.exclVat ? 'excl.' : 'incl.'} ${shown.vatRate}% btw · per ${escapeHtml(pack ? `${pack.name} (${pack.factor} ${product.unit})` : product.unit)}${activeShop.business && activeShop.exclVat ? `<br><span class="price-incl">incl. btw ${escapeHtml(formatPrice(pack ? pack.priceIncl : shown.priceBusinessIncl))}</span>` : ''}</small></p>
    ${packNote}
    ${!(ownStock && ownStock.ownLead) && leadTextFor(shown.code, pack ? pack.inStock : shown.inStock) ? `<p class="lead-time">${escapeHtml(leadTextFor(shown.code, pack ? pack.inStock : shown.inStock))}</p>` : ''}
    ${deliveryNoteFor(shown.code) ? `<p class="delivery-note note">Bezorging: ${escapeHtml(deliveryNoteFor(shown.code))}</p>` : ''}
    ${activeShop.ordering ? orderForm(root, pack ? pack.cartCode : shown.code, pack ? pack.inStock : shown.inStock, 'product-order', viewedItem) : '<button class="button" type="button" disabled>In winkelwagen</button>\n    <p class="note">Online bestellen volgt binnenkort.</p>'}
    ${stockAlert && !(pack ? pack.inStock : shown.inStock) ? stockAlertForm(root, shown.code, stockAlert.status) : ''}
    ${parentLink}
    ${trustStrip(root, { freeFrom: trust.freeFrom || 0, online: Boolean(trust.online), business: activeShop.business })}
  </div>
</article>
${detailsSection(shownDetails, root)}
${related ? relatedSections(related, root, shown, product) : ''}
${readMoreSection(product, root)}`;
  const productPath = pack ? `product/${product.slug}/${Seo.packSegmentOf(pack.packCode)}/` : `product/${product.slug}/`;
  const packLabel = pack ? `${pack.name} (${pack.factor} ${product.unit})` : '';
  // Een subartikelpagina heeft één aanbieding (de eigen prijs en voorraad); een artikelgroep een prijsbereik over de subartikelen.
  const subItemProduct = product.articleGroupSlug ? { ...product, subItems: [] } : product;
  const jsonProduct = pack ? { ...subItemProduct, name: `${variantName} – ${packLabel}`, code: pack.cartCode, priceIncl: pack.priceIncl, inStock: pack.inStock, subItems: [] } : subItemProduct;
  const productDescription = shownDetails.description ? shortText(DescriptionFormat.toPlain(shownDetails.description), 500) : `${product.name}, artikelnummer ${product.code}${product.categoryName ? `, uit de categorie ${product.categoryName}` : ''} bij ${SHOP_NAME}.`;
  const breadcrumbSteps = [{ name: 'Shop', path: '' }, ...(group ? [{ name: group.name, path: `groep/${group.slug}/` }] : []), { name: product.categoryName, path: `categorie/${product.categorySlug}/` }, { name: variantName, path: `product/${product.slug}/` }, ...(pack ? [{ name: pack.name, path: productPath }] : [])];
  return layout({ root, events: viewedItem ? Analytics.viewItemEvents(viewedItem, { inStock: pack ? pack.inStock : shown.inStock }) : [], canonicalPath: productPath, ogType: 'product', ogImage: Seo.imageUrlOf(activeShop.baseUrl, imageUrl), subItemScript: Boolean(chosen || packagings.length), jsonLd: [Seo.productJsonLd({ product: jsonProduct, baseUrl: activeShop.baseUrl, canonicalPath: productPath, shopName: SHOP_NAME, description: productDescription, brand: shownDetails.brand, ean: shownDetails.ean, specifications: shownDetails.specifications }), Seo.breadcrumbJsonLd(breadcrumbSteps, activeShop.baseUrl)], title: pack ? `${shownName} (${pack.factor} ${product.unit}) – ${SHOP_NAME}` : Seo.pageTitleOf(shownDetails.seoTitle, `${shownName} – ${SHOP_NAME}`), description: pack ? `${product.name} per ${packLabel}: ${formatPrice(pack.price)} ${activeShop.exclVat ? 'excl.' : 'incl.'} btw bij ${SHOP_NAME}.` : shownDetails.seoDescription || (shownDetails.description ? shortText(DescriptionFormat.toPlain(shownDetails.description), 155) : `${product.name} (${formatPrice(shownPrice(shown))} ${activeShop.exclVat ? 'excl.' : 'incl.'} btw) bij AquaTech Service.`), body, groups });
}

/** Hoeveel gerelateerde artikelen direct zichtbaar zijn; de rest staat achter *Bekijk meer*. */
const RELATED_VISIBLE = 4;

/**
 * Of een product (of minstens één subartikel) leverbaar is.
 * @param {object} product Een product uit de catalogus.
 * @returns {boolean} true als het op voorraad is.
 */
const productAvailable = (product) => ((product.subItems || []).length ? product.subItems.some((subItem) => subItem.inStock) : Boolean(product.inStock));

/**
 * De blokken "Past bij" en "Vaak samen besteld" onder een productpagina, met bij vaak samen besteld een knop om het artikel met de partners in één keer in de
 * winkelwagen te zetten. Alleen artikelen die in de catalogus staan en leverbaar zijn; prijzen volgens de gewone regels voor deze bezoeker (shownPrice).
 * @param {{ catalog: object, fits: string[], together: string[], mainCode: string }} related De catalogus en de codes uit item_related en item_together.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object} shown Het getoonde artikel of de gekozen subartikel (voor de bundelknop).
 * @param {object} product Het product van de pagina.
 * @returns {string} HTML, of leeg zonder gerelateerde artikelen.
 */
function relatedSections(related, root, shown, product) {
  const { byCode } = lookupsOf(related.catalog);
  const seen = new Set([related.mainCode, product.code]);
  /**
   * Zoekt de leverbare producten bij een lijst codes, zonder dubbelen en zonder het artikel zelf.
   * @param {string[]} codes De codes.
   * @param {number} limit Maximum aantal.
   * @returns {object[]} De producten.
   */
  const pick = (codes, limit) => {
    const picked = [];
    for (const code of codes) {
      const candidate = byCode.get(code);
      if (!candidate || seen.has(candidate.code) || !productAvailable(candidate)) continue;
      seen.add(candidate.code);
      picked.push(candidate);
      if (picked.length >= limit) break;
    }
    return picked;
  };
  const fits = pick(related.fits, 8);
  const together = pick(related.together, 4);
  /**
   * Het rooster met productkaarten: de eerste vier zichtbaar, de rest achter *Bekijk meer* (een details-blok, dus zonder script).
   * @param {object[]} list De producten.
   * @returns {string} HTML.
   */
  const grid = (list) => {
    const first = list.slice(0, RELATED_VISIBLE);
    const rest = list.slice(RELATED_VISIBLE);
    const more = rest.length ? `\n<details class="related-more"><summary class="button secondary">Bekijk meer (${rest.length})</summary><div class="product-grid">\n${rest.map((entry) => productCard(entry, root)).join('\n')}\n</div></details>` : '';
    return `<div class="product-grid">\n${first.map((entry) => productCard(entry, root)).join('\n')}\n</div>${more}`;
  };
  const partners = together.filter((entry) => !(entry.subItems || []).length).slice(0, 2);
  const bundle = activeShop.ordering && shown.inStock && partners.length ? [shown, ...partners] : [];
  const bundleHtml = bundle.length ? `<form class="related-bundle" method="post" action="${root}winkelwagen/samen/">
    ${bundle.map((entry) => `<input type="hidden" name="code" value="${escapeHtml(entry.code)}">`).join('')}
    <p class="related-bundle-names">${bundle.map((entry, index) => `${index ? '<span aria-hidden="true"> + </span>' : ''}${escapeHtml(index ? entry.name : product.name)}`).join('')}</p>
    <p class="related-bundle-total">Samen <strong>${escapeHtml(formatPrice(bundle.reduce((total, entry) => total + shownPrice(entry), 0)))}</strong> <small>${activeShop.exclVat ? 'excl.' : 'incl.'} btw</small></p>
    <button class="button" type="submit">Alles in winkelwagen</button>
  </form>` : '';
  return `${fits.length ? `<section class="related" aria-labelledby="related-fits"><h2 id="related-fits">Past bij</h2><p class="related-sub">Aanvullend bij dit artikel</p>${grid(fits)}</section>` : ''}
${together.length ? `<section class="related" aria-labelledby="related-together"><h2 id="related-together">Vaak samen besteld</h2><p class="related-sub">Klanten die dit artikel bestelden, bestelden ook</p>${grid(together)}${bundleHtml}</section>` : ''}`;
}

/**
 * Kop van de pagina Over ons (gedeeld door de standaardpagina en een eigen pagina uit Beheer).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van de kop.
 */
function aboutHero(root) {
  return `<section class="about-hero"><img src="${assetUrl(root, 'over-ons-hero.webp')}" alt="" width="1440" height="511"><div class="about-hero-text"><p class="about-eyebrow">Ons verhaal</p><h1>Over ons</h1><p class="about-lead">Beregening, leidingen en pompen van mensen die het vak kennen.</p></div></section>`;
}

/**
 * Blok met de bedrijfsgegevens (telefoon, e-mail, adres, KvK) uit de bedrijfsinstellingen.
 * @returns {string} HTML van het blok, of leeg zonder gegevens.
 */
function aboutFacts() {
  const contact = activeContent.site.contact;
  const facts = [['Telefoon', contact.phone ? `<a href="${escapeHtml(phoneLink(contact.phone))}">${escapeHtml(contact.phone)}</a>` : ''], ['E-mail', contact.email ? `<a href="mailto:${escapeHtml(contact.email)}">${escapeHtml(contact.email)}</a>` : ''], ['Adres', escapeHtml(contact.address || '')], ['KvK', escapeHtml(contact.kvk || '')]].filter(([, value]) => value);
  return facts.length ? `<dl class="about-facts">${facts.map(([label, value]) => `<div><dt>${label}</dt><dd>${value}</dd></div>`).join('')}</dl>` : '';
}

/**
 * Afsluitend blok van de pagina Over ons met knoppen voor het assortiment, bellen en mailen.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van het blok.
 */
function aboutCta(root) {
  const contact = activeContent.site.contact;
  const contactButtons = `${contact.phone ? `<a class="button" href="${escapeHtml(phoneLink(contact.phone))}">Bel ${escapeHtml(contact.phone)}</a>` : ''}${contact.email ? `<a class="button secondary" href="mailto:${escapeHtml(contact.email)}">Stuur een e-mail</a>` : ''}`;
  return `<section class="about-cta"><p class="about-claim">Kwaliteit, service en betaalbaarheid komen bij ons samen.</p><p>Vragen of advies nodig bij uw project? Neem contact met ons op of bekijk direct het assortiment.</p><div class="about-cta-actions"><a class="button" href="${root}">Bekijk het assortiment</a>${contactButtons}</div></section>`;
}

/**
 * Pagina Over ons: het verhaal van Aquatechshop.nl (tekst overgenomen van
 * aquatechshop.nl), met kop, verhaal met bedrijfsgegevens, twee onderscheidende
 * punten, de waarden en een contactblok. Gegevens komen uit de bedrijfsinstellingen.
 * @param {object[]} groups Alle hoofdcategorieën (voor menu en voet).
 * @returns {string} De HTML-pagina.
 */
function aboutPage(groups) {
  const root = '../';
  const blocks = [
    ['over-ons-verhaal.png', 'Aquatechshop.nl is ontstaan vanuit HVT Beregening, een gespecialiseerd bedrijf in beregenings- en watertechniek. Dankzij de ervaring in de sector kunnen wij onze klanten optimaal van dienst zijn. Korte lijnen, klanttevredenheid en efficiëntie zijn onze uitgangspunten.'],
    ['over-ons-tarieven.png', 'Scherpe tarieven', 'Wij zijn totaalleverancier voor bedrijven, particulieren en organisaties. Door de goede en veelal rechtstreekse relaties met fabrikanten en leveranciers kunnen wij bewezen materialen en techniek leveren tegen zeer scherpe prijzen. Met ons koopt u als het ware de vruchten van een goed netwerk in combinatie met vakkennis en ervaring.'],
    ['over-ons-technische-dienst.png', 'Eigen technische dienst', 'HVT Beregening is onze eigen technische dienst. Voor installatie en/of uitgebreid advies kunt u daarom ook bij ons terecht: <a href="https://www.hvtberegening.nl">www.hvtberegening.nl</a>'],
  ];
  const values = [
    ['Kwaliteit', 'Bewezen en beproefde producten'],
    ['Betrouwbaar', 'Verbeter uw werk door samen te werken met een ervaren en betrouwbare partner.'],
    ['Levering op locatie', 'Bezorging bij u op locatie, om u te ontzorgen'],
    ['Persoonlijke aandacht', 'Of je nu een professional, ondernemer of particulier bent, maatwerk vinden wij belangrijk.'],
  ];
  const factsHtml = aboutFacts();
  const body = `${aboutHero(root)}
<div class="wrap">
<nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <span>Over ons</span></nav>
<div class="about-story"><div><h2>Aquatechshop.nl</h2><p>${blocks[0][1]}</p></div>${factsHtml}</div>
<div class="about-blocks">${blocks.slice(1).map(([icon, heading, text]) => `<section class="about-block"><img src="${assetUrl(root, icon)}" alt="" width="64" height="64" loading="lazy"><div><h2>${heading}</h2><p>${text}</p></div></section>`).join('')}</div>
<h2 class="centered">Waarom Aquatechshop?</h2>
<div class="about-values">${values.map(([heading, text]) => `<div class="about-value"><strong>${heading}</strong><span>${text}</span></div>`).join('')}</div>
${aboutCta(root)}
</div>`;
  return layout({ root, groups, wide: true, canonicalPath: 'over-ons/', title: `Over ons – ${SHOP_NAME}`, description: 'Aquatechshop.nl is ontstaan vanuit HVT Beregening: scherpe tarieven, een eigen technische dienst en levering op locatie.', body });
}

/**
 * Pagina Contact (TAK-0032, optie C): drie tegels (bellen, mailen, veelgestelde vragen) uit de bedrijfsgegevens en daaronder
 * het formulier met het onderwerp als keuzeknoppen (radio, werkt zonder script).
 * Het verborgen veld `website` is een valstrik voor robots, `opened` is het moment waarop de pagina werd gemaakt (de server rekent
 * daarmee de invultijd uit). Zonder werkend formulier (geen mail) blijven de tegels staan.
 * @param {{ formOn: boolean, sent?: boolean, error?: string, values?: Record<string, string>, openedAt: number }} state Of het formulier
 * werkt, of een bericht net is verstuurd, een foutmelding, eerder ingevulde waarden en het tijdstip voor de invultijd.
 * @param {object[]} groups Alle hoofdcategorieën (voor menu en voet).
 * @returns {string} De HTML-pagina.
 */
function contactPage({ formOn, sent = false, error = '', values = {}, openedAt }, groups) {
  const root = '../';
  const contact = activeContent.site.contact;
  const tiles = `<div class="contact-tiles">${contact.phone ? `<div class="contact-tile"><b>Bellen</b><a href="${escapeHtml(phoneLink(contact.phone))}">${escapeHtml(contact.phone)}</a></div>` : ''}${contact.email ? `<div class="contact-tile"><b>Mailen</b><p>Antwoord binnen één werkdag</p><a href="mailto:${escapeHtml(contact.email)}">${escapeHtml(contact.email)}</a></div>` : ''}<div class="contact-tile"><b>Veelgestelde vragen</b><p>Bezorgen, retour, betalen</p><a href="${root}pagina/${FAQ_SLUG}/">Bekijk de antwoorden ›</a></div></div>`;
  const band = `<h1>Contact</h1><p class="contact-lead">Kies hoe je ons wilt bereiken. Voor de meeste vragen staat het antwoord al bij de veelgestelde vragen.</p>${tiles}`;
  /**
   * Een invoerveld met label, in de stijl van de accountformulieren.
   * @param {string} name Veldnaam.
   * @param {string} label Label.
   * @param {{ type?: string, autocomplete?: string, required?: boolean, max?: number }} options Type, autocomplete, verplicht en maximale lengte.
   * @returns {string} De HTML.
   */
  const input = (name, label, { type = 'text', autocomplete = 'off', required = false, max = 120 } = {}) => `<label class="form-field">${escapeHtml(label)}${required ? '' : ' <small>(optioneel)</small>'}<input type="${type}" name="${name}" value="${escapeHtml(values[name] || '')}" maxlength="${max}" autocomplete="${autocomplete}"${required ? ' required' : ''}></label>`;
  const chips = CONTACT_SUBJECTS.map(([key, label], index) => `<input type="radio" name="subject" id="contact-subject-${key}" value="${key}" class="contact-radio"${values.subject === key ? ' checked' : ''}${index === 0 ? ' required' : ''}><label class="contact-chip" for="contact-subject-${key}">${escapeHtml(label)}</label>`).join('');
  const form = sent
    ? '<p class="form-info" role="status">Bedankt voor je bericht. We reageren binnen één werkdag.</p>'
    : formOn
      ? `${error ? `<p class="form-error" role="alert">${escapeHtml(error)}</p>` : ''}
<form method="post" action="./" class="account-form contact-form">
<div class="contact-pair">${input('name', 'Naam', { autocomplete: 'name', required: true })}${input('email', 'E-mailadres', { type: 'email', autocomplete: 'email', required: true, max: 254 })}</div>
<div class="contact-pair">${input('phone', 'Telefoon', { type: 'tel', autocomplete: 'tel', max: 40 })}${input('orderNumber', 'Bestelnummer', { max: 40 })}</div>
<fieldset class="contact-topics"><legend>Onderwerp</legend>${chips}</fieldset>
<label class="form-field">Je bericht<textarea name="message" rows="6" minlength="10" maxlength="4000" required>${escapeHtml(values.message || '')}</textarea></label>
<label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
<input type="hidden" name="opened" value="${Math.floor(openedAt)}">
${captchaFields('contact')}
<button class="button" type="submit">Versturen</button>
<p class="account-aside">We reageren binnen één werkdag. Je gegevens gebruiken we alleen om je vraag te beantwoorden.</p>
</form>`
      : '<p class="account-aside">Het contactformulier is nu niet beschikbaar. Bel of mail ons rechtstreeks.</p>';
  const body = `<nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <span>Contact</span></nav>
${band}
<section class="account-card contact-card"><h2>Stuur ons een bericht</h2>${form}</section>`;
  return layout({ root, groups, canonicalPath: 'contact/', title: `Contact – ${SHOP_NAME}`, description: `Neem contact op met ${SHOP_NAME}: bel, mail of stuur een bericht.`, body });
}

/** Opzoeklijsten per catalogus (artikelcode → artikel, categorie → subcategorieën), zodat een pagina met meer artikelblokken ze één keer opbouwt. */
const blockLookups = new WeakMap();

/**
 * De opzoeklijsten voor artikelblokken van een catalogus.
 * @param {object} catalog De catalogus (zie buildCatalog).
 * @returns {{ byCode: Map<string, object>, childrenOf: Map<string, string[]> }} Artikel per code (een subartikelcode geeft de artikelgroep) en de directe subcategorieën per categorie.
 */
function lookupsOf(catalog) {
  let lookups = blockLookups.get(catalog);
  if (lookups) return lookups;
  const byCode = new Map(catalog.products.map((product) => [product.code, product]));
  const bySlug = new Map(catalog.products.map((product) => [product.slug, product]));
  for (const subItem of catalog.subItemProducts || []) {
    if (!byCode.has(subItem.code) && bySlug.has(subItem.articleGroupSlug)) byCode.set(subItem.code, bySlug.get(subItem.articleGroupSlug));
  }
  const childrenOf = new Map();
  for (const category of catalog.categories) {
    if (category.parentSlug) childrenOf.set(category.parentSlug, [...(childrenOf.get(category.parentSlug) || []), category.slug]);
  }
  lookups = { byCode, childrenOf };
  blockLookups.set(catalog, lookups);
  return lookups;
}

/**
 * Zoekt de artikelen voor een artikelblok: eigen artikelcodes (een subartikelcode geeft de artikelgroep) of een categorie met haar subcategorieën.
 * @param {object} block Het artikelblok (mode, codes, category, limit).
 * @param {object} catalog De catalogus (zie buildCatalog).
 * @returns {object[]} De artikelen (uit een categorie maximaal block.limit; bij eigen codes alle bestaande, zonder dubbelen).
 */
function productsOfBlock(block, catalog) {
  const { byCode, childrenOf } = lookupsOf(catalog);
  if (block.mode === 'category') {
    const slugs = new Set([block.category]);
    const queue = [block.category];
    while (queue.length) {
      for (const child of childrenOf.get(queue.pop()) || []) {
        if (!slugs.has(child)) { slugs.add(child); queue.push(child); }
      }
    }
    return catalog.products.filter((product) => slugs.has(product.categorySlug)).slice(0, block.limit);
  }
  // Bij eigen codes telt het aantal codes (maximaal 12, al begrensd bij het opslaan); `limit` geldt alleen voor een categorie.
  return [...new Set(block.codes.map((code) => byCode.get(code)).filter(Boolean))];
}

/**
 * Tekent de blokken van een pagina (tekst, afbeelding, artikelen, vragen, knop).
 * @param {object[]} blocks De blokken (zie page-blocks.js).
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object} catalog De catalogus voor de artikelblokken.
 * @returns {string} HTML van de blokken.
 */
function renderPageBlocks(blocks, root, catalog) {
  return blocks.map((block) => {
    if (block.type === 'text') return `<div class="cms-text">${block.html.replace(/<img src="media:([0-9a-f-]{36})"/g, (_, id) => `<img loading="lazy" src="${root}media/${id}"`)}</div>`;
    if (block.type === 'image') {
      const image = `<img loading="lazy" src="${imageSrc(root, block.image)}" alt="${escapeHtml(block.alt)}">`;
      const href = linkHref(block.link, root, '');
      return `<figure class="cms-image">${href ? `<a href="${href}">${image}</a>` : image}${block.caption ? `<figcaption>${escapeHtml(block.caption)}</figcaption>` : ''}</figure>`;
    }
    if (block.type === 'products') {
      const products = productsOfBlock(block, catalog);
      if (!products.length) return '';
      return `<section class="cms-products">${block.title ? `<h2>${escapeHtml(block.title)}</h2>` : ''}<div class="product-grid">\n${products.map((product) => productCard(product, root)).join('\n')}\n</div></section>`;
    }
    if (block.type === 'faq') {
      return `<section class="cms-faq">${block.title ? `<h2>${escapeHtml(block.title)}</h2>` : ''}${block.items.map((item) => `<details><summary>${escapeHtml(item.question)}</summary>${item.answer.split(/\n{2,}/).map((part) => `<p>${escapeHtml(part).replace(/\n/g, '<br>')}</p>`).join('')}</details>`).join('')}</section>`;
    }
    const href = linkHref(block.link, root, '');
    return `<aside class="cms-cta">${block.title ? `<h2>${escapeHtml(block.title)}</h2>` : ''}${block.text ? `<p>${escapeHtml(block.text)}</p>` : ''}${href && block.button ? `<a class="button" href="${href}">${escapeHtml(block.button)}</a>` : ''}</aside>`;
  }).join('\n');
}

/**
 * Vragen met antwoord voor de FAQPage-gegevens van een pagina: de vragen uit de FAQ-blokken, en op de pagina
 * veelgestelde-vragen (zonder FAQ-blok) de koppen in de tekstblokken.
 * @param {{ slug: string }} page De pagina.
 * @param {object[]} blocks De blokken van de pagina.
 * @returns {{ question: string, answer: string }[]} De vragen.
 */
function faqEntriesOfPage(page, blocks) {
  const fromBlocks = faqEntriesOfBlocks(blocks);
  if (fromBlocks.length || page.slug !== FAQ_SLUG) return fromBlocks;
  return Seo.faqEntriesOf(blocks.filter((block) => block.type === 'text').map((block) => block.html).join(''));
}

/**
 * Het blok "Handig om te lezen" op een productpagina: de gepubliceerde kennisbankartikelen waar dit artikel (of een subartikel ervan) aan gekoppeld is.
 * @param {{ code: string, subItems?: { code: string }[] }} product Het product.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @returns {string} HTML van het blok, of een lege tekst zonder artikelen.
 */
function readMoreSection(product, root) {
  const today = Knowledge.todayOf();
  const codes = [product.code, ...(product.subItems || []).map((subItem) => subItem.code)];
  const articles = [...new Map(codes.flatMap((code) => Knowledge.articlesAbout(activeContent.pages, code, today)).map((page) => [page.slug, page])).values()].slice(0, 6);
  if (!articles.length) return '';
  return `<section class="related read-more" aria-labelledby="read-more"><h2 id="read-more">Handig om te lezen</h2><ul>${articles.map((page) => `<li><a href="${root}${escapeHtml(Knowledge.pagePathOf(page))}">${escapeHtml(page.title)}</a></li>`).join('')}</ul></section>`;
}

/**
 * Een vaste pagina uit Beheer.
 * @param {{ slug: string, title: string, description?: string, seoTitle?: string, blocks?: object[], body?: string }} page De pagina.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object} [catalog] De catalogus voor artikelblokken (zonder tonen die blokken niets).
 * @returns {string} De HTML-pagina.
 */
function contentPage(page, groups, root, catalog = { products: [], categories: [] }) {
  const blocks = blocksOf(page);
  // Een eigen Over ons uit Beheer krijgt dezelfde kop, bedrijfsgegevens en afsluiting als de standaardpagina.
  const html = page.slug === 'over-ons'
    ? `${aboutHero(root)}
<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <span>${escapeHtml(page.title)}</span></nav>
<div class="about-story"><article class="cms-page">${renderPageBlocks(blocks, root, catalog)}</article>${aboutFacts()}</div>
${aboutCta(root)}
</div>`
    : `<div class="wrap"><nav class="crumbs" aria-label="Kruimelpad"><a href="${root}">Shop</a> › <span>${escapeHtml(page.title)}</span></nav>
<article class="cms-page"><h1>${escapeHtml(page.title)}</h1>
${renderPageBlocks(blocks, root, catalog)}
</article></div>`;
  const faq = Seo.faqJsonLd(faqEntriesOfPage(page, blocks));
  return layout({ root, groups, wide: true, canonicalPath: page.slug === 'over-ons' ? 'over-ons/' : `pagina/${page.slug}/`, jsonLd: faq ? [faq] : [], title: Seo.pageTitleOf(page.seoTitle, `${page.title} – ${SHOP_NAME}`), description: page.description || `${page.title} bij ${SHOP_NAME}.`, body: html });
}

/**
 * Pagina voor een onbekende categorie of product.
 * @param {string} root Relatief pad naar de shop-startpagina.
 * @param {object[]} groups Alle hoofdcategorieën.
 * @returns {string} De HTML-pagina.
 */
function notFoundPage(root, groups) {
  return layout({ root, groups, title: `Pagina niet gevonden – ${SHOP_NAME}`, description: 'Deze pagina bestaat niet.', body: `<h1>Pagina niet gevonden</h1><p><a href="${root || './'}">Terug naar de shop</a></p>` });
}

module.exports = { MAX_SEARCH_RESULTS, faqEntriesOfPage, imageParts, groupShowcase, phoneLink, PAGE_SIZE, SORTS, chainTo, productCount, isIrrigationGroup, packagingsOfShown, renderPageBlocks, productCard, productsOfBlock, imageSrc, showsExclVat, layout, renderWith, captchaFields, trustStrip, stockText, stockLabelOf, contentPage, homePage, aboutPage, contactPage, groupPage, categoryPage, searchPage, productPage, notFoundPage, escapeHtml, formatPrice };
